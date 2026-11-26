<?php

namespace App\Jobs\Consumidores;

use App\Models\Pedido;

/**
 * Cola "notificaciones" ← mensajes pedido.cancelado.
 * Prepara el aviso de cancelación para el cliente. El envío de correo se simula:
 * se registra el aviso, pero no se manda ningún correo real.
 */
class ConsumidorNotificaciones extends Consumidor
{
    public function nombre(): string
    {
        return 'notificaciones';
    }

    protected function procesar(Pedido $pedido): string
    {
        $destinatario = $pedido->usuario?->email ?? 'cliente sin correo';

        return "Aviso de cancelación del pedido #{$pedido->id} preparado para {$destinatario} (envío de correo simulado).";
    }
}
