<?php

namespace App\Mensajeria;

/**
 * MESSAGE FILTER: decide SI un mensaje válido debe procesarse.
 *
 * No decide a dónde va (eso es el enrutador). Un mensaje que no cumple una regla
 * no llega a ningún consumidor; queda en la bitácora como "filtrado". Es una
 * decisión de negocio, no un error del transporte.
 */
final class FiltroDeMensajes
{
    /** Reglas de aceptación (también se muestran en el informe). */
    public const REGLAS = [
        'F1' => 'Solo se procesan mensajes con estado "activo" (el productor puede anular un mensaje).',
        'F2' => 'El total del pedido (datos.total) debe ser mayor que 0.',
    ];

    /** Devuelve null si el mensaje pasa el filtro; si no, el motivo del rechazo. */
    public function motivoDeRechazo(array $mensaje): ?string
    {
        if ($mensaje['estado'] !== 'activo') {
            return "F1: el mensaje está \"{$mensaje['estado']}\"; solo se procesan mensajes activos.";
        }

        if ((float) $mensaje['datos']['total'] <= 0) {
            return 'F2: el total del pedido debe ser mayor que 0.';
        }

        return null;
    }
}
