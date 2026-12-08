<?php

namespace Tests\Feature;

use App\Events\SolicitudCreada;
use App\Listeners\NotificarResponsable;
use App\Listeners\RegistrarAuditoria;
use App\Models\AuditoriaEvento;
use App\Models\NotificacionSimulada;
use App\Models\Solicitud;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Práctica 3.4: evento SolicitudCreada (publish/subscribe) con dos consumidores en cola.
 */
class EventosSolicitudTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = $this->withoutToken()->postJson('/api/auth/login', [
            'email' => 'cliente.web@demo.test',
            'password' => env('DEMO_USER_PASSWORD'),
        ])->assertOk()->json('access_token');
    }

    private function crear(array $datos = ['asunto' => 'No llegó mi pedido'], ?string $cid = 'sol-A-001'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $cabeceras = $cid ? ['X-Correlation-ID' => $cid] : [];

        return $this->withToken($this->token)->postJson('/api/solicitudes', $datos, $cabeceras);
    }

    public function test_los_dos_consumidores_estan_suscritos_al_evento(): void
    {
        Event::fake();

        Event::assertListening(SolicitudCreada::class, RegistrarAuditoria::class);
        Event::assertListening(SolicitudCreada::class, NotificarResponsable::class);
    }

    public function test_guardar_una_solicitud_emite_solicitud_creada_con_id_fecha_y_correlacion(): void
    {
        Event::fake([SolicitudCreada::class]);

        $id = $this->crear()
            ->assertCreated()
            ->assertHeader('X-Correlation-ID', 'sol-A-001')
            ->assertJsonPath('data.correlation_id', 'sol-A-001')
            ->assertJsonPath('data.estado', 'registrada')
            ->json('data.solicitud_id');

        Event::assertDispatchedTimes(SolicitudCreada::class, 1);
        Event::assertDispatched(SolicitudCreada::class, fn (SolicitudCreada $e) => $e->solicitudId === $id
            && $e->correlationId === 'sol-A-001'
            && $e->fecha === Solicitud::find($id)->created_at->toIso8601String());
    }

    public function test_el_evento_se_emite_despues_de_guardar_la_solicitud(): void
    {
        Queue::fake(); // los consumidores reales quedan en cola; aquí solo interesa el momento de la emisión

        $existiaAlEmitir = null;
        Event::listen(SolicitudCreada::class, function (SolicitudCreada $e) use (&$existiaAlEmitir) {
            // Se ejecuta en el instante en que se emite el evento.
            $existiaAlEmitir = Solicitud::whereKey($e->solicitudId)->exists();
        });

        $this->crear()->assertCreated();

        $this->assertTrue($existiaAlEmitir, 'Al emitirse el evento, la solicitud ya debía estar guardada.');
    }

    public function test_si_la_validacion_falla_no_se_guarda_ni_se_emite_el_evento(): void
    {
        Event::fake([SolicitudCreada::class]);

        $this->crear(['descripcion' => 'Sin asunto'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.asunto.0', 'El campo asunto es obligatorio.');

        $this->assertSame(0, Solicitud::count());
        Event::assertNotDispatched(SolicitudCreada::class);
    }

    public function test_si_la_base_falla_al_guardar_no_se_emite_el_evento(): void
    {
        Event::fake([SolicitudCreada::class]);
        Schema::drop('solicitudes'); // simula que la escritura en la base no es posible

        $this->crear()->assertServerError();

        Event::assertNotDispatched(SolicitudCreada::class);
    }

    public function test_cada_consumidor_va_a_su_propia_cola(): void
    {
        Queue::fake();

        $this->crear()->assertCreated();

        Queue::assertPushedOn('auditoria', CallQueuedListener::class, fn ($job) => $job->class === RegistrarAuditoria::class);
        Queue::assertPushedOn('notificaciones', CallQueuedListener::class, fn ($job) => $job->class === NotificarResponsable::class);
        Queue::assertCount(2);
    }

    public function test_dos_solicitudes_producen_dos_reacciones_cada_una_rastreables_por_correlacion(): void
    {
        // Sin fakes: en pruebas la cola es "sync" y los dos consumidores se ejecutan de verdad.
        $a = $this->crear(['asunto' => 'No llegó mi pedido'], 'sol-A-001')->assertCreated()->json('data.solicitud_id');
        $b = $this->crear(['asunto' => 'Cambiar dirección de entrega'], 'sol-B-002')->assertCreated()->json('data.solicitud_id');

        foreach ([[$a, 'sol-A-001'], [$b, 'sol-B-002']] as [$id, $cid]) {
            $this->assertSame(1, AuditoriaEvento::where('solicitud_id', $id)->where('correlation_id', $cid)->count());
            $this->assertSame(1, NotificacionSimulada::where('solicitud_id', $id)->where('correlation_id', $cid)->count());
        }
        $this->assertSame('admin@demo.test', NotificacionSimulada::where('solicitud_id', $a)->value('destinatario'));

        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->getJson("/api/solicitudes/$b/eventos")
            ->assertOk()
            ->assertJsonPath('solicitud.correlation_id', 'sol-B-002')
            ->assertJsonCount(1, 'auditoria')
            ->assertJsonCount(1, 'notificacion');
    }

    public function test_sin_x_correlation_id_valido_se_genera_un_uuid(): void
    {
        Event::fake([SolicitudCreada::class]);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $this->crear(cid: null)->json('data.correlation_id'));
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $this->crear(cid: 'no válido!')->json('data.correlation_id'));
    }

    public function test_otro_cliente_no_puede_ver_los_eventos_de_una_solicitud_ajena(): void
    {
        Queue::fake();
        $id = $this->crear()->assertCreated()->json('data.solicitud_id');

        $this->app['auth']->forgetGuards();
        $otro = $this->withoutToken()->postJson('/api/auth/login', [
            'email' => 'cliente.movil@demo.test',
            'password' => env('DEMO_USER_PASSWORD'),
        ])->json('access_token');

        $this->app['auth']->forgetGuards();
        $this->withToken($otro)->getJson("/api/solicitudes/$id/eventos")
            ->assertForbidden()
            ->assertExactJson(['message' => 'No tienes permiso para ver esta solicitud.']);
    }

    public function test_sin_token_no_se_crea_la_solicitud(): void
    {
        Event::fake([SolicitudCreada::class]);
        $this->app['auth']->forgetGuards();

        $this->withoutToken()->postJson('/api/solicitudes', ['asunto' => 'No llegó mi pedido'])->assertUnauthorized();

        Event::assertNotDispatched(SolicitudCreada::class);
    }
}
