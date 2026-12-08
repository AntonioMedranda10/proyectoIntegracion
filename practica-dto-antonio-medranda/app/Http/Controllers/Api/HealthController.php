<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Prueba de vida (liveness) de la API.
 *
 * Práctica 4.1: indica que el proceso está vivo y QUIÉN respondió, para distinguir
 * contenedores creados con la misma imagen.
 * Práctica 4.4: NO consulta la base de datos (en la 4.3 sí lo hacía). Esa comprobación
 * pasó a /api/ready. Si la base cae, el proceso sigue vivo: reiniciarlo no arreglaría
 * nada, así que health sigue en 200 y es ready el que pasa a 503.
 */
class HealthController extends Controller
{
    /** GET /api/health -> 200 mientras el proceso responda */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'servicio' => 'API de pedidos IS-803',
            'instancia' => config('app.instancia'), // variable de entorno INSTANCIA
            'host' => gethostname(),                // en Docker es el id corto del contenedor
            'entorno' => app()->environment(),
            'hora' => now()->toIso8601String(),
        ]);
    }
}
