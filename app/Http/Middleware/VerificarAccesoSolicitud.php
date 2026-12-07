<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\AsignacionRevisor;
use App\Models\Documento;
use App\Models\Folio;
use App\Models\Observacion;
use App\Models\Solicitud;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarAccesoSolicitud
{
    /**
     * Verifica que el usuario autenticado tenga permisos sobre el expediente solicitado.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario|null $user */
        $user = $request->user();

        if ($user === null) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'No autenticado.',
                ], 401);
            }

            return redirect()->guest(route('login', [], false));
        }

        $solicitud = $this->resolverSolicitud($request);

        if ($solicitud === null) {
            abort(404, 'El expediente o solicitud solicitada no fue encontrada.');
        }

        if (! $user->relationLoaded('roles')) {
            $user->load('roles');
        }

        // 1. Administradores y Supervisores tienen acceso global
        if ($user->esAdministrador() || $user->esSupervisor()) {
            return $next($request);
        }

        // 2. Revisores únicamente sobre expedientes con asignación activa
        if ($user->esRevisor()) {
            $estaAsignado = AsignacionRevisor::query()
                ->where('ID_Solicitud', $solicitud->ID_Solicitud)
                ->where('ID_Revisor', $user->ID_Usuarios)
                ->where(fn ($q) => $q->where('Estado_Asignacion', 'Activo')->orWhereNull('Estado_Asignacion'))
                ->exists();

            if ($estaAsignado) {
                return $next($request);
            }
        }

        // 3. El solicitante titular ciudadano únicamente sobre sus propios expedientes
        if ($user->esCiudadano() && (int) $solicitud->ID_Solicitante === (int) $user->ID_Usuarios) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'No tiene autorización para visualizar o gestionar este expediente.',
            ], 403);
        }

        abort(403, 'Acceso denegado: este expediente pertenece a otro ciudadano o no le ha sido asignado.');
    }

    /**
     * Resuelve la instancia de Solicitud a partir de los distintos parámetros de ruta del sistema.
     */
    protected function resolverSolicitud(Request $request): ?Solicitud
    {
        $paramSolicitud = $request->route('solicitud')
            ?? $request->route('idSolicitud')
            ?? $request->route('ID_Solicitud')
            ?? $request->route('id');

        if ($paramSolicitud !== null) {
            return $paramSolicitud instanceof Solicitud
                ? $paramSolicitud
                : Solicitud::find((int) $paramSolicitud);
        }

        $codigoFolio = $request->route('codigoFolio');
        if ($codigoFolio !== null) {
            return Folio::with('solicitud')
                ->where('Codigo_Folio', (string) $codigoFolio)
                ->first()
                ?->solicitud;
        }

        $idDocumento = $request->route('idDocumento');
        if ($idDocumento !== null) {
            return Documento::with('solicitud')->find((int) $idDocumento)?->solicitud;
        }

        $idObservacion = $request->route('idObservacion');
        if ($idObservacion !== null) {
            return Observacion::with('revision.asignacion.solicitud')
                ->find((int) $idObservacion)
                ?->revision
                ?->asignacion
                ?->solicitud;
        }

        $idAsignacion = $request->route('idAsignacion');
        if ($idAsignacion !== null) {
            return AsignacionRevisor::with('solicitud')
                ->find((int) $idAsignacion)
                ?->solicitud;
        }

        return null;
    }
}
