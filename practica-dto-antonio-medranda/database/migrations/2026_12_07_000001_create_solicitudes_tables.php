<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Práctica 3.4: solicitudes de soporte y las tablas donde reacciona cada consumidor
 * del evento SolicitudCreada.
 *
 * - solicitudes: lo que guarda el productor (POST /api/solicitudes).
 * - auditoria_eventos: lo que escribe el consumidor RegistrarAuditoria.
 * - notificaciones_simuladas: lo que escribe el consumidor NotificarResponsable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users');
            $table->string('asunto', 120);
            $table->string('descripcion', 500)->nullable();
            $table->string('estado', 20)->default('registrada');
            $table->string('correlation_id', 100);
            $table->timestamps();
        });

        Schema::create('auditoria_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('evento', 60);
            $table->unsignedBigInteger('solicitud_id');
            $table->string('correlation_id', 100);
            $table->string('detalle', 255);
            $table->timestamps();
        });

        Schema::create('notificaciones_simuladas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('solicitud_id');
            $table->string('destinatario', 120);
            $table->string('canal', 30);
            $table->string('mensaje', 255);
            $table->string('correlation_id', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones_simuladas');
        Schema::dropIfExists('auditoria_eventos');
        Schema::dropIfExists('solicitudes');
    }
};
