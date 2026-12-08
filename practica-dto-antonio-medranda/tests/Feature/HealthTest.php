<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prácticas 4.1 y 4.3: GET /api/health, la comprobación que usan Docker y el proxy. */
class HealthTest extends TestCase
{
    public function test_health_responde_ok_sin_token(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure(['status', 'servicio', 'instancia', 'host', 'entorno', 'hora']);
    }

    public function test_health_indica_que_instancia_respondio(): void
    {
        config(['app.instancia' => 'api-a']);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('instancia', 'api-a')
            ->assertJsonPath('host', gethostname());
    }

    public function test_health_no_expone_configuracion_sensible(): void
    {
        $cuerpo = $this->getJson('/api/health')->getContent();

        $this->assertStringNotContainsString('APP_KEY', $cuerpo);
        $this->assertStringNotContainsString((string) config('app.key'), $cuerpo);
        $this->assertStringNotContainsString((string) config('database.connections.sqlite.database'), $cuerpo);
    }

    /** Práctica 4.3: la base de datos es la dependencia crítica del backend. */
    public function test_health_comprueba_la_base_de_datos(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('base_datos', 'ok')
            ->assertJsonPath('motor_bd', 'sqlite');
    }

    public function test_health_responde_503_si_la_base_de_datos_no_responde(): void
    {
        $ruta = '/ruta/que/no/existe/bd-caida.sqlite';
        config(['database.connections.sqlite.database' => $ruta]);
        DB::purge('sqlite');

        $respuesta = $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degradado')
            ->assertJsonPath('base_datos', 'sin conexión');

        // Ni la ruta ni el mensaje de la excepción llegan al cliente.
        $this->assertStringNotContainsString($ruta, $respuesta->getContent());
        $this->assertStringNotContainsString('does not exist', $respuesta->getContent());
    }
}
