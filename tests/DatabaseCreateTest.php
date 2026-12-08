<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;

class DatabaseCreateTest extends TestCase
{
    public function testCreateDatabase()
    {
        DB::shouldReceive('unprepared')
            ->once()
            ->with('CREATE DATABASE `tester` DEFAULT CHARACTER SET = `utf8mb4`');

        Artisan::call('db:create tester');
    }

    public function testAcceptsLongestValidName()
    {
        $name = '_'.str_repeat('a', 63);

        DB::shouldReceive('unprepared')
            ->once()
            ->with("CREATE DATABASE `{$name}` DEFAULT CHARACTER SET = `utf8mb4`");

        $this->artisan('db:create', ['name' => $name])
            ->assertExitCode(0);
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRejectsInvalidName(string $name)
    {
        DB::shouldReceive('unprepared')->never();

        $this->artisan('db:create', ['name' => $name])
            ->expectsOutputToContain('Invalid database name')
            ->assertExitCode(1);
    }

    public function testRejectsInvalidCharset()
    {
        config(['database.connections.mysql.charset' => 'utf8mb4` COLLATE x; --']);

        DB::shouldReceive('unprepared')->never();

        $this->artisan('db:create', ['name' => 'tester'])
            ->expectsOutputToContain('Invalid charset')
            ->assertExitCode(1);
    }
}
