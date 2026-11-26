<?php

namespace App\Jobs\Consumidores;

use App\Models\Pedido;

/**
 * Cola "inventario" ← mensajes pedido.creado.
 * Confirma la reserva de stock del pedido (el stock se descuenta al registrarlo).
 */
class ConsumidorInventario extends Consumidor
{
    public function nombre(): string
    {
        return 'inventario';
    }

    protected function procesar(Pedido $pedido): string
    {
        $unidades = $pedido->items->sum('cantidad');
        $productos = $pedido->items->count();

        return "Reserva de stock confirmada para el pedido #{$pedido->id}: {$unidades} unidades de {$productos} producto(s).";
    }
}
