<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\BitacoraController;
use App\Http\Controllers\Admin\RequisitoController;
use App\Http\Controllers\Admin\TipoTramiteController;
use App\Http\Controllers\Admin\UsuarioAdminController;
use App\Http\Controllers\Admin\VersionTramiteController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Ciudadano\ChatbotController;
use App\Http\Controllers\Ciudadano\CitaCiudadanoController;
use App\Http\Controllers\Ciudadano\ExpedienteCiudadanoController;
use App\Http\Controllers\Ciudadano\SolicitudCiudadanoController;
use App\Http\Controllers\Ciudadano\TramiteCiudadanoController;
use App\Http\Controllers\Operativo\AsignacionController;
use App\Http\Controllers\Operativo\CitaOperativaController;
use App\Http\Controllers\Operativo\DashboardOperativoController;
use App\Http\Controllers\Operativo\MesaDictamenController;
use App\Http\Controllers\Operativo\ResolucionController;
use App\Http\Controllers\Operativo\RevisorDashboardController;
use Illuminate\Support\Facades\Route;

// Rutas Públicas & Portal Ciudadano
Route::get('/', [TramiteCiudadanoController::class, 'home'])->name('home');
Route::get('/ayuda', fn () => view('public.ayuda.index'))->name('ayuda.index');
Route::post('/asistente/chat', [ChatbotController::class, 'chat'])->name('asistente.chat');

// Catálogo de trámites
Route::get('/tramites', [TramiteCiudadanoController::class, 'index'])->name('tramites.index');
Route::get('/tramites/{id}', [TramiteCiudadanoController::class, 'show'])->name('tramites.show');

// Rutas exclusivas para Ciudadanos/Solicitantes autenticados
// Revisores, Supervisores y Administradores son redirigidos a su panel institucional
Route::middleware(['auth', 'role:ciudadano'])->group(function (): void {
    // Expedientes y Seguimiento (sólo trámites propios del ciudadano)
    Route::get('/expedientes', [ExpedienteCiudadanoController::class, 'index'])->name('expedientes.index');
    Route::get('/expedientes/{codigoFolio}', [ExpedienteCiudadanoController::class, 'show'])
        ->middleware('expediente.acceso')
        ->name('expedientes.show');
    Route::get('/expedientes/{codigoFolio}/resolucion/pdf', [ResolucionController::class, 'descargarPdfPorFolio'])
        ->middleware('expediente.acceso')
        ->name('expedientes.resolucion.pdf');
    Route::get('/expedientes/documentos/{idDocumento}/archivo', [MesaDictamenController::class, 'verArchivo'])
        ->middleware('expediente.acceso')
        ->name('expedientes.documentos.archivo');
    Route::post('/expedientes/observacion/{idObservacion}/solventar', [ExpedienteCiudadanoController::class, 'solventarObservacion'])
        ->middleware('expediente.acceso')
        ->name('expedientes.solventar');

    // Inicio de solicitud de trámite ciudadano
    Route::get('/tramites/{idTipoTramite}/iniciar', [SolicitudCiudadanoController::class, 'create'])->name('solicitudes.create');
    Route::post('/solicitudes', [SolicitudCiudadanoController::class, 'store'])->name('solicitudes.store');

    // Citas Ciudadanas (agendar, ver, cancelar — solo para ciudadano)
    Route::get('/citas', [CitaCiudadanoController::class, 'index'])->name('citas.index');
    Route::get('/citas/agendar', [CitaCiudadanoController::class, 'create'])->name('citas.create');
    Route::post('/citas', [CitaCiudadanoController::class, 'store'])->name('citas.store');
    Route::post('/citas/{idCita}/cancelar', [CitaCiudadanoController::class, 'cancelar'])->name('citas.cancelar');

    // Perfil personal del ciudadano
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

// Pase digital y descarga PDF de cita (disponible para el ciudadano y autoridades operativas)
Route::middleware('auth')->group(function (): void {
    Route::get('/citas/{idCita}/pase', [CitaCiudadanoController::class, 'paseDigital'])->name('citas.pase');
    Route::get('/citas/{idCita}/pase/pdf', [CitaCiudadanoController::class, 'pasePdf'])->name('citas.pase.pdf');
});

/*
|--------------------------------------------------------------------------
| Autenticación & Cuenta
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Portal Interno — Enterprise / Operativo & Administración
|--------------------------------------------------------------------------
*/
Route::prefix('portal')->name('portal.')->middleware(['auth', 'role:revisor,supervisor,admin'])->group(function (): void {
    // Dashboard y KPIs
    Route::get('/dashboard', [DashboardOperativoController::class, 'index'])->name('dashboard');
    Route::get('/supervisor/dashboard', [DashboardOperativoController::class, 'supervisorIndex'])
        ->middleware('role:supervisor,admin')
        ->name('supervisor-dashboard');
    Route::get('/revisor/panel', [RevisorDashboardController::class, 'index'])
        ->middleware('role:revisor,admin')
        ->name('revisor-dashboard');

    // Matriz de Asignaciones y Carga de Trabajo (solo Supervisión / Administración)
    Route::middleware('role:supervisor,admin')->group(function (): void {
        Route::get('/matriz-cargas', [AsignacionController::class, 'index'])->name('matriz-cargas');
        Route::post('/asignaciones', [AsignacionController::class, 'store'])->name('asignaciones.store');
        Route::post('/asignaciones/auto', [AsignacionController::class, 'autoAsignar'])->name('asignaciones.auto');
    });

    // Mesa de Dictamen & Evaluación de Expedientes
    Route::get('/mesa-dictamen', [MesaDictamenController::class, 'index'])->name('mesa-dictamen');
    Route::get('/expedientes/{idSolicitud}/evaluar', [MesaDictamenController::class, 'show'])
        ->middleware('expediente.acceso')
        ->name('expedientes.evaluar');
    Route::get('/documentos/{idDocumento}/archivo', [MesaDictamenController::class, 'verArchivo'])
        ->middleware('expediente.acceso')
        ->name('documentos.archivo');
    Route::post('/documentos/{idDocumento}/evaluar', [MesaDictamenController::class, 'evaluarDocumento'])
        ->middleware(['role:revisor,admin', 'expediente.acceso'])
        ->name('documentos.evaluar');
    Route::post('/asignaciones/{idAsignacion}/revision', [MesaDictamenController::class, 'registrarRevision'])
        ->middleware(['role:revisor,admin', 'expediente.acceso'])
        ->name('revisiones.store');

    // Resoluciones
    Route::post('/expedientes/{idSolicitud}/resolucion', [ResolucionController::class, 'store'])
        ->middleware(['role:supervisor,admin', 'expediente.acceso'])
        ->name('resoluciones.store');
    Route::get('/expedientes/{idSolicitud}/resolucion/pdf', [ResolucionController::class, 'descargarPdf'])
        ->middleware('expediente.acceso')
        ->name('resoluciones.pdf');

    // Citas Operativas
    Route::get('/citas', [CitaOperativaController::class, 'index'])->name('citas');
    Route::patch('/citas/{idCita}/estado', [CitaOperativaController::class, 'actualizarEstado'])->name('citas.estado');

    // Módulos Exclusivos de Administración y Configuración Normativa
    Route::middleware('role:admin')->group(function (): void {
        // Configuración Normativa & Catálogos
        Route::get('/parametros', [TipoTramiteController::class, 'index'])->name('parametros');
        Route::post('/tipo-tramites', [TipoTramiteController::class, 'store'])->name('tipo-tramites.store');
        Route::put('/tipo-tramites/{id}', [TipoTramiteController::class, 'update'])->name('tipo-tramites.update');
        Route::delete('/tipo-tramites/{id}', [TipoTramiteController::class, 'destroy'])->name('tipo-tramites.destroy');

        Route::post('/version-tramites', [VersionTramiteController::class, 'store'])->name('version-tramites.store');
        Route::patch('/version-tramites/{id}/activar', [VersionTramiteController::class, 'activarVigencia'])->name('version-tramites.activar');
        Route::delete('/version-tramites/{id}', [VersionTramiteController::class, 'destroy'])->name('version-tramites.destroy');

        Route::post('/requisitos', [RequisitoController::class, 'store'])->name('requisitos.store');
        Route::delete('/requisitos/{id}', [RequisitoController::class, 'destroy'])->name('requisitos.destroy');

        // Usuarios y Roles
        Route::get('/usuarios', [UsuarioAdminController::class, 'index'])->name('usuarios');
        Route::post('/usuarios', [UsuarioAdminController::class, 'store'])->name('usuarios.store');
        Route::put('/usuarios/{id}/roles', [UsuarioAdminController::class, 'updateRoles'])->name('usuarios.roles');
        Route::delete('/usuarios/{id}', [UsuarioAdminController::class, 'destroy'])->name('usuarios.destroy');
    });

    // Auditoría y Bitácora (Disponible para Supervisión y Administración)
    Route::middleware('role:supervisor,admin')->group(function (): void {
        Route::get('/auditoria', [BitacoraController::class, 'index'])->name('auditoria');
    });
});
