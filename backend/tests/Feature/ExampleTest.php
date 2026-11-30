<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_reports_database_access(): void
    {
        $this->getJson('/api/v1/ready')->assertOk()->assertJsonPath('status', 'ready');
    }
}
