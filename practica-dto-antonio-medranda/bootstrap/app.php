<?php

use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\ContratoJson;
use App\Http\Middleware\CorrelacionSolicitud;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Globales: se aplican también a las respuestas 401 que auth:sanctum genera antes del controlador.
        // Práctica 4.4: CorrelacionSolicitud va primero para medir y registrar la respuesta final.
        $middleware->append([CorrelacionSolicitud::class, ContratoJson::class, CabecerasSeguridad::class]);

        // Práctica 4.3: la API no tiene página de login. Sin esto, una petición sin token y sin
        // "Accept: application/json" (curl, navegador) intentaba redirigir a route('login') y daba 500.
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 401: no hay token, es inválido, venció o fue revocado.
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'No autenticado. Envía un token válido en la cabecera Authorization: Bearer.'], 401)
            : null);

        // 403: el token es válido, pero el usuario no tiene permiso (mensaje de PedidoPolicy).
        $exceptions->render(fn (AccessDeniedHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage() ?: 'No tienes permiso para realizar esta acción.'], 403)
            : null);

        // 429: demasiados intentos de inicio de sesión.
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Demasiados intentos. Espera un minuto antes de volver a intentar.'], 429, $e->getHeaders())
            : null);

        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'El recurso solicitado no existe.'], 404)
            : null);
    })->create();
