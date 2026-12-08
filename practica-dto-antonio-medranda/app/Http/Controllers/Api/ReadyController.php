<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Práctica 4.4: prueba de disponibilidad (readiness).
 *
 * /api/health dice si el PROCESO está vivo; /api/ready dice si la instancia puede
 * ATENDER solicitudes, porque su dependencia crítica (PostgreSQL) responde.
 * Si la base no responde devuelve 503, sin el mensaje de error ni datos de conexión.
 */
class ReadyController extends Controller
{
    /** GET /api/ready -> 200 (lista) | 503 (la base de datos no responde) */
    public function __invoke(): JsonResponse
    {
        $baseDatos = 'ok';

        try {
            DB::connection()->select('select 1');
        } catch (Throwable $e) {
            $baseDatos = 'sin conexión';
            // El detalle queda en el log del servidor, no en la respuesta.
            Log::warning('ready: la base de datos no responde', [
                'correlation_id' => request()->header('X-Correlation-ID'),
                'instancia' => config('app.instancia'),
                'error' => class_basename($e),
            ]);
        }

        $lista = $baseDatos === 'ok';

        return response()->json([
            'ready' => $lista,
            'status' => $lista ? 'listo' : 'no_disponible',
            'dependencias' => ['base_datos' => $baseDatos],
            'instancia' => config('app.instancia'),
            'hora' => now()->toIso8601String(),
        ], $lista ? 200 : 503);
    }
}
