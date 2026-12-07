<?php

declare(strict_types=1);

namespace App\Http\Requests\Ciudadano;

use Illuminate\Foundation\Http\FormRequest;

class SolventarObservacionRequest extends FormRequest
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
            'mensaje_respuesta' => ['required', 'string', 'max:2000'],
            'archivo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'id_documento' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mensaje_respuesta.required' => 'Debes ingresar una respuesta o aclaración para enviar la subsanación.',
            'mensaje_respuesta.max' => 'La respuesta no puede superar los 2000 caracteres.',
            'archivo.file' => 'El archivo adjunto no es un documento válido.',
            'archivo.uploaded' => 'No se pudo cargar el archivo adjunto. Verifica que no supere el tamaño permitido ni esté dañado.',
            'archivo.mimes' => 'El archivo adjunto tiene un formato incorrecto. Solo se permiten archivos PDF, JPG, JPEG o PNG.',
            'archivo.max' => 'El archivo adjunto supera el tamaño máximo permitido de 10 MB.',
        ];
    }
}
