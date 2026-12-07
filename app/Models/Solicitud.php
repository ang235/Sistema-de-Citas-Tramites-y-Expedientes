<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\DocumentoService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $ID_Solicitud
 * @property int $ID_Solicitante
 * @property int $ID_Version_Tramite
 * @property string $Estado_Solicitud
 * @property Carbon|null $Fecha_Creacion_Solicitud
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Usuario $solicitante
 * @property-read VersionTramite $versionTramite
 * @property-read Folio|null $folio
 * @property-read DatoSolicitud|null $datosSolicitud
 * @property-read Collection<int, Documento> $documentos
 * @property-read Collection<int, AsignacionRevisor> $asignaciones
 * @property-read Collection<int, Cita> $citas
 * @property-read Collection<int, Resolucion> $resoluciones
 */
#[Fillable(['ID_Solicitante', 'ID_Version_Tramite', 'Fecha_Creacion_Solicitud', 'Estado_Solicitud'])]
class Solicitud extends Model
{
    use HasFactory;

    public const MAX_SUBSANACIONES = 5;

    protected $table = 'solicitudes';

    protected $primaryKey = 'ID_Solicitud';

    public $incrementing = true;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return [
            'Fecha_Creacion_Solicitud' => 'datetime',
        ];
    }

    /**
     * Usuario ciudadano que inició el trámite.
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_Solicitante', 'ID_Usuarios');
    }

    /**
     * Versión normativa del trámite solicitado.
     */
    public function versionTramite(): BelongsTo
    {
        return $this->belongsTo(VersionTramite::class, 'ID_Version_Tramite', 'ID_Version_Tramite');
    }

    /**
     * Código de Folio único institucional emitido para el expediente.
     */
    public function folio(): HasOne
    {
        return $this->hasOne(Folio::class, 'ID_Solicitud', 'ID_Solicitud');
    }

    /**
     * Datos descriptivos adicionales adjuntos a la solicitud.
     */
    public function datosSolicitud(): HasOne
    {
        return $this->hasOne(DatoSolicitud::class, 'ID_Solicitud', 'ID_Solicitud');
    }

    /**
     * Documentos o expedientes cargados por el ciudadano para esta solicitud.
     */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'ID_Solicitud', 'ID_Solicitud');
    }

    /**
     * Asignaciones periciales o de revisión técnica para este expediente.
     */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionRevisor::class, 'ID_Solicitud', 'ID_Solicitud');
    }

    /**
     * Citas presenciales o virtuales vinculadas a este expediente.
     */
    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'ID_Solicitud', 'ID_Solicitud');
    }

    /**
     * Resoluciones formales o dictámenes finales emitidos.
     */
    public function resoluciones(): HasMany
    {
        return $this->hasMany(Resolucion::class, 'ID_Solicitud', 'ID_Solicitud');
    }

    /**
     * Determina si el expediente cuenta con aprobación documental por parte del revisor técnico.
     */
    public function tieneDocumentosAprobados(): bool
    {
        $docs = $this->relationLoaded('documentos') ? $this->documentos : $this->documentos()->get();

        $version = $this->relationLoaded('versionTramite') ? $this->versionTramite : $this->versionTramite()->with('requisitos')->first();
        if ($version !== null) {
            $requisitos = $version->relationLoaded('requisitos') ? $version->requisitos : $version->requisitos()->get();
            $obligatoriosIds = $requisitos
                ->filter(fn (Requisito $r): bool => strtolower((string) $r->Prioridad) === 'obligatorio')
                ->pluck('ID_Requisitos');

            if ($obligatoriosIds->isNotEmpty()) {
                $docsPorRequisito = $docs->keyBy('ID_Requisitos');
                foreach ($obligatoriosIds as $reqId) {
                    $docReq = $docsPorRequisito->get($reqId);
                    if ($docReq === null || $docReq->Estado_Doc !== 'Aprobado') {
                        return false;
                    }
                }

                return true;
            }
        }

        // 1. Si todos los documentos subidos están aprobados (al menos 1 documento registrado)
        if ($docs->isNotEmpty() && $docs->every(fn (Documento $d): bool => $d->Estado_Doc === 'Aprobado')) {
            return true;
        }

        // 2. Si cuenta con un dictamen de revisión técnica Aprobado o Favorable
        $asignaciones = $this->relationLoaded('asignaciones') ? $this->asignaciones : $this->asignaciones()->with('revisiones')->get();
        foreach ($asignaciones as $asig) {
            $revisiones = $asig->relationLoaded('revisiones') ? $asig->revisiones : $asig->revisiones()->get();
            foreach ($revisiones as $rev) {
                if (in_array($rev->Resultado, ['Aprobado', 'Favorable'], true)) {
                    return true;
                }
            }
        }

        // 3. Si la solicitud misma tiene estado resolutivo Aprobado
        return in_array($this->Estado_Solicitud, ['Aprobado', 'Concluido'], true);
    }

    /**
     * Obtiene la fecha en que se produjo la aprobación documental.
     */
    public function fechaAprobacionDocumentos(): ?Carbon
    {
        if (! $this->tieneDocumentosAprobados()) {
            return null;
        }

        // 1. Fecha del dictamen técnico favorable
        $asignaciones = $this->relationLoaded('asignaciones') ? $this->asignaciones : $this->asignaciones()->with('revisiones')->get();
        foreach ($asignaciones as $asig) {
            $revisiones = $asig->relationLoaded('revisiones') ? $asig->revisiones : $asig->revisiones()->get();
            foreach ($revisiones as $rev) {
                if (in_array($rev->Resultado, ['Aprobado', 'Favorable'], true) && $rev->Fecha_Revision) {
                    return Carbon::parse($rev->Fecha_Revision);
                }
            }
        }

        // 2. Fecha de última actualización de los documentos aprobados
        $docs = $this->relationLoaded('documentos') ? $this->documentos : $this->documentos()->get();
        $maxDocDate = $docs->max('updated_at');
        if ($maxDocDate) {
            return Carbon::parse($maxDocDate);
        }

        return $this->updated_at ? Carbon::parse($this->updated_at) : now();
    }

    /**
     * Revisor técnico que evaluó y aprobó los recaudos de este expediente.
     */
    public function revisorAprobador(): ?Usuario
    {
        $asignaciones = $this->relationLoaded('asignaciones')
            ? $this->asignaciones
            : $this->asignaciones()->with(['revisor.roles', 'revisiones'])->get();

        // 1. Buscar asignación con dictamen técnico favorable/aprobado
        foreach ($asignaciones as $asig) {
            $revisiones = $asig->relationLoaded('revisiones') ? $asig->revisiones : $asig->revisiones()->get();
            foreach ($revisiones as $rev) {
                if (in_array($rev->Resultado, ['Aprobado', 'Favorable'], true)) {
                    return $asig->relationLoaded('revisor') ? $asig->revisor : $asig->revisor()->with('roles')->first();
                }
            }
        }

        // 2. Buscar asignación activa más reciente
        $activa = $asignaciones->whereIn('Estado_Asignacion', ['Activo', null])->last();
        if ($activa) {
            $revisor = $activa->relationLoaded('revisor') ? $activa->revisor : $activa->revisor()->with('roles')->first();
            if ($revisor) {
                return $revisor;
            }
        }

        // 3. Cualquier asignación asociada
        $primera = $asignaciones->first();

        return $primera
            ? ($primera->relationLoaded('revisor') ? $primera->revisor : $primera->revisor()->with('roles')->first())
            : null;
    }

    /**
     * Indica si el expediente es un registro válido y elegible para asignar a un revisor técnico.
     */
    public function esRegistroValidoParaAsignacion(): bool
    {
        return $this->motivoRegistroIncorrecto() === null;
    }

    /**
     * Devuelve el motivo por el cual el registro es incorrecto para asignación, o null si es válido.
     */
    public function motivoRegistroIncorrecto(): ?string
    {
        $solicitante = $this->relationLoaded('solicitante') ? $this->solicitante : $this->solicitante()->first();
        if (! $solicitante) {
            return 'El expediente no tiene un solicitante válido asociado.';
        }

        if (! $solicitante->Activo) {
            return 'La cuenta del solicitante se encuentra inactiva o suspendida.';
        }

        $nombreSolicitante = trim((string) $solicitante->Nombre);
        if ($nombreSolicitante === '' || ! preg_match('/^[\p{L}\s.\'-]+$/u', $nombreSolicitante)) {
            return 'El nombre del solicitante registrado contiene números, símbolos o formato inválido.';
        }

        $folio = $this->relationLoaded('folio') ? $this->folio : $this->folio()->first();
        if (! $folio) {
            return 'El expediente no cuenta con un folio emitido.';
        }

        $version = $this->relationLoaded('versionTramite') ? $this->versionTramite : $this->versionTramite()->first();
        if (! $version) {
            return 'El expediente no está vinculado a una versión de trámite válida.';
        }

        if (in_array($this->Estado_Solicitud, ['Aprobado', 'Rechazado', 'Concluido'], true)) {
            return 'El expediente se encuentra en un estado cerrado o dictaminado.';
        }

        $tieneResolucion = $this->relationLoaded('resoluciones')
            ? $this->resoluciones->isNotEmpty()
            : $this->resoluciones()->exists();
        if ($tieneResolucion) {
            return 'El expediente ya cuenta con una resolución emitida.';
        }

        if (! (new DocumentoService)->validarRequisitosCompletos($this)) {
            return 'El expediente no tiene cargados todos los requisitos obligatorios.';
        }

        return null;
    }

    /**
     * Número total de observaciones emitidas en las revisiones de este expediente.
     */
    public function conteoObservacionesEmitidas(): int
    {
        return Observacion::whereHas('revision.asignacion', function ($q): void {
            $q->where('ID_Solicitud', $this->ID_Solicitud);
        })->count();
    }

    /**
     * Número de subsanaciones ya respondidas por el ciudadano en este expediente.
     */
    public function conteoSubsanacionesRealizadas(): int
    {
        return Observacion::whereHas('revision.asignacion', function ($q): void {
            $q->where('ID_Solicitud', $this->ID_Solicitud);
        })->where('Estado_Obs', 'Subsanada')->count();
    }

    /**
     * Indica si el expediente ya alcanzó el límite máximo de 5 subsanaciones realizadas.
     */
    public function haAlcanzadoLimiteSubsanaciones(): bool
    {
        return $this->conteoSubsanacionesRealizadas() >= self::MAX_SUBSANACIONES;
    }
}
