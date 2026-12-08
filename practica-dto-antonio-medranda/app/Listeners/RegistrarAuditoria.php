<?php

namespace App\Listeners;

use App\Events\SolicitudCreada;
use App\Models\AuditoriaEvento;
use App\Models\Solicitud;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * CONSUMIDOR 1: escribe un registro de auditoría por cada SolicitudCreada.
 *
 * Va en su propia cola ("auditoria") y lo procesa su propio worker:
 * php artisan queue:work --queue=auditoria
 */
class RegistrarAuditoria implements ShouldQueue
{
    use InteractsWithQueue;

    /** Cola donde se encola este consumidor. */
    public $queue = 'auditoria';

    /** Reintentos si falla (por ejemplo, la base no responde). */
    public $tries = 3;

    public function handle(SolicitudCreada $evento): void
    {
        // Lee la solicitud desde la base: si el evento se hubiera emitido antes de guardar, no existiría.
        $solicitud = Solicitud::with('usuario')->findOrFail($evento->solicitudId);

        AuditoriaEvento::create([
            'evento' => 'SolicitudCreada',
            'solicitud_id' => $solicitud->id,
            'correlation_id' => $evento->correlationId,
            'detalle' => "Solicitud #{$solicitud->id} \"{$solicitud->asunto}\" registrada por {$solicitud->usuario->email} el {$evento->fecha}.",
        ]);

        Log::channel('eventos')->info("[auditoria] registró SolicitudCreada de la solicitud #{$solicitud->id}", [
            'solicitud_id' => $solicitud->id,
            'cid' => $evento->correlationId,
        ]);
    }
}
