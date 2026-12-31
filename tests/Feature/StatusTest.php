<?php

namespace Tests\Feature;

use Tests\TestCase;

class StatusTest extends TestCase
{
    public function test_public_status_matches_release_and_limits_json_fields(): void
    {
        config(['app.version' => '2.3.4', 'app.build' => 'abcdef012345', 'app.built_at' => '2027-01-01T12:30:00Z']);
        $this->get('/status')->assertOk()->assertSee('v2.3.4')->assertSee('abcdef012345')
            ->assertSee('2027-01-01T12:30:00Z')->assertSee('/api/status')
            ->assertHeaderContains('Cache-Control', 'no-store');
        $this->getJson('/api/status')->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertExactJson(['status' => 'ok', 'version' => '2.3.4', 'build' => 'abcdef012345', 'built_at' => '2027-01-01T12:30:00Z']);
    }
}
