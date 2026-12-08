<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Práctica 4.1: GET /api/health, la comprobación que se hace en cada contenedor. */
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
}
