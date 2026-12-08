<?php

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class TableStartTest extends TestCase
{
    public function testSetsGivenIncrement()
    {
        DB::shouldReceive('unprepared')
            ->once()
            ->with('ALTER TABLE `tester` AUTO_INCREMENT = 5000;');

        $this->artisan('db:table-start tester --number=5000')
            ->expectsOutput('Set increment of: tester to 5000.')
            ->assertExitCode(0);
    }

    public function testSetsRandomIncrementWhenNumberOmitted()
    {
        DB::shouldReceive('unprepared')
            ->once()
            ->with(Mockery::on(fn ($sql) => preg_match('/\AALTER TABLE `tester` AUTO_INCREMENT = \d+;\z/', $sql) === 1));

        $this->artisan('db:table-start tester')
            ->assertExitCode(0);
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRejectsInvalidTable(string $table)
    {
        DB::shouldReceive('unprepared')->never();

        $this->artisan('db:table-start', ['table' => $table, '--number' => 5000])
            ->expectsOutputToContain('Invalid table name')
            ->assertExitCode(1);
    }

    public static function invalidNumbers(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-5'],
            'text' => ['abc'],
            'statement' => ['1; DROP TABLE x'],
            'decimal' => ['1.5'],
            'comment' => ['5000 -- x'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidNumbers')]
    public function testRejectsInvalidNumber(string $number)
    {
        DB::shouldReceive('unprepared')->never();

        $this->artisan('db:table-start', ['table' => 'tester', '--number' => $number])
            ->expectsOutput('The --number option must be an integer greater than 0.')
            ->assertExitCode(1);
    }
}
