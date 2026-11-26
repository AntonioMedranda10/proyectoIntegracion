<?php

namespace App\Mensajeria;

use App\Jobs\Consumidores\ConsumidorFacturacion;
use App\Jobs\Consumidores\ConsumidorInventario;
use App\Jobs\Consumidores\ConsumidorNotificaciones;

/**
 * CONTENT-BASED ROUTER: decide A DÓNDE va un mensaje que ya pasó el filtro.
 *
 * Inspecciona el contenido (campo "tipo") y elige un destino. Cada destino es una
 * cola de Laravel con su propio consumidor. Un tipo que ninguna regla reconoce
 * va a "no_enrutables" para revisión: nunca se descarta en silencio.
 */
final class EnrutadorPorContenido
{
    public const NO_ENRUTABLES = 'no_enrutables';

    /** Destino (nombre de la cola) => clase del consumidor que la atiende. */
    public const CONSUMIDORES = [
        'inventario' => ConsumidorInventario::class,
        'facturacion' => ConsumidorFacturacion::class,
        'notificaciones' => ConsumidorNotificaciones::class,
    ];

    public function destinoPara(array $mensaje): string
    {
        return match ($mensaje['tipo']) {
            'pedido.creado' => 'inventario',
            'pedido.pagado' => 'facturacion',
            'pedido.cancelado' => 'notificaciones',
            default => self::NO_ENRUTABLES,
        };
    }
}
