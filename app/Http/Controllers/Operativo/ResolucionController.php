<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operativo;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RedirigirLocalhostAIp;
use App\Http\Requests\Operativo\EmitirResolucionRequest;
use App\Models\AsignacionRevisor;
use App\Models\Bitacora;
use App\Models\Folio;
use App\Models\Resolucion;
use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

class ResolucionController extends Controller
{
    public function store(EmitirResolucionRequest $request, int $idSolicitud): RedirectResponse
    {
        /** @var Usuario|null $user */
        $user = Auth::user();
        abort_if(! $user, 401);

        if (! $user->esSupervisor() && ! $user->esAdministrador()) {
            abort(403, 'Solo un usuario con rol de Supervisor o Administrador tiene facultades para emitir resoluciones formales.');
        }

        $idSupervisor = (int) $user->ID_Usuarios;

        $error = DB::transaction(function () use ($request, $idSolicitud, $user, $idSupervisor): ?string {
            /** @var Solicitud $solicitud */
            $solicitud = Solicitud::with(['folio', 'resoluciones'])
                ->lockForUpdate()
                ->findOrFail($idSolicitud);

            if ($solicitud->resoluciones->isNotEmpty() || $solicitud->Estado_Solicitud === 'Concluido') {
                return 'El expediente ya cuenta con resolución formal emitida y no puede ser modificado.';
            }

            if ($user->esSupervisor() && ! $user->esAdministrador()) {
                if (! in_array($solicitud->Estado_Solicitud, ['Aprobado', 'Rechazado'], true)) {
                    return 'El supervisor no puede aprobar o resolver un expediente sin un dictamen técnico previo emitido por el revisor.';
                }

                $tipoSolicitado = $request->validated('tipo_resolucion');
                if ($solicitud->Estado_Solicitud === 'Aprobado' && $tipoSolicitado !== 'Favorable') {
                    return 'Un expediente dictaminado como Aprobado únicamente puede formalizarse con resolución Favorable.';
                }
                if ($solicitud->Estado_Solicitud === 'Rechazado' && $tipoSolicitado === 'Favorable') {
                    return 'El supervisor no puede emitir una resolución Favorable sobre un expediente rechazado por el revisor.';
                }
            }

            $tipoResolucion = $request->validated('tipo_resolucion');
            $comentarios = $request->validated('comentarios');

            $resolucion = Resolucion::create([
                'ID_Solicitud' => $solicitud->ID_Solicitud,
                'ID_Supervisor' => $idSupervisor,
                'Fecha_Emision_Resolucion' => now(),
                'Tipo_Resolucion' => $tipoResolucion,
            ]);

            // Sincronizar estado final del expediente
            if ($tipoResolucion === 'Favorable') {
                $solicitud->update(['Estado_Solicitud' => 'Aprobado']);
            } elseif (in_array($tipoResolucion, ['Desfavorable', 'Inadmisible', 'Cancelada'], true)) {
                $solicitud->update(['Estado_Solicitud' => 'Rechazado']);
            }

            $folio = $solicitud->folio?->Codigo_Folio ?? "EXP-{$solicitud->ID_Solicitud}";
            $detalleBitacora = "Expediente {$folio} (#{$solicitud->ID_Solicitud}) concluido formalmente con Resolución {$tipoResolucion} (RES-{$resolucion->ID_Resolucion}).";
            if (! empty($comentarios)) {
                $detalleBitacora .= " Fundamentación: {$comentarios}";
            }

            Bitacora::create([
                'ID_Usuarios' => $idSupervisor,
                'ID_Solicitud' => $solicitud->ID_Solicitud,
                'Accion' => 'Expediente Concluido: Resolución Formal Emitida',
                'Descripcion' => $detalleBitacora,
                'Fecha_Creacion' => now(),
            ]);

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Resolución formal emitida y registrada en el expediente.');
    }

    public function descargarPdf(int $idSolicitud): PdfBuilder
    {
        /** @var Usuario|null $user */
        $user = Auth::user();
        abort_if(! $user, 401);

        /** @var Solicitud $solicitud */
        $solicitud = Solicitud::with([
            'solicitante',
            'versionTramite.tipoTramite',
            'folio',
            'resoluciones.supervisor',
            'asignaciones.revisor',
        ])->findOrFail($idSolicitud);

        abort_if($solicitud->resoluciones->isEmpty(), 404, 'Este expediente no cuenta con resolución emitida aún.');

        if (! $user->esAdministrador() && ! $user->esSupervisor()) {
            if ($user->esRevisor()) {
                $asignado = AsignacionRevisor::where('ID_Solicitud', $solicitud->ID_Solicitud)
                    ->where('ID_Revisor', $user->ID_Usuarios)
                    ->where(fn ($q) => $q->where('Estado_Asignacion', 'Activo')->orWhereNull('Estado_Asignacion'))
                    ->exists();
                abort_if(! $asignado, 403, 'No tiene autorización para consultar la resolución de este expediente.');
            } elseif ($user->esCiudadano()) {
                abort_if((int) $solicitud->ID_Solicitante !== (int) $user->ID_Usuarios, 403, 'No tiene autorización para consultar la resolución de este expediente.');
            } else {
                abort(403, 'No tiene autorización para consultar la resolución de este expediente.');
            }
        }

        $resolucion = $solicitud->resoluciones->last();
        $folio = $solicitud->folio?->Codigo_Folio ?? "EXP-{$idSolicitud}";
        $qrHost = request()->getHost();
        $qrUrl = route('expedientes.show', ['codigoFolio' => $folio]);
        if (($qrHost === 'localhost' || $qrHost === '127.0.0.1') && $lanIp = RedirigirLocalhostAIp::obtenerIpRedActiva()) {
            $qrUrl = preg_replace('#^https?://(localhost|127\.0\.0\.1)#', 'http://'.$lanIp, $qrUrl);
        }

        return Pdf::view('pdf.resolucion', [
            'solicitud' => $solicitud,
            'resolucion' => $resolucion,
            'folio' => $folio,
            'qrUrl' => $qrUrl,
        ])
            ->format('a4')
            ->name("SETC-Resolucion-{$folio}.pdf");
    }

    /**
     * Permite la descarga pública de la resolución a través del código de folio oficial.
     */
    public function descargarPdfPorFolio(string $codigoFolio): PdfBuilder
    {
        $folio = Folio::where('Codigo_Folio', $codigoFolio)->firstOrFail();

        return $this->descargarPdf((int) $folio->ID_Solicitud);
    }
}
