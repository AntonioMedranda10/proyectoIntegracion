<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Producto;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Práctica 2.4: autenticación (Sanctum), autorización (PedidoPolicy) y
 * gestión de credenciales. Usa tokens reales obtenidos con /api/auth/login.
 */
class SeguridadTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private const PEDIDO = [
        'metodo_pago' => 'tarjeta',
        'direccion_entrega' => 'Av. 4 de Noviembre y calle 15, Manta',
        'items' => [['producto_id' => 1, 'cantidad' => 2]],
    ];

    private function login(string $email): string
    {
        return $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => env('DEMO_USER_PASSWORD'),
        ])->assertOk()->json('access_token');
    }

    /** Envía una petición con el token dado (o sin token si es null). */
    private function como(?string $token, string $metodo, string $uri, array $datos = []): TestResponse
    {
        // El guard recuerda al usuario entre peticiones de una misma prueba: se limpia.
        $this->app['auth']->forgetGuards();
        $cabeceras = $token ? ['Authorization' => "Bearer $token"] : [];

        return $this->json($metodo, $uri, $datos, $cabeceras);
    }

    private function pedidoDe(string $token): int
    {
        return $this->como($token, 'POST', '/api/pedidos', self::PEDIDO)->assertCreated()->json('data.pedido_id');
    }

    // ---------------------------------------------------------------- P1: acceso permitido

    public function test_p1_cliente_autenticado_registra_y_consulta_su_pedido(): void
    {
        $token = $this->login('cliente.web@demo.test');

        $id = $this->pedidoDe($token);

        $this->como($token, 'GET', "/api/pedidos/$id")->assertOk()->assertJsonPath('data.pedido_id', $id);
        $this->como($token, 'GET', '/api/pedidos')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_el_pedido_queda_a_nombre_del_token_y_no_del_json(): void
    {
        $token = $this->login('cliente.web@demo.test');

        $this->como($token, 'POST', '/api/pedidos', [...self::PEDIDO, 'usuario_id' => 2])
            ->assertCreated()
            ->assertJsonPath('data.usuario_id', 1);
    }

    public function test_administrador_ve_todos_y_elimina_pedidos(): void
    {
        $id = $this->pedidoDe($this->login('cliente.web@demo.test'));
        $this->pedidoDe($this->login('cliente.movil@demo.test'));
        $admin = $this->login('admin@demo.test');

        $this->como($admin, 'GET', '/api/pedidos')->assertOk()->assertJsonCount(2, 'data');
        $this->como($admin, 'GET', "/api/pedidos/$id")->assertOk();
        $this->como($admin, 'DELETE', "/api/pedidos/$id")->assertOk();

        $this->assertNull(Pedido::find($id));
        $this->assertSame(13, Producto::find(1)->stock); // 15 - 2 - 2 + 2 devueltos
    }

    // ---------------------------------------------------------------- P2: sin autenticación (401)

    public function test_p2_sin_token_responde_401(): void
    {
        $this->como(null, 'GET', '/api/pedidos')->assertUnauthorized();
        $this->como(null, 'POST', '/api/pedidos', self::PEDIDO)->assertUnauthorized();
        $this->como(null, 'GET', '/api/pedidos/1')->assertUnauthorized();
        $this->como(null, 'DELETE', '/api/pedidos/1')->assertUnauthorized();

        $this->assertSame(0, Pedido::count());
    }

    /** Práctica 4.3: curl o un navegador no envían "Accept: application/json"; antes esto daba 500. */
    public function test_sin_token_y_sin_cabecera_accept_tambien_responde_401(): void
    {
        $this->get('/api/pedidos')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No autenticado. Envía un token válido en la cabecera Authorization: Bearer.');
    }

    public function test_token_invalido_responde_401(): void
    {
        $this->como('1|token-falso-inventado', 'GET', '/api/pedidos')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No autenticado. Envía un token válido en la cabecera Authorization: Bearer.');
    }

    public function test_token_revocado_con_logout_deja_de_funcionar(): void
    {
        $token = $this->login('cliente.web@demo.test');

        $this->como($token, 'POST', '/api/auth/logout')->assertOk();
        $this->como($token, 'GET', '/api/pedidos')->assertUnauthorized();
    }

    public function test_token_vencido_responde_401(): void
    {
        $token = $this->login('cliente.web@demo.test');

        $this->travel((int) config('sanctum.expiration') + 1)->minutes();

        $this->como($token, 'GET', '/api/pedidos')->assertUnauthorized();
    }

    public function test_credenciales_invalidas_no_revelan_si_el_correo_existe(): void
    {
        $existente = $this->postJson('/api/auth/login', ['email' => 'cliente.web@demo.test', 'password' => 'incorrecta']);
        $inexistente = $this->postJson('/api/auth/login', ['email' => 'nadie@demo.test', 'password' => 'incorrecta']);

        $existente->assertUnauthorized()->assertJsonPath('message', 'Credenciales inválidas.');
        $inexistente->assertUnauthorized()->assertJsonPath('message', 'Credenciales inválidas.');
    }

    public function test_login_bloquea_tras_5_intentos_fallidos(): void
    {
        foreach (range(1, 5) as $intento) {
            $this->postJson('/api/auth/login', ['email' => 'cliente.web@demo.test', 'password' => "mala-$intento"])
                ->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => 'cliente.web@demo.test', 'password' => env('DEMO_USER_PASSWORD')])
            ->assertStatus(429);
    }

    // ---------------------------------------------------------------- P3: sin permisos (403)

    public function test_p3_cliente_no_puede_ver_pedido_ajeno(): void
    {
        $id = $this->pedidoDe($this->login('cliente.web@demo.test'));
        $otro = $this->login('cliente.movil@demo.test');

        $this->como($otro, 'GET', "/api/pedidos/$id")
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para ver este pedido.');

        // Y en el listado no aparece.
        $this->como($otro, 'GET', '/api/pedidos')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_p3_cliente_no_puede_eliminar_pedidos_ni_los_suyos(): void
    {
        $token = $this->login('cliente.web@demo.test');
        $id = $this->pedidoDe($token);

        $this->como($token, 'DELETE', "/api/pedidos/$id")
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo un administrador puede eliminar pedidos.');

        $this->assertNotNull(Pedido::find($id));
    }

    // ---------------------------------------------------------------- P4: secretos y configuración

    public function test_p4_el_token_se_guarda_cifrado_y_no_en_claro(): void
    {
        $token = $this->login('cliente.web@demo.test');
        [, $secreto] = explode('|', $token, 2);

        $guardado = DB::table('personal_access_tokens')->value('token');

        $this->assertNotSame($secreto, $guardado);
        $this->assertSame(hash('sha256', $secreto), $guardado);
    }

    public function test_p4_respuestas_y_logs_no_exponen_contrasenas_ni_tokens(): void
    {
        Log::spy();
        $password = env('DEMO_USER_PASSWORD');

        $this->postJson('/api/auth/login', ['email' => 'cliente.web@demo.test', 'password' => 'incorrecta']);
        $token = $this->login('cliente.web@demo.test');
        $perfil = $this->como($token, 'GET', '/api/auth/me')->assertOk();

        $this->assertStringNotContainsString($password, $perfil->getContent());
        $this->assertArrayNotHasKey('password', $perfil->json());

        Log::shouldHaveReceived('warning')->withArgs(function (string $mensaje, array $contexto) {
            return ! str_contains(json_encode($contexto), 'incorrecta')
                && $contexto['email'] === 'cl*********@demo.test';
        });
        Log::shouldHaveReceived('info')->withArgs(
            fn (string $mensaje, array $contexto) => ! str_contains(json_encode($contexto), explode('|', $token)[1])
        );
    }

    public function test_respuestas_incluyen_cabeceras_de_seguridad(): void
    {
        $this->como(null, 'GET', '/api/pedidos')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
