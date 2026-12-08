<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prácticas 4.1 y 4.4: GET /api/health, la prueba de vida que usan Docker y el proxy. */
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

    /** Práctica 4.4: health es solo de vida; la caída de la base la informa /api/ready. */
    public function test_health_sigue_en_200_aunque_la_base_de_datos_no_responda(): void
    {
        config(['database.connections.sqlite.database' => '/ruta/que/no/existe/bd-caida.sqlite']);
        DB::purge('sqlite');

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }
}
