<?php

namespace Tests\Feature;

use Tests\TestCase;

class RouteBootstrapTest extends TestCase
{
    public function test_route_list_builds_successfully(): void
    {
        // Bat lỗi bootstrap route som nếu import/controller bị vo.
        $this->artisan('route:list')
            ->assertExitCode(0);
    }

    public function test_production_exception_response_does_not_expose_internal_details(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson('/api/route-that-does-not-exist');

        $response->assertStatus(404)
            ->assertJsonMissingPath('file')
            ->assertJsonMissingPath('line')
            ->assertJsonPath('message', 'An unexpected error occurred.');
    }
}
