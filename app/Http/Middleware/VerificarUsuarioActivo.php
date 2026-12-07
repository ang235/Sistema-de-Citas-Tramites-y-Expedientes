<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerificarUsuarioActivo
{
    /**
     * Invalida la sesión si la cuenta del usuario autenticado fue deshabilitada.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->Activo) {
            Auth::logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Esta cuenta se encuentra deshabilitada.',
                ], 403);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta se encuentra deshabilitada. Contacte a la administración.',
            ]);
        }

        return $next($request);
    }
}
