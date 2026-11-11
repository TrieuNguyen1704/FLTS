<?php

namespace Tests;

use Illuminate\Foundation\Application;

trait CreatesApplication
{
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        // Docker supplies MySQL variables to the API process. Tests must always
        // override them before RefreshDatabase resolves a connection so the
        // demo database is never migrated or truncated by PHPUnit.
        // phpunit.mysql.xml opts in to MySQL (FLTS_TEST_DB=mysql), and only for a throwaway database
        // whose name ends in "_test": SQLite and MySQL order foreign-key cascades differently.
        if (env('FLTS_TEST_DB') === 'mysql' && str_ends_with((string) env('DB_DATABASE'), '_test')) {
            $app['config']->set('database.default', 'mysql');
            return $app;
        }
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');

        return $app;
    }
}
