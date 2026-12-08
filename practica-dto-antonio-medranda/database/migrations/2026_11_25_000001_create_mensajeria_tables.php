<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Práctica 3.2: tablas de evidencia del enrutamiento de mensajes.
 *
 * - bitacora_mensajes: cada decisión del canal (enrutado, filtrado, no_enrutable, fallo_transporte).
 * - mensajes_consumidos: lo que cada consumidor procesó realmente desde su cola.
 * - mensajes_no_enrutables: destino de revisión para tipos que ninguna regla reconoce.
 *
 * Las colas en sí usan la tabla "jobs" que Laravel ya trae (QUEUE_CONNECTION=database).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bitacora_mensajes', function (Blueprint $table) {
            $table->id();
            $table->string('mensaje_id', 50);
            $table->string('tipo', 60);
            $table->string('prioridad', 10);
            $table->string('correlation_id', 100);
            $table->string('decision', 20);
            $table->string('destino', 30)->nullable();
            $table->string('motivo', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('mensajes_consumidos', function (Blueprint $table) {
            $table->id();
            $table->string('consumidor', 30);
            $table->string('mensaje_id', 50);
            $table->string('tipo', 60);
            $table->unsignedBigInteger('pedido_id');
            $table->string('correlation_id', 100);
            $table->string('detalle', 255);
            $table->timestamps();
        });

        Schema::create('mensajes_no_enrutables', function (Blueprint $table) {
            $table->id();
            $table->string('mensaje_id', 50);
            $table->string('tipo', 60);
            $table->string('correlation_id', 100);
            $table->json('contenido');
            $table->string('estado_revision', 20)->default('pendiente');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes_no_enrutables');
        Schema::dropIfExists('mensajes_consumidos');
        Schema::dropIfExists('bitacora_mensajes');
    }
};
