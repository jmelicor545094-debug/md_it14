<?php

require dirname(__DIR__).'/vendor/autoload.php';

// PHPUnit applies its environment before this bootstrap, including for unit-only runs.
Tests\TestCase::assertTestDatabase(
    (string) Illuminate\Support\Env::get('DB_CONNECTION'),
    (string) Illuminate\Support\Env::get('DB_DATABASE'),
);
