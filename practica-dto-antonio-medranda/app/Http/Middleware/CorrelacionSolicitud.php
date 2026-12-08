<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Práctica 4.4: identificador de correlación y registro de cada solicitud a /api.
 *
 * - Usa el X-Correlation-ID recibido (el proxy NGINX lo envía) si tiene un formato
 *   seguro; si falta o no es válido, genera un UUID.
 * - Lo deja en la solicitud, así los controladores (por ejemplo SolicitudController)
 *   usan el mismo, y lo devuelve en la respuesta.
 * - Escribe una línea en el canal "observabilidad": instante, instancia, método, ruta,
 *   código HTTP, resultado y duración. No registra cabeceras, cuerpo ni tokens.
 */
class CorrelacionSolicitud
{
    public const CABECERA = 'X-Correlation-ID';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $recibido = (string) $request->headers->get(self::CABECERA, '');
        $cid = preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $recibido) === 1 ? $recibido : (string) Str::uuid();
        $request->headers->set(self::CABECERA, $cid);

        $inicio = microtime(true);
        $respuesta = $next($request);
        $codigo = $respuesta->getStatusCode();

        // Si el controlador ya fijó uno (el canal de mensajes de la 3.2 usa el correlation_id
        // del cuerpo del mensaje), se respeta ese; si no, se devuelve el de la solicitud.
        if ($respuesta->headers->has(self::CABECERA)) {
            $cid = (string) $respuesta->headers->get(self::CABECERA);
        } else {
            $respuesta->headers->set(self::CABECERA, $cid);
        }

        // Un fallo al escribir el registro no debe convertir la respuesta en un error.
        try {
            Log::channel('observabilidad')->info('solicitud', [
                'correlation_id' => $cid,
                'instante' => now()->format('Y-m-d\TH:i:s.vP'),
                'instancia' => config('app.instancia'),
                'metodo' => $request->method(),
                'ruta' => '/'.$request->path(),
                'codigo' => $codigo,
                'resultado' => match (true) {
                    $codigo >= 500 => 'error_servidor',
                    $codigo >= 400 => 'error_cliente',
                    default => 'ok',
                },
                'duracion_ms' => (int) round((microtime(true) - $inicio) * 1000),
            ]);
        } catch (Throwable) {
            // Se pierde una línea de registro, no la solicitud.
        }

        return $respuesta;
    }
}
