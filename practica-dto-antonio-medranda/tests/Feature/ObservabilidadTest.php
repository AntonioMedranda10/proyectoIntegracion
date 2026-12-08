<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/** Práctica 4.4: /api/ready y el identificador de correlación en respuestas y registros. */
class ObservabilidadTest extends TestCase
{
    private function tirarBaseDeDatos(): string
    {
        $ruta = '/ruta/que/no/existe/bd-caida.sqlite';
        config(['database.connections.sqlite.database' => $ruta]);
        DB::purge('sqlite');

        return $ruta;
    }

    public function test_ready_responde_200_si_la_base_de_datos_responde(): void
    {
        config(['app.instancia' => 'api-a']);

        $this->getJson('/api/ready')
            ->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('dependencias.base_datos', 'ok')
            ->assertJsonPath('instancia', 'api-a');
    }

    public function test_ready_responde_503_sin_datos_internos_si_la_base_no_responde(): void
    {
        $ruta = $this->tirarBaseDeDatos();

        $respuesta = $this->getJson('/api/ready')
            ->assertStatus(503)
            ->assertJsonPath('ready', false)
            ->assertJsonPath('dependencias.base_datos', 'sin conexión');

        $this->assertStringNotContainsString($ruta, $respuesta->getContent());
        $this->assertStringNotContainsString('does not exist', $respuesta->getContent());
    }

    public function test_devuelve_el_correlation_id_recibido(): void
    {
        $this->getJson('/api/health', ['X-Correlation-ID' => 'prueba-health-1'])
            ->assertOk()
            ->assertHeader('X-Correlation-ID', 'prueba-health-1');
    }

    public function test_genera_un_uuid_si_falta_o_no_es_valido(): void
    {
        $sinCabecera = $this->getJson('/api/ready')->headers->get('X-Correlation-ID');
        $invalido = $this->getJson('/api/ready', ['X-Correlation-ID' => 'no válido; DROP'])->headers->get('X-Correlation-ID');

        $this->assertTrue(Str::isUuid($sinCabecera));
        $this->assertTrue(Str::isUuid($invalido));
    }

    public function test_registra_cada_solicitud_con_su_correlation_id_y_sin_secretos(): void
    {
        config(['app.instancia' => 'api-b']);
        $canal = Mockery::mock();
        $canal->shouldReceive('info')->once()->withArgs(function (string $mensaje, array $contexto) {
            return $mensaje === 'solicitud'
                && $contexto['correlation_id'] === 'prueba-ready-1'
                && $contexto['instancia'] === 'api-b'
                && $contexto['metodo'] === 'GET'
                && $contexto['ruta'] === '/api/ready'
                && $contexto['codigo'] === 503
                && $contexto['resultado'] === 'error_servidor'
                && is_int($contexto['duracion_ms'])
                && ! str_contains(json_encode($contexto), 'Bearer');
        });
        Log::shouldReceive('channel')->with('observabilidad')->andReturn($canal);
        Log::shouldReceive('warning'); // el aviso de ready al caer la base

        $this->tirarBaseDeDatos();

        $this->getJson('/api/ready', ['X-Correlation-ID' => 'prueba-ready-1', 'Authorization' => 'Bearer secreto-que-no-debe-registrarse'])
            ->assertStatus(503);
    }

    public function test_las_solicitudes_rechazadas_tambien_quedan_registradas(): void
    {
        $canal = Mockery::mock();
        $canal->shouldReceive('info')->once()->withArgs(
            fn (string $m, array $c) => $c['ruta'] === '/api/pedidos' && $c['codigo'] === 401 && $c['resultado'] === 'error_cliente'
        );
        Log::shouldReceive('channel')->with('observabilidad')->andReturn($canal);

        $this->getJson('/api/pedidos', ['X-Correlation-ID' => 'prueba-401'])
            ->assertUnauthorized()
            ->assertHeader('X-Correlation-ID', 'prueba-401');
    }
}
