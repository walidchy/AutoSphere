<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_reports_database_access(): void
    {
        $this->getJson('/api/v1/ready')->assertOk()->assertJsonPath('status', 'ready');
    }

    public function test_api_failure_keeps_request_reference_and_removes_internal_details(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/test-failure', static function () {
            throw new \RuntimeException('Synthetic private diagnostics');
        });
        $this->getJson('/api/v1/test-failure')->assertStatus(500)->assertHeader('X-Request-Id')
            ->assertExactJson(['message' => 'AutoSphere is temporarily unavailable.']);
        $this->getJson('/api/v1/catalog/vehicles/nonexistent-fixture')->assertNotFound()
            ->assertExactJson(['message' => 'This resource is unavailable.']);
    }
}
