<?php

declare(strict_types=1);

use App\Http\Middleware\RegistrarBitacora;
use App\Models\AsignacionRevisor;
use App\Models\Bitacora;
use App\Models\Cita;
use App\Models\Documento;
use App\Models\Folio;
use App\Models\Observacion;
use App\Models\RecuperacionContrasena;
use App\Models\Requisito;
use App\Models\Resolucion;
use App\Models\Revision;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\TipoTramite;
use App\Models\Usuario;
use App\Models\VersionDoc;
use App\Models\VersionTramite;
use App\Services\ChatbotService;
use App\Services\CitaService;
use App\Services\DocumentoService;
use App\Services\ResolucionService;
use App\Services\SolicitudService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\Response;

uses(RefreshDatabase::class);

function crearUsuarioConRol(string $rolNombre, string $email, string $nombre = 'Usuario Test'): Usuario
{
    $rol = Rol::firstOrCreate(['Nombre' => $rolNombre]);
    $user = Usuario::create([
        'Nombre' => $nombre,
        'Email' => $email,
        'Contrasena' => Hash::make('password123'),
        'Activo' => true,
        'Fecha_Creacion' => now(),
    ]);
    $user->roles()->attach($rol->ID_Rol);

    return $user->load('roles');
}

test('ciudadanos son bloqueados de rutas del portal, evaluacion de documentos y asignaciones', function () {
    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_sec@test.gob', 'Maria Lopez');
    $revisor = crearUsuarioConRol('Revisor', 'rev_sec@test.gob', 'Carlos Revisor');
    $supervisor = crearUsuarioConRol('Supervisor', 'sup_sec@test.gob', 'Ana Supervisor');

    $tipo = TipoTramite::create(['Nombre' => 'Permiso Comercial', 'Estado_Tipo_Tr' => 'Activo']);
    $version = VersionTramite::create(['ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite, 'No_Version' => 'v1.0', 'Estado_Ver_Tr' => 'Vigente']);
    $req = Requisito::create(['ID_Version_Tramite' => $version->ID_Version_Tramite, 'Nombre' => 'INE', 'Prioridad' => 'Obligatorio']);

    $solicitud = Solicitud::create([
        'ID_Solicitante' => $ciudadano->ID_Usuarios,
        'ID_Version_Tramite' => $version->ID_Version_Tramite,
        'Estado_Solicitud' => 'En_Revision',
    ]);
    $doc = Documento::create(['ID_Solicitud' => $solicitud->ID_Solicitud, 'ID_Requisitos' => $req->ID_Requisitos, 'Estado_Doc' => 'Pendiente']);
    $asig = AsignacionRevisor::create([
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Revisor' => $revisor->ID_Usuarios,
        'ID_Asignador' => $supervisor->ID_Usuarios,
        'Estado_Asignacion' => 'Activo',
    ]);

    $this->actingAs($ciudadano)->get(route('portal.dashboard'))->assertForbidden();
    $this->actingAs($ciudadano)->get(route('portal.mesa-dictamen'))->assertForbidden();
    $this->actingAs($ciudadano)->post(route('portal.documentos.evaluar', $doc->ID_Documento), ['estado_doc' => 'Aprobado'])->assertForbidden();
    $this->actingAs($ciudadano)->post(route('portal.revisiones.store', $asig->ID_Asignacion), ['resultado' => 'Aprobado'])->assertForbidden();
    $this->actingAs($ciudadano)->post(route('portal.asignaciones.store'), [
        'id_solicitud' => $solicitud->ID_Solicitud,
        'id_revisor' => $revisor->ID_Usuarios,
    ])->assertForbidden();
    $this->actingAs($ciudadano)->post(route('portal.asignaciones.auto'))->assertForbidden();

    expect($doc->fresh()->Estado_Doc)->toBe('Pendiente');
    expect($solicitud->fresh()->Estado_Solicitud)->toBe('En_Revision');
});

test('usuario sin roles no obtiene rol ciudadano ni acceso a rutas ciudadanas', function () {
    $sinRol = Usuario::create([
        'Nombre' => 'Sin Rol',
        'Email' => 'sinrol@test.gob',
        'Contrasena' => Hash::make('password123'),
        'Activo' => true,
    ]);

    expect($sinRol->esCiudadano())->toBeFalse();
    $this->actingAs($sinRol)->get(route('expedientes.index'))->assertForbidden();
});

test('revisor sin asignacion activa es bloqueado de expedientes, readonly=1, archivos, resoluciones y pases', function () {
    Storage::fake('local');
    Pdf::fake();

    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_idor@test.gob', 'Pedro Perez');
    $revisorAsignado = crearUsuarioConRol('Revisor', 'rev1_idor@test.gob', 'Revisor Uno');
    $revisorAjeno = crearUsuarioConRol('Revisor', 'rev2_idor@test.gob', 'Revisor Dos');
    $supervisor = crearUsuarioConRol('Supervisor', 'sup_idor@test.gob', 'Supervisor Uno');

    $tipo = TipoTramite::create(['Nombre' => 'Licencia IDOR', 'Estado_Tipo_Tr' => 'Activo']);
    $version = VersionTramite::create(['ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite, 'No_Version' => 'v1.0', 'Estado_Ver_Tr' => 'Vigente']);
    $req = Requisito::create(['ID_Version_Tramite' => $version->ID_Version_Tramite, 'Nombre' => 'Comprobante']);

    $solicitud = Solicitud::create([
        'ID_Solicitante' => $ciudadano->ID_Usuarios,
        'ID_Version_Tramite' => $version->ID_Version_Tramite,
        'Estado_Solicitud' => 'Aprobado',
    ]);
    $doc = Documento::create(['ID_Solicitud' => $solicitud->ID_Solicitud, 'ID_Requisitos' => $req->ID_Requisitos, 'Estado_Doc' => 'Aprobado']);
    Storage::disk('local')->put("expedientes/{$solicitud->ID_Solicitud}/archivo.png", 'PNGDATA');
    VersionDoc::create([
        'ID_Documento' => $doc->ID_Documento,
        'Ruta_Archivo' => "expedientes/{$solicitud->ID_Solicitud}/archivo.png",
        'Nombre_Original' => 'comprobante.png',
        'Fecha_Carga' => now(),
    ]);

    // Asignación previa reasignada a otro revisor
    AsignacionRevisor::create([
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Revisor' => $revisorAjeno->ID_Usuarios,
        'ID_Asignador' => $supervisor->ID_Usuarios,
        'Estado_Asignacion' => 'Reasignado',
    ]);
    AsignacionRevisor::create([
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Revisor' => $revisorAsignado->ID_Usuarios,
        'ID_Asignador' => $supervisor->ID_Usuarios,
        'Estado_Asignacion' => 'Activo',
    ]);

    Resolucion::create([
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Supervisor' => $supervisor->ID_Usuarios,
        'Tipo_Resolucion' => 'Favorable',
        'Fecha_Emision_Resolucion' => now(),
    ]);

    $cita = Cita::create([
        'ID_Usuarios' => $ciudadano->ID_Usuarios,
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Revisor' => $revisorAsignado->ID_Usuarios,
        'Fecha' => now()->addDays(2)->toDateString(),
        'Hora' => '10:00:00',
        'Estado_Citas' => 'Programada',
    ]);

    // Revisor ajeno (o con asignación Reasignado) bloqueado incluso con ?readonly=1
    $this->actingAs($revisorAjeno)->get(route('portal.expedientes.evaluar', ['idSolicitud' => $solicitud->ID_Solicitud, 'readonly' => 1]))->assertForbidden();
    $this->actingAs($revisorAjeno)->get(route('portal.documentos.archivo', $doc->ID_Documento))->assertForbidden();
    $this->actingAs($revisorAjeno)->get(route('portal.resoluciones.pdf', $solicitud->ID_Solicitud))->assertForbidden();
    $this->actingAs($revisorAjeno)->get(route('citas.pase', $cita->ID_Citas))->assertForbidden();
    $this->actingAs($revisorAjeno)->get(route('citas.pase.pdf', $cita->ID_Citas))->assertForbidden();
    $this->actingAs($revisorAjeno)->post(route('portal.asignaciones.store'), [
        'id_solicitud' => $solicitud->ID_Solicitud,
        'id_revisor' => $revisorAjeno->ID_Usuarios,
    ])->assertForbidden();

    // Revisor asignado sí puede acceder y ver Content-Type real de PNG
    $this->actingAs($revisorAsignado)->get(route('portal.expedientes.evaluar', $solicitud->ID_Solicitud))->assertOk();
    $fileResp = $this->actingAs($revisorAsignado)->get(route('portal.documentos.archivo', $doc->ID_Documento));
    $fileResp->assertOk();
    expect($fileResp->headers->get('Content-Type'))->toContain('image/png');
    $this->actingAs($revisorAsignado)->get(route('portal.resoluciones.pdf', $solicitud->ID_Solicitud))->assertOk();
    $this->actingAs($revisorAsignado)->get(route('citas.pase', $cita->ID_Citas))->assertOk();
});

test('documento service guarda ruta y nombre original y verArchivo no devuelve archivo ajeno', function () {
    Storage::fake('local');

    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_doc@test.gob');
    $tipo = TipoTramite::create(['Nombre' => 'Tramite Doc', 'Estado_Tipo_Tr' => 'Activo']);
    $version = VersionTramite::create(['ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite, 'No_Version' => 'v1', 'Estado_Ver_Tr' => 'Vigente']);
    $req1 = Requisito::create(['ID_Version_Tramite' => $version->ID_Version_Tramite, 'Nombre' => 'Req 1', 'Prioridad' => 'Obligatorio']);
    $req2 = Requisito::create(['ID_Version_Tramite' => $version->ID_Version_Tramite, 'Nombre' => 'Req 2', 'Prioridad' => 'Obligatorio']);

    $solicitud = Solicitud::create(['ID_Solicitante' => $ciudadano->ID_Usuarios, 'ID_Version_Tramite' => $version->ID_Version_Tramite]);
    $doc1 = Documento::create(['ID_Solicitud' => $solicitud->ID_Solicitud, 'ID_Requisitos' => $req1->ID_Requisitos, 'Estado_Doc' => 'Pendiente']);
    $doc2 = Documento::create(['ID_Solicitud' => $solicitud->ID_Solicitud, 'ID_Requisitos' => $req2->ID_Requisitos, 'Estado_Doc' => 'Pendiente']);

    $archivo = UploadedFile::fake()->create('evidencia.jpg', 200, 'image/jpeg');
    $v1 = (new DocumentoService)->subirNuevaVersion($doc1, $archivo, $ciudadano);

    expect($v1->Ruta_Archivo)->not->toBeNull();
    expect($v1->Nombre_Original)->toBe('evidencia.jpg');
    expect(Storage::disk('local')->exists($v1->Ruta_Archivo))->toBeTrue();

    // doc2 no tiene archivo cargado: debe devolver 404 y no el archivo de doc1
    $this->actingAs($ciudadano)->get(route('expedientes.documentos.archivo', $doc2->ID_Documento))->assertNotFound();
});

test('subsanacion cierra solo la observacion respondida, bloquea solicitudes aprobadas y 5 obs en 1 revision no bloquean', function () {
    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_sub@test.gob');
    $revisor = crearUsuarioConRol('Revisor', 'rev_sub@test.gob');
    $supervisor = crearUsuarioConRol('Supervisor', 'sup_sub@test.gob');

    $tipo = TipoTramite::create(['Nombre' => 'Tramite Subsanacion', 'Estado_Tipo_Tr' => 'Activo']);
    $version = VersionTramite::create(['ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite, 'No_Version' => 'v1', 'Estado_Ver_Tr' => 'Vigente']);
    $solicitud = Solicitud::create(['ID_Solicitante' => $ciudadano->ID_Usuarios, 'ID_Version_Tramite' => $version->ID_Version_Tramite, 'Estado_Solicitud' => 'Observado']);
    Folio::create(['ID_Solicitud' => $solicitud->ID_Solicitud, 'Codigo_Folio' => 'SETC-2026-SUB01', 'Fecha_Emision' => now()]);

    $asig = AsignacionRevisor::create([
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Revisor' => $revisor->ID_Usuarios,
        'ID_Asignador' => $supervisor->ID_Usuarios,
        'Estado_Asignacion' => 'Activo',
    ]);
    $rev = Revision::create(['ID_Asignacion' => $asig->ID_Asignacion, 'Resultado' => 'Observado', 'Fecha_Revision' => now()]);

    $observaciones = [];
    for ($i = 1; $i <= 5; $i++) {
        $observaciones[] = Observacion::create(['ID_Revision' => $rev->ID_Revision, 'Detalles' => "Detalle {$i}", 'Estado_Obs' => 'Abierta']);
    }

    // 5 observaciones abiertas con 0 subsanaciones realizadas NO debe bloquear
    expect($solicitud->haAlcanzadoLimiteSubsanaciones())->toBeFalse();

    // Responder la primera deja las otras 4 Abierta y la solicitud en Observado
    $this->actingAs($ciudadano)->post(route('expedientes.solventar', $observaciones[0]->ID_Observacion), [
        'mensaje_respuesta' => 'Respuesta 1',
    ])->assertSessionHasNoErrors();

    expect($observaciones[0]->fresh()->Estado_Obs)->toBe('Subsanada');
    expect($observaciones[1]->fresh()->Estado_Obs)->toBe('Abierta');
    expect($solicitud->fresh()->Estado_Solicitud)->toBe('Observado');

    // No se puede volver a solventar una observación ya Subsanada
    $this->actingAs($ciudadano)->post(route('expedientes.solventar', $observaciones[0]->ID_Observacion), [
        'mensaje_respuesta' => 'Reintento',
    ])->assertSessionHas('error');

    // Tampoco se puede solventar si la solicitud ya está Aprobado
    $solicitud->update(['Estado_Solicitud' => 'Aprobado']);
    $this->actingAs($ciudadano)->post(route('expedientes.solventar', $observaciones[1]->ID_Observacion), [
        'mensaje_respuesta' => 'Degradar estado',
    ])->assertSessionHas('error');
    expect($solicitud->fresh()->Estado_Solicitud)->toBe('Aprobado');
});

test('citas validan horario laboral, traslapes, revisor valido, 1 cita global y cancelacion segura', function () {
    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_citas@test.gob');
    $otroCiudadano = crearUsuarioConRol('Ciudadano', 'otro_citas@test.gob');
    $revisor = crearUsuarioConRol('Revisor', 'rev_citas@test.gob');

    $tipo = TipoTramite::create(['Nombre' => 'Tramite Citas', 'Estado_Tipo_Tr' => 'Activo']);
    $version = VersionTramite::create(['ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite, 'No_Version' => 'v1', 'Estado_Ver_Tr' => 'Vigente']);
    $solicitud1 = Solicitud::create(['ID_Solicitante' => $ciudadano->ID_Usuarios, 'ID_Version_Tramite' => $version->ID_Version_Tramite, 'Estado_Solicitud' => 'Aprobado']);
    $solicitud2 = Solicitud::create(['ID_Solicitante' => $otroCiudadano->ID_Usuarios, 'ID_Version_Tramite' => $version->ID_Version_Tramite, 'Estado_Solicitud' => 'Aprobado']);

    $fecha1 = now()->addDays(2)->toDateString();
    $fecha2 = now()->addDays(4)->toDateString();

    // Fuera de horario laboral
    $this->actingAs($ciudadano)->post(route('citas.store'), [
        'id_solicitud' => $solicitud1->ID_Solicitud,
        'id_revisor' => $revisor->ID_Usuarios,
        'fecha' => $fecha1,
        'hora' => '22:00',
    ])->assertSessionHasErrors(['hora']);

    // Revisor inválido (ciudadano pasado como id_revisor)
    $this->actingAs($ciudadano)->post(route('citas.store'), [
        'id_solicitud' => $solicitud1->ID_Solicitud,
        'id_revisor' => $otroCiudadano->ID_Usuarios,
        'fecha' => $fecha1,
        'hora' => '09:00',
    ])->assertSessionHasErrors(['id_revisor']);

    // Agendamiento válido a las 09:00
    $this->actingAs($ciudadano)->post(route('citas.store'), [
        'id_solicitud' => $solicitud1->ID_Solicitud,
        'id_revisor' => $revisor->ID_Usuarios,
        'fecha' => $fecha1,
        'hora' => '09:00',
    ])->assertSessionHasNoErrors();

    // CitaService impide segunda cita activa al mismo ciudadano en fecha distinta
    expect(fn () => (new CitaService)->agendarCita($ciudadano, $solicitud1, $fecha2, '10:00', $revisor))
        ->toThrow(DomainException::class);

    // Otro ciudadano no puede agendar a las 09:30 (traslape dentro de 90 minutos)
    $this->actingAs($otroCiudadano)->post(route('citas.store'), [
        'id_solicitud' => $solicitud2->ID_Solicitud,
        'id_revisor' => $revisor->ID_Usuarios,
        'fecha' => $fecha1,
        'hora' => '09:30',
    ])->assertSessionHasErrors(['hora']);

    // Cita en curso (30 min después del inicio) NO se cancela por cancelarCitasVencidas
    Carbon::setTestNow(Carbon::parse(now()->addDays(1)->toDateString().' 10:30:00'));
    $citaEnCurso = Cita::create([
        'ID_Usuarios' => $otroCiudadano->ID_Usuarios,
        'ID_Revisor' => $revisor->ID_Usuarios,
        'Fecha' => today()->toDateString(),
        'Hora' => '10:00:00',
        'Estado_Citas' => 'Programada',
    ]);
    expect((new CitaService)->cancelarCitasVencidas())->toBe(0);
    expect($citaEnCurso->fresh()->Estado_Citas)->toBe('Programada');

    // Al pasar los 60 minutos sí se cancela
    Carbon::setTestNow(Carbon::parse(today()->toDateString().' 11:05:00'));
    expect((new CitaService)->cancelarCitasVencidas())->toBe(1);
    expect($citaEnCurso->fresh()->Estado_Citas)->toBe('Cancelada');
    Carbon::setTestNow();

    // Revisor marca cita como Atendida y luego no puede revertir a Programada ni ciudadano cancelar
    $citaActiva = Cita::where('ID_Usuarios', $ciudadano->ID_Usuarios)->firstOrFail();
    $this->actingAs($revisor)->patch(route('portal.citas.estado', $citaActiva->ID_Citas), [
        'estado_citas' => 'Atendida',
    ])->assertSessionHasNoErrors();
    expect($citaActiva->fresh()->Estado_Citas)->toBe('Atendida');

    $this->actingAs($revisor)->patch(route('portal.citas.estado', $citaActiva->ID_Citas), [
        'estado_citas' => 'Programada',
    ])->assertSessionHasErrors(['estado_citas']);

    $this->actingAs($ciudadano)->post(route('citas.cancelar', $citaActiva->ID_Citas))
        ->assertSessionHas('error');
    expect($citaActiva->fresh()->Estado_Citas)->toBe('Atendida');
});

test('versiones borrador/inactivas, resoluciones duplicadas, dictamen con doc rechazado, busqueda OR y chatbot', function () {
    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_neg@test.gob');
    $admin = crearUsuarioConRol('Administrador', 'admin_neg@test.gob');
    $supervisor = crearUsuarioConRol('Supervisor', 'sup_neg@test.gob');
    $revisor = crearUsuarioConRol('Revisor', 'rev_neg@test.gob');

    $tipoActivo = TipoTramite::create(['Nombre' => 'Licencia de Funcionamiento', 'Descripcion' => 'Comercio', 'Estado_Tipo_Tr' => 'Activo']);
    $tipoInactivo = TipoTramite::create(['Nombre' => 'Tramite Oculto', 'Descripcion' => 'Licencia especial secreta', 'Estado_Tipo_Tr' => 'Inactivo']);

    $verVigente = VersionTramite::create(['ID_Tipo_Tramite' => $tipoActivo->ID_Tipo_Tramite, 'No_Version' => 'v1', 'Estado_Ver_Tr' => 'Vigente']);
    $verBorrador = VersionTramite::create(['ID_Tipo_Tramite' => $tipoActivo->ID_Tipo_Tramite, 'No_Version' => 'v2', 'Estado_Ver_Tr' => 'Borrador']);
    $verInactivo = VersionTramite::create(['ID_Tipo_Tramite' => $tipoInactivo->ID_Tipo_Tramite, 'No_Version' => 'v1', 'Estado_Ver_Tr' => 'Vigente']);

    // Búsqueda pública no debe filtrar trámites inactivos por precedencia de OR
    $resCatalogo = $this->get(route('tramites.index', ['buscar' => 'Licencia']));
    $resCatalogo->assertOk();
    $resCatalogo->assertSee('Licencia de Funcionamiento');
    $resCatalogo->assertDontSee('Tramite Oculto');

    // SolicitudService rechaza Borrador e Inactivo
    expect(fn () => (new SolicitudService)->crearSolicitud($ciudadano, $verBorrador->ID_Version_Tramite))
        ->toThrow(DomainException::class);
    expect(fn () => (new SolicitudService)->crearSolicitud($ciudadano, $verInactivo->ID_Version_Tramite))
        ->toThrow(DomainException::class);

    $req = Requisito::create(['ID_Version_Tramite' => $verVigente->ID_Version_Tramite, 'Nombre' => 'Acta', 'Prioridad' => 'Obligatorio']);
    $solicitud = (new SolicitudService)->crearSolicitud($ciudadano, $verVigente->ID_Version_Tramite);

    // Admin no puede eliminar versión Vigente ni mutar requisitos de versión Vigente con solicitudes
    $this->actingAs($admin)->delete(route('portal.version-tramites.destroy', $verVigente->ID_Version_Tramite))->assertSessionHas('error');
    expect(VersionTramite::find($verVigente->ID_Version_Tramite))->not->toBeNull();

    $this->actingAs($admin)->post(route('portal.requisitos.store'), [
        'id_version_tramite' => $verVigente->ID_Version_Tramite,
        'nombre' => 'Nuevo Req',
        'prioridad' => 'Obligatorio',
        'formato' => 'PDF',
    ])->assertSessionHas('error');

    // Revisor no puede aprobar solicitud si tiene documento Rechazado
    $doc = $solicitud->documentos()->firstOrFail();
    $doc->update(['Estado_Doc' => 'Rechazado']);
    $asig = AsignacionRevisor::create([
        'ID_Solicitud' => $solicitud->ID_Solicitud,
        'ID_Revisor' => $revisor->ID_Usuarios,
        'ID_Asignador' => $supervisor->ID_Usuarios,
        'Estado_Asignacion' => 'Activo',
    ]);
    $this->actingAs($revisor)->post(route('portal.revisiones.store', $asig->ID_Asignacion), [
        'resultado' => 'Aprobado',
    ])->assertSessionHas('error');

    // ResolucionService mapea Concluida -> Concluido y bloquea duplicados
    $res1 = (new ResolucionService)->emitirResolucion($solicitud, $supervisor, 'Concluida');
    expect($solicitud->fresh()->Estado_Solicitud)->toBe('Concluido');
    expect(fn () => (new ResolucionService)->emitirResolucion($solicitud, $supervisor, 'Favorable'))
        ->toThrow(DomainException::class);

    // ChatbotService responde correctamente a "licencia de funcionamiento" sin corromper palabras
    $chat = (new ChatbotService)->responderConBaseConocimiento('requisitos de licencia de funcionamiento');
    expect($chat['respuesta'])->toContain('Licencia de Funcionamiento');
});

test('auth, desactivacion inmediata, cambio de email con password, bitacora y csv sanitization', function () {
    Mail::fake();

    $admin = crearUsuarioConRol('Administrador', 'admin_auth@test.gob', 'Admin Auth');
    $ciudadano = crearUsuarioConRol('Ciudadano', 'ciud_auth@test.gob', 'Ma. Elena O\'Connor');

    // Nombre con punto y apóstrofe debe considerarse válido
    $tipo = TipoTramite::create(['Nombre' => 'Tramite Auth', 'Estado_Tipo_Tr' => 'Activo']);
    $ver = VersionTramite::create(['ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite, 'No_Version' => 'v1', 'Estado_Ver_Tr' => 'Vigente']);
    $solicitud = (new SolicitudService)->crearSolicitud($ciudadano, $ver->ID_Version_Tramite);
    expect($solicitud->motivoRegistroIncorrecto())->toBeNull();

    // Admin no puede modificar su propio rol
    $rolRev = Rol::firstOrCreate(['Nombre' => 'Revisor']);
    $this->actingAs($admin)->put(route('portal.usuarios.roles', $admin->ID_Usuarios), ['id_rol' => $rolRev->ID_Rol])
        ->assertForbidden();

    // Cambio de email sin contraseña actual debe fallar
    $this->actingAs($ciudadano)->put(route('profile.update'), [
        'nombre' => 'Ma. Elena',
        'email' => 'nuevo_email@test.gob',
    ])->assertSessionHasErrors(['current_password']);
    expect($ciudadano->fresh()->Email)->toBe('ciud_auth@test.gob');

    // Usuario deshabilitado es desconectado en su siguiente petición y no recibe reset
    $ciudadano->update(['Activo' => false]);
    $this->actingAs($ciudadano)->get(route('expedientes.index'))->assertRedirect(route('login'));

    $this->post(route('password.email'), ['email' => 'ciud_auth@test.gob'])->assertSessionHas('status');
    Mail::assertNothingSent();

    // Token de recuperación nunca se guarda en texto plano
    $ciudadano->update(['Activo' => true]);
    $this->post(route('password.email'), ['email' => 'ciud_auth@test.gob'])->assertSessionHas('status');
    $rec = RecuperacionContrasena::where('ID_Usuarios', $ciudadano->ID_Usuarios)->firstOrFail();
    expect(strlen((string) $rec->Token))->toBe(64); // SHA-256 hex digest

    // RegistrarBitacora excluye current_password del payload
    $mw = new RegistrarBitacora;
    $req = Request::create('/profile', 'PUT', ['nombre' => 'Test', 'current_password' => 'SuperSecret123']);
    $req->setUserResolver(fn () => $ciudadano);
    $mw->handle($req, fn () => new Response('ok', 200));
    $ultimaBit = Bitacora::where('ID_Usuarios', $ciudadano->ID_Usuarios)->latest('ID_Bitacora')->firstOrFail();
    expect((string) $ultimaBit->Descripcion)->not->toContain('SuperSecret123');

    // CSV export sanitiza inyección de fórmulas
    $ciudadanoFormula = Usuario::create([
        'Nombre' => '=CMD|calc',
        'Email' => 'formula@test.gob',
        'Contrasena' => Hash::make('password123'),
        'Activo' => true,
    ]);
    Solicitud::create([
        'ID_Solicitante' => $ciudadanoFormula->ID_Usuarios,
        'ID_Version_Tramite' => $ver->ID_Version_Tramite,
        'Estado_Solicitud' => 'En_Revision',
    ]);

    $csvResponse = $this->actingAs($admin)->get(route('portal.auditoria', ['export' => 'csv']));
    $csvResponse->assertOk();
    $csvContent = $csvResponse->streamedContent();
    expect($csvContent)->toContain("'=CMD|calc");

    // Vistas de layout público, ayuda, auditoría y dashboards renderizan sin errores
    $this->actingAs($ciudadano)->get(route('home'))->assertOk();
    $this->get(route('ayuda.index'))->assertOk()->assertDontSee('x-collapse');
    $this->actingAs($admin)->get(route('portal.auditoria', ['estado' => 'En_Revision']))->assertOk();
});
