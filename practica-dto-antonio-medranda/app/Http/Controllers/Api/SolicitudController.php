<?php

namespace App\Http\Controllers\Api;

use App\Events\SolicitudCreada;
use App\Http\Controllers\Controller;
use App\Http\Requests\CrearSolicitudRequest;
use App\Models\AuditoriaEvento;
use App\Models\NotificacionSimulada;
use App\Models\Solicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Práctica 3.4: el PRODUCTOR del evento SolicitudCreada.
 * Guarda la solicitud y, solo después, publica el evento. No conoce a los consumidores.
 */
class SolicitudController extends Controller
{
    /** POST /api/solicitudes -> 201 */
    public function store(CrearSolicitudRequest $request): JsonResponse
    {
        $cid = $this->correlationId($request);

        // 1. Persistir. Si la escritura falla se lanza una excepción, el método termina aquí
        //    y el evento nunca se emite.
        $solicitud = DB::transaction(fn () => Solicitud::create([
            'usuario_id' => $request->user()->id,
            'asunto' => $request->validated('asunto'),
            'descripcion' => $request->validated('descripcion'),
            'correlation_id' => $cid,
        ]));

        Log::channel('eventos')->info("Solicitud #{$solicitud->id} guardada en la base", [
            'solicitud_id' => $solicitud->id,
            'cid' => $cid,
        ]);

        // 2. Publicar el evento SOLO después de que la transacción se confirmó.
        $fecha = $solicitud->created_at->toIso8601String();
        SolicitudCreada::dispatch($solicitud->id, $fecha, $cid);

        Log::channel('eventos')->info('Evento SolicitudCreada emitido', [
            'solicitud_id' => $solicitud->id,
            'fecha' => $fecha,
            'cid' => $cid,
        ]);

        return response()->json([
            'data' => [
                'solicitud_id' => $solicitud->id,
                'asunto' => $solicitud->asunto,
                'estado' => $solicitud->estado,
                'fecha' => $fecha,
                'correlation_id' => $cid,
            ],
            'evento' => 'SolicitudCreada emitido: auditoría y notificación se procesan en sus colas.',
        ], 201)
            ->header('X-Correlation-ID', $cid)
            ->header('Location', url("/api/solicitudes/{$solicitud->id}/eventos"));
    }

    /** GET /api/solicitudes/{id}/eventos -> qué hizo cada consumidor con el evento de esa solicitud. */
    public function eventos(Request $request, Solicitud $solicitud): JsonResponse
    {
        $usuario = $request->user();
        if (! $usuario->esAdmin() && $solicitud->usuario_id !== $usuario->id) {
            // Se convierte en un 403 JSON limpio (bootstrap/app.php), igual que en PedidoPolicy.
            throw new AccessDeniedHttpException('No tienes permiso para ver esta solicitud.');
        }

        $filtro = fn ($consulta) => $consulta
            ->where('solicitud_id', $solicitud->id)
            ->where('correlation_id', $solicitud->correlation_id)
            ->orderBy('id');

        return response()->json([
            'solicitud' => [
                'solicitud_id' => $solicitud->id,
                'asunto' => $solicitud->asunto,
                'correlation_id' => $solicitud->correlation_id,
                'guardada_en' => $solicitud->created_at->format('Y-m-d H:i:s'),
            ],
            'auditoria' => $filtro(AuditoriaEvento::query())->get()->map(fn (AuditoriaEvento $a) => [
                'evento' => $a->evento,
                'detalle' => $a->detalle,
                'registrado_en' => $a->created_at->format('Y-m-d H:i:s'),
            ]),
            'notificacion' => $filtro(NotificacionSimulada::query())->get()->map(fn (NotificacionSimulada $n) => [
                'destinatario' => $n->destinatario,
                'canal' => $n->canal,
                'mensaje' => $n->mensaje,
                'registrada_en' => $n->created_at->format('Y-m-d H:i:s'),
            ]),
        ]);
    }

    /** Usa el X-Correlation-ID recibido si es válido; si falta o no es válido, genera un UUID. */
    private function correlationId(Request $request): string
    {
        $recibido = (string) $request->header('X-Correlation-ID', '');

        return preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $recibido) === 1 ? $recibido : (string) Str::uuid();
    }
}
