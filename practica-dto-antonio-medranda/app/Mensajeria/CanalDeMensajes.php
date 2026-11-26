<?php

namespace App\Mensajeria;

use App\Models\BitacoraMensaje;
use App\Models\MensajeNoEnrutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Recorrido de un mensaje ya validado:
 *
 *   productor → validación (MensajePedidoRequest) → FILTRO → ENRUTADOR → cola del consumidor
 *                                                      │           └──→ no_enrutables (revisión)
 *                                                      └──→ filtrado (no llega a ningún consumidor)
 *
 * Toda decisión queda en la bitácora (tabla bitacora_mensajes) y en storage/logs/mensajeria.log.
 */
final class CanalDeMensajes
{
    public function __construct(
        private FiltroDeMensajes $filtro,
        private EnrutadorPorContenido $enrutador,
    ) {}

    public function recibir(array $mensaje): ResultadoEntrega
    {
        // 1. Message Filter: ¿se debe procesar?
        $motivo = $this->filtro->motivoDeRechazo($mensaje);
        if ($motivo !== null) {
            return $this->registrar($mensaje, new ResultadoEntrega(ResultadoEntrega::FILTRADO, null, $motivo));
        }

        // 2. Content-Based Router: ¿a dónde va?
        $destino = $this->enrutador->destinoPara($mensaje);

        if ($destino === EnrutadorPorContenido::NO_ENRUTABLES) {
            MensajeNoEnrutable::create([
                'mensaje_id' => $mensaje['id'],
                'tipo' => $mensaje['tipo'],
                'correlation_id' => $mensaje['correlation_id'],
                'contenido' => $mensaje,
            ]);

            return $this->registrar($mensaje, new ResultadoEntrega(
                ResultadoEntrega::NO_ENRUTABLE,
                $destino,
                "Tipo no reconocido: \"{$mensaje['tipo']}\". Queda pendiente de revisión.",
            ));
        }

        // 3. Entrega: el mensaje se escribe SOLO en la cola del consumidor elegido.
        $consumidor = EnrutadorPorContenido::CONSUMIDORES[$destino];

        try {
            Bus::dispatch((new $consumidor($mensaje))->onQueue($destino));
        } catch (Throwable $e) {
            // Falla técnica (la cola no está disponible), distinta de un rechazo por regla de negocio.
            return $this->registrar($mensaje, new ResultadoEntrega(
                ResultadoEntrega::FALLO_TRANSPORTE,
                $destino,
                'No se pudo escribir en la cola ('.class_basename($e).').',
            ));
        }

        return $this->registrar($mensaje, new ResultadoEntrega(ResultadoEntrega::ENRUTADO, $destino, null));
    }

    /** Deja constancia de la decisión en la bitácora y en el log del canal. */
    private function registrar(array $mensaje, ResultadoEntrega $resultado): ResultadoEntrega
    {
        BitacoraMensaje::create([
            'mensaje_id' => $mensaje['id'],
            'tipo' => $mensaje['tipo'],
            'prioridad' => $mensaje['prioridad'],
            'correlation_id' => $mensaje['correlation_id'],
            'decision' => $resultado->decision,
            'destino' => $resultado->destino,
            'motivo' => $resultado->motivo,
        ]);

        $contexto = [
            'mensaje_id' => $mensaje['id'],
            'tipo' => $mensaje['tipo'],
            'destino' => $resultado->destino,
            'motivo' => $resultado->motivo,
            'cid' => $mensaje['correlation_id'],
        ];

        match ($resultado->decision) {
            ResultadoEntrega::ENRUTADO => Log::channel('mensajeria')->info('Mensaje enrutado', $contexto),
            ResultadoEntrega::FILTRADO => Log::channel('mensajeria')->notice('Mensaje filtrado (regla de negocio)', $contexto),
            ResultadoEntrega::NO_ENRUTABLE => Log::channel('mensajeria')->warning('Mensaje no enrutable', $contexto),
            ResultadoEntrega::FALLO_TRANSPORTE => Log::channel('mensajeria')->error('Fallo de transporte', $contexto),
        };

        return $resultado;
    }
}
