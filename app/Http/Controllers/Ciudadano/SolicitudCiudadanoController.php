<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ciudadano;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ciudadano\StoreSolicitudRequest;
use App\Models\Bitacora;
use App\Models\DatoSolicitud;
use App\Models\Documento;
use App\Models\Folio;
use App\Models\Solicitud;
use App\Models\TipoTramite;
use App\Models\VersionDoc;
use App\Models\VersionTramite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SolicitudCiudadanoController extends Controller
{
    public function create(int $idTipoTramite): View|RedirectResponse
    {
        /** @var TipoTramite|null $tramite */
        $tramite = TipoTramite::where('Estado_Tipo_Tr', 'Activo')
            ->with(['versiones' => function ($query): void {
                $query->where('Estado_Ver_Tr', 'Vigente')->with('requisitos');
            }])
            ->find($idTipoTramite);

        if (! $tramite) {
            return redirect()->route('tramites.index')
                ->with('error', 'El trámite seleccionado no se encuentra disponible.');
        }

        /** @var VersionTramite|null $versionVigente */
        $versionVigente = $tramite->versiones->first();

        if (! $versionVigente) {
            return redirect()->route('tramites.index')
                ->with('error', 'El trámite no cuenta con una versión vigente para inicio telemático.');
        }

        return view('public.solicitudes.create', [
            'tramite' => $tramite,
            'versionVigente' => $versionVigente,
        ]);
    }

    public function store(StoreSolicitudRequest $request): RedirectResponse
    {
        $idUsuario = (int) Auth::id();
        $idVersionTramite = (int) $request->validated('id_version_tramite');
        $year = date('Y');
        $rutasSubidas = [];

        try {
            $solicitud = Cache::lock("folio_generation_{$year}", 10)->block(5, function () use ($request, $idUsuario, $idVersionTramite, $year, &$rutasSubidas): Solicitud {
                return DB::transaction(function () use ($request, $idUsuario, $idVersionTramite, $year, &$rutasSubidas): Solicitud {
                    /** @var VersionTramite $versionTramite */
                    $versionTramite = VersionTramite::with(['tipoTramite', 'requisitos'])
                        ->lockForUpdate()
                        ->where('ID_Version_Tramite', $idVersionTramite)
                        ->firstOrFail();

                    if ($versionTramite->Estado_Ver_Tr !== 'Vigente' || $versionTramite->tipoTramite?->Estado_Tipo_Tr !== 'Activo') {
                        abort(422, 'La versión o tipo de trámite seleccionado no se encuentra vigente o activo.');
                    }

                    // 1. Crear la Solicitud
                    $solicitud = Solicitud::create([
                        'ID_Solicitante' => $idUsuario,
                        'ID_Version_Tramite' => $versionTramite->ID_Version_Tramite,
                        'Fecha_Creacion_Solicitud' => now(),
                        'Estado_Solicitud' => 'Radicada',
                    ]);

                    // 2. Generar el Folio oficial
                    $ultimoFolio = Folio::query()
                        ->where('Codigo_Folio', 'LIKE', "SETC-{$year}-%")
                        ->lockForUpdate()
                        ->orderByDesc('ID_Folio')
                        ->first();

                    $consecutivo = 1;
                    if ($ultimoFolio !== null && preg_match('/SETC-\d{4}-(\d+)/', (string) $ultimoFolio->Codigo_Folio, $matches)) {
                        $consecutivo = ((int) $matches[1]) + 1;
                    }

                    $codigoFolio = sprintf('SETC-%s-%05d', $year, $consecutivo);

                    Folio::create([
                        'ID_Solicitud' => $solicitud->ID_Solicitud,
                        'Codigo_Folio' => $codigoFolio,
                        'Fecha_Emision' => now(),
                    ]);

                    // 3. Registrar datos complementarios
                    if ($request->filled('descripcion')) {
                        DatoSolicitud::create([
                            'ID_Solicitud' => $solicitud->ID_Solicitud,
                            'Descripcion_Sol' => (string) $request->validated('descripcion'),
                        ]);
                    }

                    // 4. Crear los registros de documentos según los requisitos normativos
                    $archivos = $request->file('documentos', []);

                    foreach ($versionTramite->requisitos as $requisito) {
                        $doc = Documento::create([
                            'ID_Solicitud' => $solicitud->ID_Solicitud,
                            'ID_Requisitos' => $requisito->ID_Requisitos,
                            'Estado_Doc' => isset($archivos[$requisito->ID_Requisitos]) ? 'Cargado' : 'Pendiente',
                        ]);

                        if (isset($archivos[$requisito->ID_Requisitos])) {
                            $file = $archivos[$requisito->ID_Requisitos];
                            $ruta = $file->store("expedientes/{$solicitud->ID_Solicitud}", 'local');
                            $rutasSubidas[] = $ruta;

                            VersionDoc::create([
                                'ID_Documento' => $doc->ID_Documento,
                                'Fecha_Carga' => now(),
                                'Ruta_Archivo' => $ruta,
                                'Nombre_Original' => $file->getClientOriginalName(),
                            ]);
                        }
                    }

                    // 5. Auditoría en Bitácora
                    Bitacora::create([
                        'ID_Usuarios' => $idUsuario,
                        'ID_Solicitud' => $solicitud->ID_Solicitud,
                        'Accion' => 'Creación de expediente de solicitud',
                        'Descripcion' => "Se ha generado la solicitud con folio {$codigoFolio}.",
                        'Fecha_Creacion' => now(),
                    ]);

                    return $solicitud;
                });
            });
        } catch (\Throwable $e) {
            foreach ($rutasSubidas as $ruta) {
                if (is_string($ruta) && $ruta !== '') {
                    Storage::disk('local')->delete($ruta);
                }
            }

            throw $e;
        }

        $solicitud->load('folio');
        $codigoFolio = $solicitud->folio?->Codigo_Folio ?? (string) $solicitud->ID_Solicitud;

        return redirect()->route('expedientes.show', ['codigoFolio' => $codigoFolio])
            ->with('success', "Expediente {$codigoFolio} registrado exitosamente.");
    }
}
