<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * EVENTO DE DOMINIO: "se creó una solicitud".
 *
 * Describe algo que ya ocurrió (por eso está en pasado). El productor no sabe
 * quién lo escucha: solo lo publica. Lleva lo mínimo para que cada consumidor
 * sepa de qué solicitud se trata y pueda rastrearla con el correlation_id.
 */
class SolicitudCreada
{
    use Dispatchable;

    public function __construct(
        public int $solicitudId,
        public string $fecha,
        public string $correlationId,
    ) {}
}
