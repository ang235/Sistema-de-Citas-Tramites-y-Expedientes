<?php

declare(strict_types=1);

namespace App\Http\Requests\Ciudadano;

use App\Services\CitaService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCitaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'id_solicitud' => ['required', 'integer', 'exists:solicitudes,ID_Solicitud'],
            'id_revisor' => ['nullable', 'integer', 'exists:usuarios,ID_Usuarios'],
            'fecha' => ['required', 'date', 'after:today'],
            'hora' => ['required', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('fecha') || $validator->errors()->has('hora')) {
                    return;
                }

                $fecha = (string) $this->input('fecha');
                $hora = (string) $this->input('hora');

                if ($hora < CitaService::HORA_INICIO || $hora > CitaService::HORA_FIN) {
                    $validator->errors()->add(
                        'hora',
                        sprintf('El horario debe estar dentro del horario laboral de ventanilla (%s a %s hrs).', CitaService::HORA_INICIO, CitaService::HORA_FIN)
                    );

                    return;
                }

                $fechaHora = Carbon::parse($fecha.' '.$hora);
                if ($fechaHora->isPast()) {
                    $validator->errors()->add('hora', 'No es posible agendar una cita en un horario que ya ha transcurrido.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_solicitud.required' => 'Debe seleccionar un expediente con recaudos aprobados por el revisor técnico para agendar la cita.',
            'id_solicitud.exists' => 'El expediente seleccionado no es válido.',
            'fecha.required' => 'La fecha de la cita es obligatoria.',
            'fecha.after' => 'Las citas deben agendarse con al menos un día de anticipación (a partir de mañana).',
            'hora.required' => 'Debe seleccionar un horario disponible para su cita.',
            'hora.date_format' => 'El formato del horario no es válido.',
        ];
    }
}
