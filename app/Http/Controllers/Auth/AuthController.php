<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Bitacora;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $credentials = [
            'Email' => $request->validated('email'),
            'password' => $request->validated('password'),
        ];

        /** @var Usuario|null $usuario */
        $usuario = Usuario::where('Email', $request->validated('email'))->first();

        if ($usuario !== null && Hash::check($request->validated('password'), $usuario->Contrasena)) {
            if (! ($usuario->Activo ?? true)) {
                return back()->withErrors([
                    'email' => 'Esta cuenta institucional se encuentra deshabilitada temporalmente. Contacte a la administración.',
                ])->onlyInput('email');
            }

            Auth::login($usuario, $request->boolean('remember'));
            $request->session()->regenerate();

            // Asegurar carga fresca de roles asignados
            $usuario->load('roles');

            Bitacora::create([
                'ID_Usuarios' => (int) $usuario->ID_Usuarios,
                'Accion' => 'Inicio de sesión',
                'Descripcion' => "Inicio de sesión exitoso de {$usuario->Nombre} ({$usuario->Email}).",
                'Fecha_Creacion' => now(),
            ]);

            // Redirección inteligente según rol institucional
            if ($usuario->esAdministrador()) {
                return redirect()->route('portal.dashboard');
            }

            if ($usuario->esSupervisor()) {
                return redirect()->route('portal.supervisor-dashboard');
            }

            if ($usuario->esRevisor()) {
                return redirect()->route('portal.revisor-dashboard');
            }

            return redirect()->route('expedientes.index');
        }

        return back()->withErrors([
            'email' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('email');
    }

    public function showRegisterForm(): View
    {
        return view('auth.register');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        $nombreCompleto = (string) preg_replace('/\s+/', ' ', trim(implode(' ', [
            $request->validated('nombres'),
            $request->validated('apellido_paterno'),
            $request->validated('apellido_materno'),
        ])));

        $usuario = Usuario::create([
            'Nombre' => $nombreCompleto,
            'Email' => $request->validated('email'),
            'Contrasena' => Hash::make($request->validated('password')),
            'Fecha_Creacion' => now(),
            'Activo' => true,
        ]);

        // Asignar rol Ciudadano por defecto (creándolo si no existe en BD limpia)
        $rolCiudadano = Rol::where('Nombre', 'like', '%Ciudadano%')->first()
            ?? Rol::where('Nombre', 'like', '%Solicitante%')->first()
            ?? Rol::firstOrCreate(
                ['Nombre' => 'Ciudadano'],
                ['Descripcion' => 'Usuario ciudadano o solicitante']
            );
        $usuario->roles()->attach($rolCiudadano->ID_Rol);

        $usuario->load('roles');

        Auth::login($usuario);
        $request->session()->regenerate();

        Bitacora::create([
            'ID_Usuarios' => $usuario->ID_Usuarios,
            'Accion' => 'Registro de ciudadano',
            'Descripcion' => 'Alta de nueva cuenta ciudadana.',
            'Fecha_Creacion' => now(),
        ]);

        return redirect()->intended(route('expedientes.index'))->with('success', 'Cuenta creada con éxito.');
    }

    public function logout(Request $request): RedirectResponse
    {
        /** @var Usuario|null $usuario */
        $usuario = Auth::user();
        if ($usuario !== null) {
            Bitacora::create([
                'ID_Usuarios' => (int) $usuario->ID_Usuarios,
                'Accion' => 'Cierre de sesión',
                'Descripcion' => "Cierre de sesión de {$usuario->Nombre} ({$usuario->Email}).",
                'Fecha_Creacion' => now(),
            ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('info', 'Has cerrado sesión.');
    }
}
