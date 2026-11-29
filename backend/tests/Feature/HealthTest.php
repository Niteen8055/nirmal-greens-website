<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_application_information(): void
    {
        config(['app.name' => 'Nirmal Greens']);

        $response = $this->getJson('/api/v1/health');

        $response->assertOk()->assertExactJson([
            'status' => 'ok',
            'application' => 'Nirmal Greens',
            'api_version' => 'v1',
        ]);
    }
}
