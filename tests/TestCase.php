<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public static function assertTestDatabase(string $driver, string $database): void
    {
        if ($driver !== 'mysql' || !str_ends_with($database, '_test') || $database !== 'davao_medcare_inventory_test') {
            throw new RuntimeException('Refusing database tests outside the dedicated MariaDB test schema.');
        }
    }

    public function createApplication()
    {
        $app = parent::createApplication();
        // This runs before RefreshDatabase boots. Verify configuration AND the write connection.
        $connection = $app['db']->connection();
        self::assertTestDatabase($connection->getDriverName(), $connection->getDatabaseName());
        self::assertTestDatabase($connection->getDriverName(), (string) $connection->getPdo()->query('SELECT DATABASE()')->fetchColumn());

        return $app;
    }
}
