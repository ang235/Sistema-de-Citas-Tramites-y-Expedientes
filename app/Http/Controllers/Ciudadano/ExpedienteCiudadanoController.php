<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ciudadano;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ciudadano\SolventarObservacionRequest;
use App\Models\Bitacora;
use App\Models\Documento;
use App\Models\Folio;
use App\Models\Observacion;
use App\Models\Respuesta;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Models\VersionDoc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ExpedienteCiudadanoController extends Controller
{
    public function index(Request $request): View
    {
        $idUsuario = (int) Auth::id();
        $codigoFolio = $request->query('folio');

        $solicitudes = Solicitud::query()
            ->where('ID_Solicitante', $idUsuario)
            ->when($codigoFolio, function ($query, $folio): void {
                $query->whereHas('folio', function ($q) use ($folio): void {
                    $q->where('Codigo_Folio', 'like', "%{$folio}%");
                });
            })
            ->with(['folio', 'versionTramite.tipoTramite', 'documentos', 'resoluciones'])
            ->latest('ID_Solicitud')
            ->paginate(10);

        return view('public.expedientes.index', [
            'solicitudes' => $solicitudes,
            'busquedaFolio' => $codigoFolio,
        ]);
    }

    public function show(string $codigoFolio): View
    {
        /** @var Folio $folio */
        $folio = Folio::where('Codigo_Folio', $codigoFolio)->firstOrFail();

        /** @var Solicitud $solicitud */
        $solicitud = Solicitud::with([
            'solicitante',
            'versionTramite.tipoTramite',
            'versionTramite.requisitos',
            'folio',
            'datosSolicitud',
            'documentos.requisito',
            'documentos.versiones',
            'asignaciones.revisiones.observaciones.respuestas',
            'citas',
            'resoluciones.supervisor',
        ])->findOrFail($folio->ID_Solicitud);

        /** @var Usuario|null $user */
        $user = Auth::user();
        if ($user !== null && ! $user->esAdministrador() && ! $user->esRevisor() && ! $user->esSupervisor()) {
            abort_if($solicitud->ID_Solicitante !== $user->ID_Usuarios, 403, 'No tiene autorización para consultar este expediente.');
        }

        return view('public.expedientes.show', [
            'solicitud' => $solicitud,
            'folio' => $folio,
        ]);
    }

    public function solventarObservacion(SolventarObservacionRequest $request, int $idObservacion): RedirectResponse
    {
        /** @var Observacion $observacionInicial */
        $observacionInicial = Observacion::with(['revision.asignacion.solicitud.folio'])->findOrFail($idObservacion);
        $solicitudInicial = $observacionInicial->revision->asignacion->solicitud;

        // Validar propiedad del solicitante si está autenticado
        if (Auth::check() && (int) $solicitudInicial->ID_Solicitante !== (int) Auth::id()) {
            abort(403, 'No tiene autorización para solventar este expediente.');
        }

        $rutaSubida = null;

        try {
            $resultado = DB::transaction(function () use ($request, $idObservacion, $solicitudInicial, &$rutaSubida): array {
                /** @var Solicitud $solicitud */
                $solicitud = Solicitud::with(['folio', 'documentos', 'resoluciones'])
                    ->lockForUpdate()
                    ->findOrFail($solicitudInicial->ID_Solicitud);

                /** @var Observacion $observacion */
                $observacion = Observacion::lockForUpdate()->findOrFail($idObservacion);

                if (! $observacion->estaAbierta()) {
                    return ['error' => 'Esta observación ya fue solventada o cerrada previamente.', 'codigo' => null];
                }

                if ($solicitud->resoluciones->isNotEmpty() || $solicitud->Estado_Solicitud === 'Concluido') {
                    return ['error' => 'El expediente ya cuenta con resolución emitida y no admite subsanaciones.', 'codigo' => null];
                }

                if ($solicitud->Estado_Solicitud === 'Rechazado' || $solicitud->documentos->where('Estado_Doc', 'Rechazado')->isNotEmpty()) {
                    return ['error' => 'El expediente ha sido rechazado. Para volver a intentar debe comenzar de nuevo el trámite creando otro expediente.', 'codigo' => null];
                }

                if ($solicitud->Estado_Solicitud !== 'Observado') {
                    return ['error' => 'Solo se pueden solventar observaciones cuando el expediente se encuentra en estado Observado.', 'codigo' => null];
                }

                if ($solicitud->haAlcanzadoLimiteSubsanaciones()) {
                    return ['error' => 'Se ha alcanzado el límite máximo de '.Solicitud::MAX_SUBSANACIONES.' subsanaciones permitidas para este expediente.', 'codigo' => null];
                }

                $idVersionDoc = null;

                if ($request->hasFile('archivo')) {
                    $idDocSolicitado = $request->validated('id_documento');
                    /** @var Documento|null $doc */
                    if ($idDocSolicitado !== null) {
                        $doc = $solicitud->documentos->firstWhere('ID_Documento', (int) $idDocSolicitado);
                        if ($doc === null || in_array($doc->Estado_Doc, ['Aprobado', 'Rechazado'], true)) {
                            return ['error' => 'El documento seleccionado para adjuntar la subsanación no es válido.', 'codigo' => null];
                        }
                    } else {
                        $doc = $solicitud->documentos->first(fn ($d): bool => $d->Estado_Doc === 'Observado')
                            ?? $solicitud->documentos->first(fn ($d): bool => $d->Estado_Doc === 'Pendiente');
                    }

                    if ($doc !== null) {
                        $archivo = $request->file('archivo');
                        $rutaSubida = $archivo->store("expedientes/{$solicitud->ID_Solicitud}", 'local');

                        $versionDoc = VersionDoc::create([
                            'ID_Documento' => $doc->ID_Documento,
                            'Fecha_Carga' => now(),
                            'Ruta_Archivo' => $rutaSubida,
                            'Nombre_Original' => $archivo->getClientOriginalName(),
                        ]);
                        $idVersionDoc = $versionDoc->ID_Version_Doc;

                        $doc->update(['Estado_Doc' => 'Subsanado']);
                    }
                }

                Respuesta::create([
                    'ID_Observacion' => $observacion->ID_Observacion,
                    'ID_Version_Doc' => $idVersionDoc,
                    'Mensaje_Respuesta' => $request->validated('mensaje_respuesta'),
                    'Fecha_Respuesta' => now(),
                ]);

                // Cerrar únicamente la observación respondida
                $observacion->update(['Estado_Obs' => 'Subsanada']);

                // Solo pasar el expediente a En_Revision cuando no queden observaciones abiertas
                $quedanAbiertas = Observacion::whereHas('revision.asignacion', fn ($q) => $q->where('ID_Solicitud', $solicitud->ID_Solicitud))
                    ->where('Estado_Obs', 'Abierta')
                    ->exists();

                if (! $quedanAbiertas) {
                    $solicitud->update(['Estado_Solicitud' => 'En_Revision']);
                }

                Bitacora::create([
                    'ID_Usuarios' => (int) Auth::id(),
                    'ID_Solicitud' => $solicitud->ID_Solicitud,
                    'Accion' => 'Subsanación de observación',
                    'Descripcion' => "Respuesta ingresada para la observación #{$observacion->ID_Observacion} en el expediente #{$solicitud->ID_Solicitud}.",
                    'Fecha_Creacion' => now(),
                ]);

                return [
                    'error' => null,
                    'codigo' => $solicitud->folio?->Codigo_Folio ?? (string) $solicitud->ID_Solicitud,
                ];
            });
        } catch (\Throwable $e) {
            if (is_string($rutaSubida) && $rutaSubida !== '') {
                Storage::disk('local')->delete($rutaSubida);
            }

            throw $e;
        }

        if ($resultado['error'] !== null) {
            if (is_string($rutaSubida) && $rutaSubida !== '') {
                Storage::disk('local')->delete($rutaSubida);
            }

            return back()->with('error', $resultado['error']);
        }

        return redirect()->route('expedientes.show', ['codigoFolio' => $resultado['codigo']])
            ->with('success', 'Observación solventada exitosamente.');
    }
}
