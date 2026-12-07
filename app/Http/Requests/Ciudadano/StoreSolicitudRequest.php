<?php

declare(strict_types=1);

namespace App\Http\Requests\Ciudadano;

use App\Models\VersionTramite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSolicitudRequest extends FormRequest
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
            'id_version_tramite' => ['required', 'integer', 'exists:version_tramite,ID_Version_Tramite'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'documentos' => ['nullable', 'array'],
            'documentos.*' => ['nullable', 'file', 'mimes:pdf', 'max:10240'], // Solo archivos PDF (máx 10MB)
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_version_tramite.required' => 'No se especificó la versión vigente del trámite.',
            'id_version_tramite.exists' => 'La versión del trámite seleccionada no es válida.',
            'documentos.*.file' => 'El archivo cargado para :attribute no es un documento válido.',
            'documentos.*.uploaded' => 'No se pudo cargar el archivo de :attribute. Verifica que no supere el tamaño permitido ni esté dañado.',
            'documentos.*.mimes' => 'El archivo de :attribute tiene un formato incorrecto. Solo se permiten documentos en formato PDF.',
            'documentos.*.max' => 'El archivo de :attribute supera el tamaño máximo permitido de 10 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'id_version_tramite' => 'versión del trámite',
            'descripcion' => 'descripción',
        ];

        $idVersion = (int) $this->input('id_version_tramite');
        if ($idVersion > 0) {
            $version = VersionTramite::with('requisitos')->find($idVersion);
            if ($version) {
                foreach ($version->requisitos as $req) {
                    $attributes["documentos.{$req->ID_Requisitos}"] = "«{$req->Nombre}»";
                }
            }
        }

        return $attributes;
    }

    /**
     * Valida que todos los requisitos marcados como 'Obligatorio' hayan sido subidos.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $idVersion = (int) $this->input('id_version_tramite');
                if (! $idVersion) {
                    return;
                }

                $version = VersionTramite::with(['tipoTramite', 'requisitos'])->find($idVersion);
                if (! $version) {
                    return;
                }

                if ($version->Estado_Ver_Tr !== 'Vigente') {
                    $validator->errors()->add('id_version_tramite', 'Solo se permiten solicitudes sobre una versión Vigente del trámite.');

                    return;
                }

                if ($version->tipoTramite?->Estado_Tipo_Tr !== 'Activo') {
                    $validator->errors()->add('id_version_tramite', 'El trámite seleccionado no se encuentra disponible.');

                    return;
                }

                $archivos = $this->file('documentos', []);

                foreach ($version->requisitos as $req) {
                    $campo = "documentos.{$req->ID_Requisitos}";
                    if ($req->Prioridad === 'Obligatorio' && ! $validator->errors()->has($campo)) {
                        if (! isset($archivos[$req->ID_Requisitos]) || ! $archivos[$req->ID_Requisitos]->isValid()) {
                            $validator->errors()->add(
                                $campo,
                                "El requisito obligatorio «{$req->Nombre}» debe ser adjuntado en formato PDF."
                            );
                        }
                    }
                }
            },
        ];
    }
}
