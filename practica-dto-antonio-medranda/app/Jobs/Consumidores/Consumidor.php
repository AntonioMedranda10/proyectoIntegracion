<?php

namespace App\Jobs\Consumidores;

use App\Models\MensajeConsumido;
use App\Models\Pedido;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Base de los consumidores. Cada consumidor atiende una sola cola y la procesa
 * un worker distinto: php artisan queue:work --queue=<nombre>.
 *
 * Al procesar deja constancia en mensajes_consumidos y en mensajeria.log.
 */
abstract class Consumidor implements ShouldQueue
{
    use Queueable;

    /** Reintentos si el procesamiento falla (por ejemplo, la base no responde). */
    public int $tries = 3;

    public function __construct(public array $mensaje) {}

    /** Nombre del consumidor; coincide con el nombre de su cola. */
    abstract public function nombre(): string;

    /** Trabajo propio del consumidor. Devuelve una frase con lo que hizo. */
    abstract protected function procesar(Pedido $pedido): string;

    public function handle(): void
    {
        $pedido = Pedido::with(['items', 'usuario'])->find($this->mensaje['datos']['pedido_id']);

        $detalle = $pedido
            ? $this->procesar($pedido)
            : "El pedido #{$this->mensaje['datos']['pedido_id']} ya no existe; no se realizó ninguna acción.";

        MensajeConsumido::create([
            'consumidor' => $this->nombre(),
            'mensaje_id' => $this->mensaje['id'],
            'tipo' => $this->mensaje['tipo'],
            'pedido_id' => $this->mensaje['datos']['pedido_id'],
            'correlation_id' => $this->mensaje['correlation_id'],
            'detalle' => $detalle,
        ]);

        Log::channel('mensajeria')->info("[{$this->nombre()}] procesó {$this->mensaje['id']}", [
            'tipo' => $this->mensaje['tipo'],
            'detalle' => $detalle,
            'cid' => $this->mensaje['correlation_id'],
        ]);
    }
}
