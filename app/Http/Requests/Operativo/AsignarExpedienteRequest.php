<?php

declare(strict_types=1);

namespace App\Http\Requests\Operativo;

use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AsignarExpedienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Usuario|null $user */
        $user = $this->user();

        return $user !== null && ($user->esSupervisor() || $user->esAdministrador());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'id_solicitud' => ['required', 'integer', 'exists:solicitudes,ID_Solicitud'],
            'id_revisor' => ['required', 'integer', 'exists:usuarios,ID_Usuarios'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $idSolicitud = (int) $this->input('id_solicitud');
                if ($idSolicitud > 0) {
                    $solicitud = Solicitud::with([
                        'solicitante',
                        'folio',
                        'versionTramite',
                        'resoluciones',
                    ])->find($idSolicitud);

                    if ($solicitud && ! $solicitud->esRegistroValidoParaAsignacion()) {
                        $validator->errors()->add(
                            'id_solicitud',
                            'No se puede asignar un revisor a este registro incorrecto: '.$solicitud->motivoRegistroIncorrecto()
                        );
                    }
                }

                $idRevisor = (int) $this->input('id_revisor');
                if ($idRevisor > 0) {
                    $revisor = Usuario::with('roles')->find($idRevisor);
                    if ($revisor && ! $revisor->Activo) {
                        $validator->errors()->add('id_revisor', 'El revisor seleccionado se encuentra inactivo.');
                    } elseif ($revisor && ! $revisor->esRevisor() && ! $revisor->esAdministrador()) {
                        $validator->errors()->add('id_revisor', 'El usuario seleccionado no tiene rol de Revisor Técnico.');
                    }
                }
            },
        ];
    }
}
