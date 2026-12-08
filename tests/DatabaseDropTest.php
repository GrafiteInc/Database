<?php

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class DatabaseDropTest extends TestCase
{
    public function testDropDatabase()
    {
        DB::shouldReceive('unprepared')
            ->once()
            ->with('DROP DATABASE `tester`');

        $this->artisan('db:drop tester')
            ->expectsConfirmation('Are you sure you want to drop database: tester?', 'yes')
            ->assertExitCode(0);
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRejectsInvalidNameWithoutPrompting(string $name)
    {
        DB::shouldReceive('unprepared')->never();

        // No expectsConfirmation: an unexpected prompt fails the test.
        $this->artisan('db:drop', ['name' => $name])
            ->expectsOutputToContain('Invalid database name')
            ->assertExitCode(1);
    }
}
