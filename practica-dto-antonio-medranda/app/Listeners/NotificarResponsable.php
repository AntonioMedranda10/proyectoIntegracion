<?php

namespace App\Listeners;

use App\Events\SolicitudCreada;
use App\Models\NotificacionSimulada;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * CONSUMIDOR 2: avisa al responsable de soporte que llegó una solicitud.
 *
 * La notificación es SIMULADA: se registra el aviso, pero no se envía ningún correo.
 * Va en su propia cola ("notificaciones"): php artisan queue:work --queue=notificaciones
 */
class NotificarResponsable implements ShouldQueue
{
    use InteractsWithQueue;

    public $queue = 'notificaciones';

    public $tries = 3;

    public function handle(SolicitudCreada $evento): void
    {
        $solicitud = Solicitud::findOrFail($evento->solicitudId);
        $responsable = User::where('rol', User::ROL_ADMIN)->orderBy('id')->value('email') ?? 'soporte@demo.test';

        NotificacionSimulada::create([
            'solicitud_id' => $solicitud->id,
            'destinatario' => $responsable,
            'canal' => 'correo (simulado)',
            'mensaje' => "Nueva solicitud #{$solicitud->id}: \"{$solicitud->asunto}\". Requiere atención.",
            'correlation_id' => $evento->correlationId,
        ]);

        Log::channel('eventos')->info("[notificacion] aviso simulado a {$responsable} por la solicitud #{$solicitud->id}", [
            'solicitud_id' => $solicitud->id,
            'cid' => $evento->correlationId,
        ]);
    }
}
