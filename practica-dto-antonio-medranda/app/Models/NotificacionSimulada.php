<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aviso que deja el consumidor NotificarResponsable. No se envía ningún correo (Práctica 3.4). */
class NotificacionSimulada extends Model
{
    protected $table = 'notificaciones_simuladas';

    protected $fillable = ['solicitud_id', 'destinatario', 'canal', 'mensaje', 'correlation_id'];

    protected function casts(): array
    {
        return ['solicitud_id' => 'integer'];
    }
}
