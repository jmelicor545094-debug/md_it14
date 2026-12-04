<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use RuntimeException;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_driver_and_actual_test_connection(): void
    {
        $env = Env::getRepository();
        $previous = $env->get('DB_CONNECTION');
        try {
            $env->clear('DB_CONNECTION');
            $config = require config_path('database.php');
            $this->assertSame('mysql', $config['default']);
        } finally {
            if ($previous !== null) {
                $env->set('DB_CONNECTION', $previous);
            }
        }
        $this->assertSame('davao_medcare_inventory_test', $this->app['db']->selectOne('SELECT DATABASE() AS db')->db);
    }

    public function test_guard_rejects_a_non_test_database_before_refresh(): void
    {
        $this->expectException(RuntimeException::class);
        self::assertTestDatabase('mysql', 'unsafe_example');
    }

    public function test_demo_seeder_populates_the_guarded_schema_and_preserves_its_existing_demo(): void
    {
        // Exercise the local-only seeder after the connection guard and inside the test transaction.
        $this->app->detectEnvironment(fn () => 'local');
        try {
            $this->seed();
            $this->seed();
            $this->assertDatabaseCount('users', 2);
            $this->assertDatabaseCount('items', 6);
            $this->assertDatabaseHas('inventory_transactions', ['type' => 'out']);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }
}
