<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Bitacora;
use App\Models\Cita;
use App\Models\Solicitud;
use App\Models\Usuario;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CitaService
{
    /**
     * Duración en minutos de atención por cita.
     */
    public const DURACION_MINUTOS = 60;

    /**
     * Separación mínima requerida entre citas consecutivas (media hora).
     */
    public const MARGEN_MINUTOS = 30;

    /**
     * Horario laboral de ventanilla.
     */
    public const HORA_INICIO = '08:30';

    public const HORA_FIN = '16:30';

    /**
     * Agenda una nueva cita validando estrictamente las reglas de tiempo,
     * límite de una cita activa por ciudadano y prevención de traslapes concurrentes.
     *
     * @throws DomainException|\Throwable
     */
    public function agendarCita(
        Usuario $usuario,
        ?Solicitud $solicitud,
        Carbon|string $fecha,
        string $hora,
        ?Usuario $revisor = null
    ): Cita {
        $fechaObj = $fecha instanceof Carbon ? $fecha->copy() : Carbon::parse($fecha);
        $fechaString = $fechaObj->toDateString();
        $horaInicioCandidata = Carbon::parse($fechaString.' '.$hora);
        $horaHm = $horaInicioCandidata->format('H:i');

        // Regla: Horario laboral de ventanilla
        if ($horaHm < self::HORA_INICIO || $horaHm > self::HORA_FIN) {
            throw new DomainException(sprintf(
                'El horario seleccionado (%s hrs) está fuera del horario laboral de atención (%s a %s hrs).',
                $horaHm,
                self::HORA_INICIO,
                self::HORA_FIN
            ));
        }

        // Regla: No permitir agendar citas en fechas u horas pasadas
        if ($horaInicioCandidata->isPast()) {
            throw new DomainException('No se pueden agendar citas en fechas u horas pasadas.');
        }

        // Regla: Exigir al menos 1 día de anticipación (no permitir el mismo día)
        if ($fechaObj->copy()->startOfDay()->isSameDay(today())) {
            throw new DomainException('Las citas deben agendarse con al menos un día de anticipación (a partir de mañana).');
        }

        $callback = function () use ($usuario, $solicitud, $fechaString, $horaInicioCandidata, $revisor): Cita {
            // Bloquear fila del ciudadano para serializar solicitudes concurrentes incluso sin citas previas
            /** @var Usuario $usuarioBloqueado */
            $usuarioBloqueado = Usuario::where('ID_Usuarios', $usuario->ID_Usuarios)
                ->lockForUpdate()
                ->firstOrFail();

            // Regla: Aislamiento del solicitante en caso de vincularse a un expediente
            if ($solicitud !== null && (int) $solicitud->ID_Solicitante !== (int) $usuarioBloqueado->ID_Usuarios) {
                if (! $usuarioBloqueado->relationLoaded('roles')) {
                    $usuarioBloqueado->load('roles');
                }
                if (! $usuarioBloqueado->esAdministrador() && ! $usuarioBloqueado->esSupervisor()) {
                    throw new DomainException('No puede agendar citas para un expediente que no le pertenece.');
                }
            }

            // Regla: Asignar automáticamente el revisor que evaluó y aprobó los documentos del expediente
            if ($revisor === null && $solicitud !== null) {
                $revisor = $solicitud->revisorAprobador();
            }

            if ($revisor !== null) {
                $revisor = Usuario::where('ID_Usuarios', $revisor->ID_Usuarios)
                    ->lockForUpdate()
                    ->first();

                if ($revisor === null || ! $revisor->Activo) {
                    throw new DomainException('El especialista técnico seleccionado no se encuentra activo.');
                }
            }

            // Regla: Solo una cita activa a la vez por ciudadano (en cualquier fecha futura o vigente)
            $limiteVigencia = now()->subMinutes(self::DURACION_MINUTOS);
            $citaActiva = Cita::query()
                ->where('ID_Usuarios', $usuarioBloqueado->ID_Usuarios)
                ->whereIn('Estado_Citas', ['Programada', 'Confirmada'])
                ->where(function ($q) use ($limiteVigencia): void {
                    $q->whereDate('Fecha', '>', $limiteVigencia->toDateString())
                        ->orWhere(function ($sub) use ($limiteVigencia): void {
                            $sub->whereDate('Fecha', '=', $limiteVigencia->toDateString())
                                ->where('Hora', '>=', $limiteVigencia->format('H:i:s'));
                        });
                })
                ->lockForUpdate()
                ->first();

            if ($citaActiva !== null) {
                $fechaCita = Carbon::parse($citaActiva->Fecha)->translatedFormat('l, d \d\e F \d\e Y');
                throw new DomainException(sprintf(
                    'Actualmente ya cuentas con una cita activa programada para el %s a las %s hrs. Solo se permite tener una cita activa a la vez.',
                    $fechaCita,
                    substr((string) $citaActiva->Hora, 0, 5)
                ));
            }

            // Ventana total por cita = 60 min de atención + 30 min de margen = 90 minutos
            $ventanaTotalMinutos = self::DURACION_MINUTOS + self::MARGEN_MINUTOS;

            // Validar que el revisor asignado (o la ventanilla general) no tenga traslape
            if ($revisor !== null) {
                $citasRevisor = Cita::query()
                    ->where('ID_Revisor', $revisor->ID_Usuarios)
                    ->whereDate('Fecha', $fechaString)
                    ->where('Estado_Citas', '!=', 'Cancelada')
                    ->lockForUpdate()
                    ->get();

                foreach ($citasRevisor as $existente) {
                    $horaInicioExistente = Carbon::parse($fechaString.' '.$existente->Hora);
                    $diferenciaMinutos = abs($horaInicioCandidata->diffInMinutes($horaInicioExistente, false));

                    if ($diferenciaMinutos < $ventanaTotalMinutos) {
                        throw new DomainException(sprintf(
                            'El especialista técnico %s ya cuenta con una cita asignada a las %s. Cada cita dura %d hora y requiere %d minutos de separación.',
                            $revisor->Nombre,
                            substr((string) $existente->Hora, 0, 5),
                            self::DURACION_MINUTOS / 60,
                            self::MARGEN_MINUTOS
                        ));
                    }
                }
            } else {
                $citasGenerales = Cita::query()
                    ->whereNull('ID_Revisor')
                    ->whereDate('Fecha', $fechaString)
                    ->where('Estado_Citas', '!=', 'Cancelada')
                    ->lockForUpdate()
                    ->get();

                foreach ($citasGenerales as $existente) {
                    $horaInicioExistente = Carbon::parse($fechaString.' '.$existente->Hora);
                    $diferenciaMinutos = abs($horaInicioCandidata->diffInMinutes($horaInicioExistente, false));

                    if ($diferenciaMinutos < $ventanaTotalMinutos) {
                        throw new DomainException(sprintf(
                            'Horario no disponible: ya existe una cita general programada a las %s.',
                            substr((string) $existente->Hora, 0, 5)
                        ));
                    }
                }
            }

            $cita = Cita::create([
                'ID_Usuarios' => $usuarioBloqueado->ID_Usuarios,
                'ID_Solicitud' => $solicitud?->ID_Solicitud,
                'ID_Revisor' => $revisor?->ID_Usuarios,
                'Fecha' => $fechaString,
                'Hora' => $horaInicioCandidata->format('H:i:s'),
                'Estado_Citas' => 'Programada',
            ]);

            Bitacora::create([
                'ID_Usuarios' => $usuarioBloqueado->ID_Usuarios,
                'ID_Solicitud' => $solicitud?->ID_Solicitud,
                'Accion' => 'Agendamiento de Cita',
                'Descripcion' => sprintf(
                    'Cita #%d agendada para el %s a las %s con el revisor: %s.',
                    $cita->ID_Citas,
                    $fechaString,
                    $cita->Hora,
                    $revisor?->Nombre ?? 'Asignación automática'
                ),
                'Fecha_Creacion' => now(),
            ]);

            return $cita;
        };

        $lockKey = $revisor !== null
            ? sprintf('cita_revisor_%d_%s', $revisor->ID_Usuarios, $fechaString)
            : sprintf('cita_general_%s', $fechaString);

        return Cache::lock($lockKey, 10)->block(5, fn () => DB::transaction($callback));
    }

    /**
     * Cancela automáticamente las citas cuya duración de atención ya concluyó y sigan en estado 'Programada'.
     */
    public function cancelarCitasVencidas(): int
    {
        return DB::transaction(function (): int {
            $limite = now()->subMinutes(self::DURACION_MINUTOS);
            $fechaLimite = $limite->toDateString();
            $horaLimite = $limite->format('H:i:s');

            $citasVencidas = Cita::where('Estado_Citas', 'Programada')
                ->where(function ($query) use ($fechaLimite, $horaLimite): void {
                    $query->whereDate('Fecha', '<', $fechaLimite)
                        ->orWhere(function ($q) use ($fechaLimite, $horaLimite): void {
                            $q->whereDate('Fecha', '=', $fechaLimite)
                                ->where('Hora', '<', $horaLimite);
                        });
                })
                ->lockForUpdate()
                ->get();

            if ($citasVencidas->isEmpty()) {
                return 0;
            }

            $ids = $citasVencidas->pluck('ID_Citas')->all();

            $afectadas = Cita::whereIn('ID_Citas', $ids)
                ->update([
                    'Estado_Citas' => 'Cancelada',
                    'updated_at' => now(),
                ]);

            foreach ($citasVencidas as $cita) {
                Bitacora::create([
                    'ID_Usuarios' => $cita->ID_Usuarios,
                    'ID_Solicitud' => $cita->ID_Solicitud,
                    'Accion' => 'Cancelación automática por vencimiento',
                    'Descripcion' => sprintf(
                        'La cita #%d programada para el %s a las %s fue cancelada automáticamente por superar la fecha/hora de atención.',
                        $cita->ID_Citas,
                        (string) $cita->Fecha,
                        substr((string) $cita->Hora, 0, 5)
                    ),
                    'Fecha_Creacion' => now(),
                ]);
            }

            return $afectadas;
        });
    }

    /**
     * Cancela una cita y registra la justificación en bitácora.
     */
    public function cancelarCita(Cita $cita, Usuario $usuario, string $motivo): Cita
    {
        return DB::transaction(function () use ($cita, $usuario, $motivo): Cita {
            /** @var Cita $citaBloqueada */
            $citaBloqueada = Cita::lockForUpdate()->findOrFail($cita->ID_Citas);

            $citaBloqueada->update([
                'Estado_Citas' => 'Cancelada',
            ]);

            Bitacora::create([
                'ID_Usuarios' => $usuario->ID_Usuarios,
                'ID_Solicitud' => $citaBloqueada->ID_Solicitud,
                'Accion' => 'Cancelación de Cita',
                'Descripcion' => sprintf(
                    'Cita #%d cancelada por el usuario #%d. Motivo: %s',
                    $citaBloqueada->ID_Citas,
                    $usuario->ID_Usuarios,
                    $motivo
                ),
                'Fecha_Creacion' => now(),
            ]);

            return $citaBloqueada;
        });
    }
}
