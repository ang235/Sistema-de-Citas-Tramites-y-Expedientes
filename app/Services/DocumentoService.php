<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Bitacora;
use App\Models\Documento;
use App\Models\Requisito;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Models\VersionDoc;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DocumentoService
{
    /**
     * Sube una nueva versión del documento respetando la regla de inmutabilidad:
     * nunca sobreescribe el archivo anterior, sino que genera un nuevo VersionDoc.
     *
     * @throws AuthorizationException|\Throwable
     */
    public function subirNuevaVersion(
        Documento $documento,
        UploadedFile $archivo,
        Usuario $usuario
    ): VersionDoc {
        $solicitud = $documento->solicitud;

        if ($solicitud === null) {
            $documento->load('solicitud');
            $solicitud = $documento->solicitud;
        }

        // Regla: Privacidad y Aislamiento del Solicitante
        if (! $usuario->relationLoaded('roles')) {
            $usuario->load('roles');
        }
        $roles = $usuario->roles->pluck('Nombre')->map(fn ($r) => strtolower((string) $r))->all();
        $esStaff = in_array('administrador', $roles, true) || in_array('revisor', $roles, true);

        if (! $esStaff && $solicitud !== null && (int) $solicitud->ID_Solicitante !== (int) $usuario->ID_Usuarios) {
            throw new AuthorizationException('No tiene autorización para cargar documentos en este expediente.');
        }

        // Regla: Control de versiones - Almacenamiento seguro e independiente (sin sobreescritura)
        $ext = $archivo->getClientOriginalExtension();
        $nombreArchivoUnico = sprintf(
            'doc_%d_v_%d_%s%s',
            $documento->ID_Documento,
            now()->timestamp,
            bin2hex(random_bytes(4)),
            $ext !== '' ? '.'.$ext : ''
        );

        $ruta = $archivo->storeAs(
            sprintf('expedientes/%d', $documento->ID_Solicitud),
            $nombreArchivoUnico,
            'local'
        );

        try {
            return DB::transaction(function () use ($documento, $archivo, $usuario, $ruta, $nombreArchivoUnico): VersionDoc {
                // Crear registro en versiones_doc con la ruta real y nombre original
                $versionDoc = VersionDoc::create([
                    'ID_Documento' => $documento->ID_Documento,
                    'Fecha_Carga' => now(),
                    'Ruta_Archivo' => $ruta,
                    'Nombre_Original' => $archivo->getClientOriginalName(),
                ]);

                // Actualizar estado del documento
                $documento->update([
                    'Estado_Doc' => 'En Revisión',
                ]);

                // Regla: Auditoría y Bitácora obligatoria
                Bitacora::create([
                    'ID_Usuarios' => $usuario->ID_Usuarios,
                    'ID_Solicitud' => $documento->ID_Solicitud,
                    'Accion' => 'Actualización de Documento',
                    'Descripcion' => sprintf(
                        'Se cargó la versión #%d del documento #%d (Solicitud #%d). Archivo: %s',
                        $versionDoc->ID_Version_Doc,
                        $documento->ID_Documento,
                        $documento->ID_Solicitud,
                        $nombreArchivoUnico
                    ),
                    'Fecha_Creacion' => now(),
                ]);

                return $versionDoc;
            });
        } catch (\Throwable $e) {
            if (is_string($ruta) && $ruta !== '') {
                Storage::disk('local')->delete($ruta);
            }

            throw $e;
        }
    }

    /**
     * Valida si todos los requisitos obligatorios de la versión del trámite cuentan con
     * registro Documento y al menos una versión cargada.
     */
    public function validarRequisitosCompletos(Solicitud $solicitud): bool
    {
        $version = $solicitud->relationLoaded('versionTramite')
            ? $solicitud->versionTramite
            : $solicitud->versionTramite()->with('requisitos')->first();

        if ($version === null) {
            return false;
        }

        $requisitos = $version->relationLoaded('requisitos')
            ? $version->requisitos
            : $version->requisitos()->get();

        $obligatoriosIds = $requisitos
            ->filter(fn (Requisito $req): bool => strtolower((string) $req->Prioridad) === 'obligatorio')
            ->pluck('ID_Requisitos');

        if ($obligatoriosIds->isEmpty()) {
            return true;
        }

        $documentos = $solicitud->relationLoaded('documentos')
            ? $solicitud->documentos
            : $solicitud->documentos()->withCount('versionesDoc')->get();

        if ($solicitud->relationLoaded('documentos')) {
            $documentos->loadMissing('versionesDoc');
        }

        $docsPorRequisito = $documentos->keyBy('ID_Requisitos');

        foreach ($obligatoriosIds as $reqId) {
            /** @var Documento|null $doc */
            $doc = $docsPorRequisito->get($reqId);
            if ($doc === null) {
                return false;
            }

            $tieneVersion = $doc->relationLoaded('versionesDoc')
                ? $doc->versionesDoc->isNotEmpty()
                : ((int) ($doc->versiones_doc_count ?? $doc->versionesDoc()->count()) > 0);

            if (! $tieneVersion) {
                return false;
            }
        }

        return true;
    }
}
