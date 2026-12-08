<?php

namespace Tests\Feature;

use App\Exceptions\LegacyWriteAttemptException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyConnectionGuardTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('legacy.enabled', true);
        $app['config']->set('legacy.database.connection', 'legacy');
        $app['config']->set('legacy.database.read_only', true);
    }

    public function test_legacy_connection_allows_selects(): void
    {
        $result = DB::connection('legacy')->selectOne('SELECT 1 AS value');

        $this->assertSame(1, $result->value);
    }

    public function test_legacy_connection_blocks_writes_before_the_database_executes_them(): void
    {
        $this->expectException(LegacyWriteAttemptException::class);

        DB::connection('legacy')->insert('INSERT INTO missing_table (id) VALUES (1)');
    }
}
