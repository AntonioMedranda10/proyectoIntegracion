<?php

namespace App\Jobs\Consumidores;

use App\Models\Pedido;

/**
 * Cola "facturacion" ← mensajes pedido.pagado.
 * Emite el comprobante con el total guardado en la base (no el del mensaje)
 * y marca el pedido como pagado.
 */
class ConsumidorFacturacion extends Consumidor
{
    public function nombre(): string
    {
        return 'facturacion';
    }

    protected function procesar(Pedido $pedido): string
    {
        $pedido->update(['estado' => 'pagado']);

        return sprintf(
            'Comprobante FAC-%06d emitido por $%s; pedido #%d marcado como pagado.',
            $pedido->id,
            number_format((float) $pedido->total, 2),
            $pedido->id,
        );
    }
}
