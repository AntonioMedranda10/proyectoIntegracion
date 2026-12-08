<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Destino de revisión: mensajes válidos cuyo tipo ninguna regla reconoce.
 * Se guarda el mensaje completo para revisarlo o reenviarlo; nunca se descarta en silencio.
 */
class MensajeNoEnrutable extends Model
{
    protected $table = 'mensajes_no_enrutables';

    protected $fillable = ['mensaje_id', 'tipo', 'correlation_id', 'contenido', 'estado_revision'];

    protected function casts(): array
    {
        return ['contenido' => 'array'];
    }
}
