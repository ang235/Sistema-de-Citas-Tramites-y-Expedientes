<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection as SupportCollection;

/**
 * @property int $ID_Usuarios
 * @property string $Nombre
 * @property string $Email
 * @property string $Contrasena
 * @property Carbon|null $Fecha_Creacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Rol> $roles
 * @property-read Collection<int, Solicitud> $solicitudes
 * @property-read Collection<int, Cita> $citas
 * @property-read Collection<int, Bitacora> $bitacoras
 * @property-read Collection<int, AsignacionRevisor> $asignacionesComoRevisor
 * @property-read Collection<int, AsignacionRevisor> $asignacionesComoAsignador
 * @property-read Collection<int, Resolucion> $resolucionesSupervisadas
 */
#[Fillable(['Nombre', 'Email', 'Contrasena', 'Fecha_Creacion', 'Activo'])]
#[Hidden(['Contrasena'])]
class Usuario extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'usuarios';

    protected $primaryKey = 'ID_Usuarios';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'Activo' => true,
    ];

    public function getAuthPasswordName(): string
    {
        return 'Contrasena';
    }

    public function getNameAttribute(): string
    {
        return (string) ($this->attributes['Nombre'] ?? '');
    }

    public function getEmailAttribute(): string
    {
        return (string) ($this->attributes['Email'] ?? '');
    }

    public function getRoleLabelAttribute(): string
    {
        return $this->rolesCargados()->first()?->Nombre ?? 'Sin rol asignado';
    }

    protected function casts(): array
    {
        return [
            'Fecha_Creacion' => 'datetime',
            'Contrasena' => 'hashed',
            'Activo' => 'boolean',
        ];
    }

    /**
     * Roles asignados al usuario.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Rol::class,
            'usuarios_roles',
            'ID_Usuarios',
            'ID_Rol'
        )->withTimestamps();
    }

    /**
     * Solicitudes iniciadas por el usuario como solicitante.
     */
    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'ID_Solicitante', 'ID_Usuarios');
    }

    /**
     * Citas programadas por o para el usuario.
     */
    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'ID_Usuarios', 'ID_Usuarios');
    }

    /**
     * Citas técnicas asignadas a este usuario para su atención presencial o virtual.
     */
    public function citasComoRevisor(): HasMany
    {
        return $this->hasMany(Cita::class, 'ID_Revisor', 'ID_Usuarios');
    }

    /**
     * Registros de bitácora generados por las acciones del usuario.
     */
    public function bitacoras(): HasMany
    {
        return $this->hasMany(Bitacora::class, 'ID_Usuarios', 'ID_Usuarios');
    }

    /**
     * Expedientes/solicitudes asignadas a este usuario para su revisión técnica.
     */
    public function asignacionesComoRevisor(): HasMany
    {
        return $this->hasMany(AsignacionRevisor::class, 'ID_Revisor', 'ID_Usuarios');
    }

    /**
     * Asignaciones emitidas por este usuario (supervisor/asignador).
     */
    public function asignacionesComoAsignador(): HasMany
    {
        return $this->hasMany(AsignacionRevisor::class, 'ID_Asignador', 'ID_Usuarios');
    }

    /**
     * Resoluciones emitidas por este usuario como supervisor.
     */
    public function resolucionesSupervisadas(): HasMany
    {
        return $this->hasMany(Resolucion::class, 'ID_Supervisor', 'ID_Usuarios');
    }

    /**
     * Solicitudes de recuperación de contraseña del usuario.
     */
    public function recuperacionesContrasena(): HasMany
    {
        return $this->hasMany(RecuperacionContrasena::class, 'ID_Usuarios', 'ID_Usuarios');
    }

    /**
     * Obtiene la colección de roles cargada sin duplicar consultas.
     *
     * @return SupportCollection<int, Rol>
     */
    protected function rolesCargados(): SupportCollection
    {
        if (! $this->relationLoaded('roles')) {
            $this->load('roles');
        }

        return $this->getRelation('roles');
    }

    /**
     * Comprueba si el usuario tiene un rol determinado.
     */
    public function tieneRol(string $nombreRol): bool
    {
        return $this->rolesCargados()->contains(fn ($r) => strcasecmp((string) $r->Nombre, $nombreRol) === 0);
    }

    /**
     * Comprueba si el usuario tiene rol de Administrador.
     */
    public function esAdministrador(): bool
    {
        return $this->rolesCargados()->contains(fn ($r) => str_contains(strtolower((string) $r->Nombre), 'admin'));
    }

    /**
     * Comprueba si el usuario tiene rol de Revisor.
     */
    public function esRevisor(): bool
    {
        return $this->rolesCargados()->contains(fn ($r) => str_contains(strtolower((string) $r->Nombre), 'revisor'));
    }

    /**
     * Comprueba si el usuario tiene rol de Supervisor.
     */
    public function esSupervisor(): bool
    {
        return $this->rolesCargados()->contains(fn ($r) => str_contains(strtolower((string) $r->Nombre), 'supervisor'));
    }

    /**
     * Comprueba si el usuario es ciudadano/solicitante con rol explícito.
     */
    public function esCiudadano(): bool
    {
        if ($this->esAdministrador() || $this->esRevisor() || $this->esSupervisor()) {
            return false;
        }

        return $this->rolesCargados()->contains(
            fn ($r): bool => str_contains(strtolower((string) $r->Nombre), 'ciudadano')
                || str_contains(strtolower((string) $r->Nombre), 'solicitante')
        );
    }

    /**
     * Indica si corresponde a la cuenta del Administrador Principal protegida.
     */
    public function esAdminPrincipal(): bool
    {
        return strcasecmp((string) $this->Email, 'admin@tramites.gob.mx') === 0;
    }
}
