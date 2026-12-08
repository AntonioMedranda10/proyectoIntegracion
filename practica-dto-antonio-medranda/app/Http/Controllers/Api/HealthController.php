<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Estado de la API.
 *
 * Práctica 4.1: indica que el proceso está vivo y QUIÉN respondió, para distinguir
 * dos contenedores creados con la misma imagen.
 * Práctica 4.3: además comprueba la base de datos, la dependencia crítica del
 * backend. Si no responde, devuelve 503 para que el proxy y Docker lo detecten.
 * Nunca devuelve el mensaje de error ni datos de conexión (host, usuario, clave).
 */
class HealthController extends Controller
{
    /** GET /api/health -> 200 (todo bien) | 503 (la base de datos no responde) */
    public function __invoke(): JsonResponse
    {
        $baseDatos = $this->comprobarBaseDatos();

        return response()->json([
            'status' => $baseDatos === 'ok' ? 'ok' : 'degradado',
            'servicio' => 'API de pedidos IS-803',
            'instancia' => config('app.instancia'), // variable de entorno INSTANCIA
            'host' => gethostname(),                // en Docker es el id corto del contenedor
            'entorno' => app()->environment(),
            'base_datos' => $baseDatos,
            'motor_bd' => DB::connection()->getDriverName(), // sqlite, pgsql...: solo el tipo
            'hora' => now()->toIso8601String(),
        ], $baseDatos === 'ok' ? 200 : 503);
    }

    private function comprobarBaseDatos(): string
    {
        try {
            DB::connection()->select('select 1');

            return 'ok';
        } catch (Throwable $e) {
            // El detalle queda en el log del servidor, no en la respuesta.
            Log::warning('health: la base de datos no responde', ['error' => class_basename($e)]);

            return 'sin conexión';
        }
    }
}
