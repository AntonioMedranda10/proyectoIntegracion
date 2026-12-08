<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro que deja el consumidor RegistrarAuditoria por cada evento (Práctica 3.4). */
class AuditoriaEvento extends Model
{
    protected $table = 'auditoria_eventos';

    protected $fillable = ['evento', 'solicitud_id', 'correlation_id', 'detalle'];

    protected function casts(): array
    {
        return ['solicitud_id' => 'integer'];
    }
}
