<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Solicitud de soporte de un cliente del e-commerce (Práctica 3.4). */
class Solicitud extends Model
{
    protected $table = 'solicitudes';

    protected $fillable = ['usuario_id', 'asunto', 'descripcion', 'estado', 'correlation_id'];

    /** Igual al valor por defecto de la columna, para que el modelo lo tenga sin volver a leer la fila. */
    protected $attributes = ['estado' => 'registrada'];

    protected function casts(): array
    {
        return ['usuario_id' => 'integer'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
