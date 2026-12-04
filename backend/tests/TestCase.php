<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        $this->guardTestDatabase();

        return parent::setUpTraits();
    }

    private function guardTestDatabase(): void
    {
        $connection = config('database.default');
        $config = config("database.connections.{$connection}", []);
        $driver = $config['driver'] ?? null;
        $database = $config['database'] ?? null;

        if ($driver !== 'mysql' || $database !== 'nirmal_greens_test') {
            throw new RuntimeException(
                "Refusing destructive test run: driver [{$driver}], database [{$database}]. "
                .'Tests require driver [mysql] and database [nirmal_greens_test].',
            );
        }
    }
}
