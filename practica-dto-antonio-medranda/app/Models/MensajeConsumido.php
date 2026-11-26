<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mensaje que un consumidor procesó realmente desde su cola (Práctica 3.2). */
class MensajeConsumido extends Model
{
    protected $table = 'mensajes_consumidos';

    protected $fillable = ['consumidor', 'mensaje_id', 'tipo', 'pedido_id', 'correlation_id', 'detalle'];

    protected function casts(): array
    {
        return ['pedido_id' => 'integer'];
    }
}
