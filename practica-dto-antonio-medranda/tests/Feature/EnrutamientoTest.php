<?php

namespace Tests\Feature;

use App\Jobs\Consumidores\ConsumidorFacturacion;
use App\Jobs\Consumidores\ConsumidorInventario;
use App\Jobs\Consumidores\ConsumidorNotificaciones;
use App\Models\BitacoraMensaje;
use App\Models\MensajeConsumido;
use App\Models\MensajeNoEnrutable;
use App\Models\Pedido;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Práctica 3.2: Content-Based Router y Message Filter sobre eventos de pedido.
 * Casos obligatorios de la guía (1–6) y casos adicionales (transporte, correlación, permisos).
 */
class EnrutamientoTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private string $tokenAdmin;

    private int $pedidoId;

    protected function setUp(): void
    {
        parent::setUp();

        // Un pedido real, registrado por un cliente con el proceso de la práctica 2.2.
        $tokenCliente = $this->login('cliente.web@demo.test');
        $this->pedidoId = $this->withToken($tokenCliente)->postJson('/api/pedidos', [
            'metodo_pago' => 'tarjeta',
            'direccion_entrega' => 'Av. 4 de Noviembre y calle 15, Manta',
            'items' => [['producto_id' => 1, 'cantidad' => 2], ['producto_id' => 2, 'cantidad' => 1]],
        ])->assertCreated()->json('data.pedido_id');

        $this->app['auth']->forgetGuards();
        $this->tokenAdmin = $this->login('admin@demo.test');
    }

    private function login(string $email): string
    {
        return $this->withoutToken()->postJson('/api/auth/login', [
            'email' => $email,
            'password' => env('DEMO_USER_PASSWORD'),
        ])->assertOk()->json('access_token');
    }

    private function mensaje(array $cambios = []): array
    {
        return array_replace_recursive([
            'id' => 'evt-1001',
            'tipo' => 'pedido.creado',
            'prioridad' => 'alta',
            'estado' => 'activo',
            'correlation_id' => 'clase-32',
            'datos' => ['pedido_id' => $this->pedidoId, 'total' => 138.30],
        ], $cambios);
    }

    private function publicar(array $mensaje, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->tokenAdmin)->postJson('/api/mensajes', $mensaje);
    }

    public static function tiposValidos(): array
    {
        return [
            'caso 1: pedido.creado → inventario' => ['pedido.creado', 'inventario', ConsumidorInventario::class],
            'caso 2: pedido.pagado → facturacion' => ['pedido.pagado', 'facturacion', ConsumidorFacturacion::class],
            'caso 3: pedido.cancelado → notificaciones' => ['pedido.cancelado', 'notificaciones', ConsumidorNotificaciones::class],
        ];
    }

    // ---------------------------------------------------------------- casos 1–3

    #[DataProvider('tiposValidos')]
    public function test_casos_1_a_3_cada_tipo_llega_solo_a_la_cola_de_su_consumidor(string $tipo, string $cola, string $consumidor): void
    {
        Queue::fake();

        $this->publicar($this->mensaje(['tipo' => $tipo]))
            ->assertAccepted()
            ->assertJson(['resultado' => 'enrutado', 'tipo' => $tipo, 'destino' => $cola]);

        Queue::assertPushedOn($cola, $consumidor);
        Queue::assertCount(1);
        $this->assertDatabaseHas('bitacora_mensajes', ['mensaje_id' => 'evt-1001', 'decision' => 'enrutado', 'destino' => $cola]);
    }

    public function test_los_consumidores_procesan_cada_mensaje_una_sola_vez_y_en_el_proceso_correcto(): void
    {
        // Sin Queue::fake: en pruebas la cola es "sync" y el consumidor se ejecuta de verdad.
        $this->publicar($this->mensaje(['id' => 'evt-1', 'tipo' => 'pedido.creado']))->assertAccepted();
        $this->publicar($this->mensaje(['id' => 'evt-2', 'tipo' => 'pedido.pagado']))->assertAccepted();
        $this->publicar($this->mensaje(['id' => 'evt-3', 'tipo' => 'pedido.cancelado']))->assertAccepted();

        $this->assertSame(
            ['inventario' => ['evt-1'], 'facturacion' => ['evt-2'], 'notificaciones' => ['evt-3']],
            MensajeConsumido::orderBy('id')->get()->groupBy('consumidor')
                ->map(fn ($filas) => $filas->pluck('mensaje_id')->all())->all(),
        );
        $this->assertStringContainsString('3 unidades de 2 producto(s)', MensajeConsumido::where('consumidor', 'inventario')->value('detalle'));
        $this->assertSame('pagado', Pedido::find($this->pedidoId)->estado);
    }

    // ---------------------------------------------------------------- caso 4

    public function test_caso_4_tipo_desconocido_va_a_no_enrutables_y_no_a_un_consumidor(): void
    {
        Queue::fake();

        $this->publicar($this->mensaje(['id' => 'evt-1004', 'tipo' => 'pedido.devuelto']))
            ->assertAccepted()
            ->assertJson(['resultado' => 'no_enrutable', 'destino' => 'no_enrutables'])
            ->assertJsonPath('motivo', 'Tipo no reconocido: "pedido.devuelto". Queda pendiente de revisión.');

        Queue::assertNothingPushed();
        $this->assertSame('pedido.devuelto', MensajeNoEnrutable::sole()->contenido['tipo']);
        $this->assertDatabaseHas('bitacora_mensajes', ['mensaje_id' => 'evt-1004', 'decision' => 'no_enrutable']);
    }

    // ---------------------------------------------------------------- caso 5

    public function test_caso_5_mensaje_anulado_no_pasa_el_filtro_y_queda_constancia(): void
    {
        Queue::fake();

        $this->publicar($this->mensaje(['id' => 'evt-1005', 'tipo' => 'pedido.pagado', 'estado' => 'anulado']))
            ->assertOk()
            ->assertJson(['resultado' => 'filtrado', 'destino' => null])
            ->assertJsonPath('motivo', 'F1: el mensaje está "anulado"; solo se procesan mensajes activos.');

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('bitacora_mensajes', ['mensaje_id' => 'evt-1005', 'decision' => 'filtrado', 'destino' => null]);
        $this->assertSame('pendiente', Pedido::find($this->pedidoId)->estado);
    }

    public function test_caso_5b_total_cero_no_pasa_el_filtro(): void
    {
        Queue::fake();

        $this->publicar($this->mensaje(['datos' => ['total' => 0]]))
            ->assertOk()
            ->assertJsonPath('motivo', 'F2: el total del pedido debe ser mayor que 0.');

        Queue::assertNothingPushed();
    }

    // ---------------------------------------------------------------- caso 6

    public function test_caso_6_mensaje_sin_campo_obligatorio_se_rechaza_antes_de_enrutar(): void
    {
        Queue::fake();
        $mensaje = $this->mensaje(['id' => 'evt-1006']);
        unset($mensaje['tipo']);

        $this->publicar($mensaje)
            ->assertUnprocessable()
            ->assertJsonPath('errors.tipo.0', 'El campo tipo es obligatorio.');

        Queue::assertNothingPushed();
        $this->assertSame(0, BitacoraMensaje::count());
    }

    // ---------------------------------------------------------------- adicionales

    public function test_fallo_de_transporte_se_distingue_del_rechazo_por_regla(): void
    {
        Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('La cola no responde'));

        $this->publicar($this->mensaje(['id' => 'evt-1007']))
            ->assertStatus(503)
            ->assertJson(['resultado' => 'fallo_transporte', 'destino' => 'inventario']);

        $this->assertDatabaseHas('bitacora_mensajes', ['mensaje_id' => 'evt-1007', 'decision' => 'fallo_transporte']);
    }

    public function test_propaga_o_genera_el_correlation_id(): void
    {
        Queue::fake();

        $this->publicar($this->mensaje())
            ->assertHeader('X-Correlation-ID', 'clase-32')
            ->assertJsonPath('correlation_id', 'clase-32');

        $sinId = $this->mensaje(['id' => 'evt-1008']);
        unset($sinId['correlation_id']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $this->publicar($sinId)->json('correlation_id'));
    }

    public function test_solo_un_administrador_publica_mensajes(): void
    {
        Queue::fake();

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->postJson('/api/mensajes', $this->mensaje())->assertUnauthorized();

        $this->publicar($this->mensaje(['tipo' => 'pedido.pagado']), $this->login('cliente.movil@demo.test'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo un administrador o un servicio interno puede publicar o consultar mensajes.');

        Queue::assertNothingPushed();
    }

    public function test_registro_muestra_lo_que_recibio_cada_destino(): void
    {
        $this->publicar($this->mensaje(['id' => 'evt-1', 'tipo' => 'pedido.creado']));
        $this->publicar($this->mensaje(['id' => 'evt-4', 'tipo' => 'pedido.devuelto']));
        $this->publicar($this->mensaje(['id' => 'evt-5', 'estado' => 'anulado']));

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenAdmin)->getJson('/api/mensajes/registro')
            ->assertOk()
            ->assertJsonPath('consumidores.inventario.0.mensaje_id', 'evt-1')
            ->assertJsonCount(0, 'consumidores.facturacion')
            ->assertJsonCount(0, 'consumidores.notificaciones')
            ->assertJsonPath('no_enrutables.0.mensaje_id', 'evt-4')
            ->assertJsonPath('bitacora.2.decision', 'filtrado');
    }
}
