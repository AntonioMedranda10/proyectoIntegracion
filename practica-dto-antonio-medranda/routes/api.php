<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\MensajeController;
use App\Http\Controllers\Api\SolicitudController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\ReadyController;
use Illuminate\Support\Facades\Route;

/*
| Proceso: Registrar un pedido (e-commerce del proyecto de aula).
| Contrato: CONTRATO.md · Matriz de acceso: SEGURIDAD.md
*/

// Público: prueba de vida del proceso (Práctica 4.1, se consulta en cada contenedor).
Route::get('/health', HealthController::class);

// Público: prueba de disponibilidad; 503 si PostgreSQL no responde (Práctica 4.4).
Route::get('/ready', ReadyController::class);

// Público: obtener un token. Máximo 5 intentos por minuto (contra fuerza bruta).
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Protegido: sin un token válido responde 401 antes de llegar al controlador.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/pedidos', [PedidoController::class, 'index']);
    Route::post('/pedidos', [PedidoController::class, 'store']);
    Route::get('/pedidos/{pedido}', [PedidoController::class, 'show']);
    Route::delete('/pedidos/{pedido}', [PedidoController::class, 'destroy']);

    // Práctica 3.2: canal de eventos de pedido (validación → filtro → enrutador → colas).
    // Solo un administrador (o un servicio interno con su token) publica y consulta mensajes.
    Route::middleware('can:gestionar-mensajes')->group(function () {
        Route::post('/mensajes', [MensajeController::class, 'publicar']);
        Route::get('/mensajes/registro', [MensajeController::class, 'registro']);
    });

    // Práctica 3.4: al guardar una solicitud se emite el evento SolicitudCreada.
    Route::post('/solicitudes', [SolicitudController::class, 'store']);
    Route::get('/solicitudes/{solicitud}/eventos', [SolicitudController::class, 'eventos']);
});
