<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_has_one_hundred_catalog_requests_a_minute_by_default(): void
    {
        $this->getJson('/api/v1/catalog/meta')->assertOk()->assertHeader('X-RateLimit-Limit', '100');
    }

    public function test_the_catalog_limit_is_enforced_at_the_configured_value(): void
    {
        config(['autosphere.catalog_per_minute' => 2]);
        $this->getJson('/api/v1/catalog/meta')->assertOk();
        $this->getJson('/api/v1/catalog/meta')->assertOk();
        $this->getJson('/api/v1/catalog/meta')->assertTooManyRequests();
    }
}
