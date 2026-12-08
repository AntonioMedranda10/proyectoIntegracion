<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MensajePedidoRequest;
use App\Mensajeria\CanalDeMensajes;
use App\Mensajeria\EnrutadorPorContenido;
use App\Models\BitacoraMensaje;
use App\Models\MensajeConsumido;
use App\Models\MensajeNoEnrutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Práctica 3.2: canal de entrada de eventos de pedido.
 * Las dos rutas exigen token (auth:sanctum) y rol administrador (can:gestionar-mensajes).
 */
class MensajeController extends Controller
{
    /** POST /api/mensajes: validación → filtro → enrutador → cola del consumidor. */
    public function publicar(MensajePedidoRequest $request, CanalDeMensajes $canal): JsonResponse
    {
        $mensaje = $request->validated();
        // Si el productor no envía un identificador de correlación, se genera uno.
        $mensaje['correlation_id'] ??= (string) Str::uuid();

        $resultado = $canal->recibir($mensaje);

        return response()->json([
            'resultado' => $resultado->decision,
            'mensaje_id' => $mensaje['id'],
            'tipo' => $mensaje['tipo'],
            'destino' => $resultado->destino,
            'motivo' => $resultado->motivo,
            'correlation_id' => $mensaje['correlation_id'],
        ], $resultado->codigoHttp())->header('X-Correlation-ID', $mensaje['correlation_id']);
    }

    /** GET /api/mensajes/registro: evidencia de qué recibió cada destino y de cada decisión. */
    public function registro(): JsonResponse
    {
        $consumidos = MensajeConsumido::orderBy('id')->get()->groupBy('consumidor');

        $porConsumidor = [];
        foreach (array_keys(EnrutadorPorContenido::CONSUMIDORES) as $consumidor) {
            $porConsumidor[$consumidor] = ($consumidos[$consumidor] ?? collect())->map(fn (MensajeConsumido $m) => [
                'mensaje_id' => $m->mensaje_id,
                'tipo' => $m->tipo,
                'pedido_id' => $m->pedido_id,
                'detalle' => $m->detalle,
                'procesado_en' => $m->created_at->format('Y-m-d H:i:s'),
            ])->values();
        }

        return response()->json([
            'consumidores' => $porConsumidor,
            'no_enrutables' => MensajeNoEnrutable::orderBy('id')->get()->map(fn (MensajeNoEnrutable $m) => [
                'mensaje_id' => $m->mensaje_id,
                'tipo' => $m->tipo,
                'estado_revision' => $m->estado_revision,
                'recibido_en' => $m->created_at->format('Y-m-d H:i:s'),
            ]),
            'bitacora' => BitacoraMensaje::orderBy('id')->get()->map(fn (BitacoraMensaje $b) => [
                'mensaje_id' => $b->mensaje_id,
                'tipo' => $b->tipo,
                'decision' => $b->decision,
                'destino' => $b->destino,
                'motivo' => $b->motivo,
                'fecha' => $b->created_at->format('Y-m-d H:i:s'),
            ]),
        ]);
    }
}
