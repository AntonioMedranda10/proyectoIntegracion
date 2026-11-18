<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PedidoController;
use Illuminate\Support\Facades\Route;

/*
| Proceso: Registrar un pedido (e-commerce del proyecto de aula).
| Contrato: CONTRATO.md · Matriz de acceso: SEGURIDAD.md
*/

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
});
