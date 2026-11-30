<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        if (!$app->environment('testing') || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.database') !== 'autosphere_test') {
            throw new RuntimeException('The test suite requires the isolated PostgreSQL autosphere_test database.');
        }

        return $app;
    }
}
