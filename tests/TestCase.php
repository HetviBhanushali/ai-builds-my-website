<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // SAFETY: our tests wipe the database. They must NEVER run against your real MySQL database.
        $connection = $_ENV['DB_CONNECTION'] ?? getenv('DB_CONNECTION');
        $database = $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE');

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new \RuntimeException(
                'Tests must use SQLite in memory. Open phpunit.xml and make sure these two lines are active: '
                . '<env name="DB_CONNECTION" value="sqlite"/> and <env name="DB_DATABASE" value=":memory:"/>'
            );
        }

        parent::setUp();

        // Our pages use @vite, which needs built CSS files. Tests do not need real styles.
        $this->withoutVite();
    }
}