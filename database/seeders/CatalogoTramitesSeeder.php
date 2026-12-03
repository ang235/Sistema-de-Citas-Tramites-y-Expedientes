<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Requisito;
use App\Models\TipoTramite;
use App\Models\VersionTramite;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CatalogoTramitesSeeder extends Seeder
{
    /**
     * Vacía el catálogo de trámites actual (y sus expedientes asociados)
     * y crea nuevos trámites con 3 requisitos obligatorios en PDF cada uno.
     */
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach ([
            'resoluciones',
            'citas',
            'respuesta',
            'observaciones',
            'revisiones',
            'asignacion_revisor',
            'versiones_doc',
            'documento',
            'datos_solicitud',
            'folio',
            'solicitudes',
            'requisitos',
            'version_tramite',
            'tipo_tramite',
        ] as $tabla) {
            if (Schema::hasTable($tabla)) {
                DB::table($tabla)->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();

        $catalogo = [
            [
                'nombre' => 'Licencia de Funcionamiento Comercial',
                'descripcion' => 'Autorización municipal para el inicio de operaciones de establecimientos comerciales, de servicios o atención al público.',
                'requisitos' => [
                    'Identificación Oficial Vigente del Solicitante o Representante Legal',
                    'Comprobante de Domicilio del Establecimiento (máximo 3 meses de antigüedad)',
                    'Croquis de Ubicación y Distribución Interna del Local',
                ],
            ],
            [
                'nombre' => 'Inspección Técnica de Seguridad (ITSE)',
                'descripcion' => 'Evaluación técnica presencial y documental de condiciones de seguridad, evacuación y prevención de riesgos en inmuebles.',
                'requisitos' => [
                    'Solicitud Formal de Inspección Técnica ITSE',
                    'Plano de Señalización, Rutas de Evacuación y Extintores',
                    'Certificado Vigente de Instalación Eléctrica y Protección Civil',
                ],
            ],
            [
                'nombre' => 'Certificado de Zonificación y Uso de Suelo',
                'descripcion' => 'Constancia oficial sobre la compatibilidad urbanística del predio conforme al plan de desarrollo urbano vigente.',
                'requisitos' => [
                    'Identificación Oficial Vigente del Propietario o Poseedor',
                    'Acreditación de Propiedad o Posesión Legal del Inmueble',
                    'Croquis de Localización Catastral con Medidas y Colindancias',
                ],
            ],
            [
                'nombre' => 'Certificación Ambiental Municipal',
                'descripcion' => 'Dictamen de cumplimiento de normatividad ambiental para establecimientos, talleres y actividades con manejo de residuos o emisiones.',
                'requisitos' => [
                    'Identificación Oficial y Constancia de Situación Fiscal Vigente',
                    'Memoria Descriptiva de Procesos, Residuos y Medidas de Mitigación',
                    'Comprobante de Domicilio del Predio o Instalación',
                ],
            ],
            [
                'nombre' => 'Expedición de Copia Certificada de Documentos',
                'descripcion' => 'Emisión de copia certificada con validez oficial de resoluciones, actas o constancias que obran en el archivo institucional.',
                'requisitos' => [
                    'Identificación Oficial Vigente del Solicitante',
                    'Escrito de Solicitud Especificando Folio o Número de Expediente',
                    'Comprobante de Pago de Derechos Administrativos',
                ],
            ],
        ];

        $fechaVigencia = now()->toDateString();

        foreach ($catalogo as $item) {
            $tipo = TipoTramite::create([
                'Nombre' => $item['nombre'],
                'Descripcion' => $item['descripcion'],
                'Estado_Tipo_Tr' => 'Activo',
            ]);

            $version = VersionTramite::create([
                'ID_Tipo_Tramite' => $tipo->ID_Tipo_Tramite,
                'No_Version' => '1.0',
                'Estado_Ver_Tr' => 'Vigente',
                'Fecha_Inicio_Vig' => $fechaVigencia,
            ]);

            foreach ($item['requisitos'] as $nombreReq) {
                Requisito::create([
                    'ID_Version_Tramite' => $version->ID_Version_Tramite,
                    'Nombre' => $nombreReq,
                    'Prioridad' => 'Obligatorio',
                    'Formato' => 'PDF',
                ]);
            }
        }
    }
}
