<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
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
        $soloLetras = 'regex:/^[\p{L}\s.\'-]+$/u';

        return [
            'nombres' => ['required', 'string', 'max:60', $soloLetras],
            'apellido_paterno' => ['required', 'string', 'max:45', $soloLetras],
            'apellido_materno' => ['required', 'string', 'max:45', $soloLetras],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:usuarios,Email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombres.regex' => 'El campo Nombre(s) solo puede contener letras y espacios (sin números ni símbolos).',
            'apellido_paterno.regex' => 'El Apellido Paterno solo puede contener letras y espacios (sin números ni símbolos).',
            'apellido_materno.regex' => 'El Apellido Materno solo puede contener letras y espacios (sin números ni símbolos).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombres' => 'Nombre(s)',
            'apellido_paterno' => 'Apellido Paterno',
            'apellido_materno' => 'Apellido Materno',
        ];
    }
}
