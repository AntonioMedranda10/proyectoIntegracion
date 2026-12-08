<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Constancia de cada decisión del canal de mensajes (Práctica 3.2). */
class BitacoraMensaje extends Model
{
    protected $table = 'bitacora_mensajes';

    protected $fillable = ['mensaje_id', 'tipo', 'prioridad', 'correlation_id', 'decision', 'destino', 'motivo'];
}
