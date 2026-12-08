<?php

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class DatabaseTableOptimizeTest extends TestCase
{
    public function testOptimizeTable()
    {
        DB::shouldReceive('unprepared')
            ->once()
            ->with('OPTIMIZE table `tester`');

        $this->artisan('db:table-optimize tester')
            ->assertExitCode(0);
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRejectsInvalidTable(string $table)
    {
        DB::shouldReceive('unprepared')->never();

        $this->artisan('db:table-optimize', ['table' => $table])
            ->expectsOutputToContain('Invalid table name')
            ->assertExitCode(1);
    }
}
