<?php

namespace Tests\Postgres;

use Illuminate\Database\Connection;
use Illuminate\Support\Arr;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PostgresTestDatabase
{
    public static function connect(string $schema): Connection
    {
        $url = getenv('GREENCYCLE_POSTGRES_TEST_URL');

        if ($url === false || ! str_starts_with($url, 'pgsql://')) {
            throw new RuntimeException('Set GREENCYCLE_POSTGRES_TEST_URL to a dedicated PostgreSQL test database.');
        }

        $credentials = Arr::only((new ConfigurationUrlParser)->parseConfiguration($url), [
            'host', 'port', 'database', 'username', 'password', 'sslmode',
        ]);

        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => $credentials + [
                'driver' => 'pgsql',
                'charset' => 'utf8',
                'sslmode' => 'prefer',
                'search_path' => $schema,
            ],
        ]);

        DB::purge('pgsql');

        return DB::connection();
    }
}
