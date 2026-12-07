<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bitacora', function (Blueprint $table) {
            $table->index('ID_Solicitud', 'bitacora_id_solicitud_idx');
            $table->foreign('ID_Solicitud', 'bitacora_id_solicitud_fk')
                ->references('ID_Solicitud')
                ->on('solicitudes')
                ->nullOnDelete();
        });

        Schema::table('folio', function (Blueprint $table) {
            $table->unique('ID_Solicitud', 'folio_id_solicitud_unique');
        });

        Schema::table('datos_solicitud', function (Blueprint $table) {
            $table->unique('ID_Solicitud', 'datos_solicitud_id_solicitud_unique');
        });

        Schema::table('usuarios_roles', function (Blueprint $table) {
            $table->unique(['ID_Usuarios', 'ID_Rol'], 'usuarios_roles_usuario_rol_unique');
        });

        Schema::table('documento', function (Blueprint $table) {
            $table->unique(['ID_Solicitud', 'ID_Requisitos'], 'documento_solicitud_requisito_unique');
        });

        Schema::table('citas', function (Blueprint $table) {
            $table->index(['Fecha', 'Hora'], 'citas_fecha_hora_idx');
            $table->index(['ID_Revisor', 'Fecha'], 'citas_revisor_fecha_idx');
            $table->index(['ID_Usuarios', 'Fecha'], 'citas_usuario_fecha_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            $table->dropIndex('citas_fecha_hora_idx');
            $table->dropIndex('citas_revisor_fecha_idx');
            $table->dropIndex('citas_usuario_fecha_idx');
        });

        Schema::table('documento', function (Blueprint $table) {
            $table->dropUnique('documento_solicitud_requisito_unique');
        });

        Schema::table('usuarios_roles', function (Blueprint $table) {
            $table->dropUnique('usuarios_roles_usuario_rol_unique');
        });

        Schema::table('datos_solicitud', function (Blueprint $table) {
            $table->dropUnique('datos_solicitud_id_solicitud_unique');
        });

        Schema::table('folio', function (Blueprint $table) {
            $table->dropUnique('folio_id_solicitud_unique');
        });

        Schema::table('bitacora', function (Blueprint $table) {
            $table->dropForeign('bitacora_id_solicitud_fk');
            $table->dropIndex('bitacora_id_solicitud_idx');
        });
    }
};
