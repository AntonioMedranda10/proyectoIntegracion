<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Práctica 4.1: estado de la API para comprobar que el proceso responde.
 *
 * Es pública y no toca la base de datos: solo indica que este proceso está vivo
 * y QUIÉN respondió, para distinguir dos contenedores creados con la misma imagen.
 */
class HealthController extends Controller
{
    /** GET /api/health -> 200 */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'up',
            'servicio' => 'API de pedidos IS-803',
            'instancia' => config('app.instancia'), // variable de entorno INSTANCIA
            'host' => gethostname(),                // en Docker es el id corto del contenedor
            'entorno' => app()->environment(),
            'hora' => now()->toIso8601String(),
        ]);
    }
}
