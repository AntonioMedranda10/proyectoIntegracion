<?php

namespace App\Mensajeria;

/** Lo que el canal decidió con un mensaje y el código HTTP con que se informa al productor. */
final readonly class ResultadoEntrega
{
    public const ENRUTADO = 'enrutado';

    public const FILTRADO = 'filtrado';

    public const NO_ENRUTABLE = 'no_enrutable';

    public const FALLO_TRANSPORTE = 'fallo_transporte';

    public function __construct(
        public string $decision,
        public ?string $destino,
        public ?string $motivo,
    ) {}

    public function codigoHttp(): int
    {
        return match ($this->decision) {
            // 202: aceptado; lo procesará el consumidor (o quedará en revisión) de forma asíncrona.
            self::ENRUTADO, self::NO_ENRUTABLE => 202,
            // 200: la petición se atendió; el mensaje no pasa por una regla de negocio. No es un error.
            self::FILTRADO => 200,
            // 503: falla técnica al escribir en la cola. El productor puede reintentar.
            self::FALLO_TRANSPORTE => 503,
        };
    }
}
