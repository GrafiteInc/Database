<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

class TableEmptyTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('database.default', 'cleanup');
        $app['config']->set('database.connections.cleanup', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    public function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 12:00:00');

        Schema::create('logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->index();
        });
    }

    public function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function seedLogs(int $old, int $recent): void
    {
        $rows = [];

        for ($i = 0; $i < $old; $i++) {
            $rows[] = ['created_at' => Carbon::now()->subDays(40 + $i)->toDateTimeString()];
        }

        for ($i = 0; $i < $recent; $i++) {
            $rows[] = ['created_at' => Carbon::now()->subDays(5 + $i)->toDateTimeString()];
        }

        DB::table('logs')->insert($rows);
    }

    public function testDeletesOldRowsAcrossMultipleBatches()
    {
        $this->seedLogs(5, 2);

        $this->artisan('db:table-empty logs --column=created_at --days=30 --batch=2')
            ->expectsOutput('Deleted 5 rows older than 30 days from logs.')
            ->assertExitCode(0);

        $this->assertSame(2, DB::table('logs')->count());
        $this->assertSame(0, DB::table('logs')->where('created_at', '<=', Carbon::now()->subDays(30))->count());
    }

    public function testStopsWhenOldRowsAreAnExactMultipleOfTheBatch()
    {
        $this->seedLogs(4, 3);

        $this->artisan('db:table-empty logs --column=created_at --days=30 --batch=2')
            ->expectsOutput('Deleted 4 rows older than 30 days from logs.')
            ->assertExitCode(0);

        $this->assertSame(3, DB::table('logs')->count());
    }

    public function testRunsBoundedDeleteStatements()
    {
        $this->seedLogs(5, 2);

        DB::enableQueryLog();

        $this->artisan('db:table-empty logs --column=created_at --days=30 --batch=2')
            ->assertExitCode(0);

        $deletes = array_values(array_filter(
            DB::getQueryLog(),
            fn ($entry) => str_starts_with($entry['query'], 'delete')
        ));

        // 2 + 2 + 1: the short final batch ends the loop.
        $this->assertCount(3, $deletes);

        foreach ($deletes as $entry) {
            $this->assertStringContainsString('limit 2', $entry['query']);
            $this->assertInstanceOf(DateTimeInterface::class, $entry['bindings'][0]);
        }
    }

    public function testMysqlUsesDeleteWithLimit()
    {
        config(['database.default' => 'mysql']);

        // Pretend mode quotes bindings through PDO; supply one so no MySQL server is needed.
        DB::connection('mysql')->setPdo(new PDO('sqlite::memory:'));

        $queries = DB::connection('mysql')->pretend(function () {
            Artisan::call('db:table-empty', [
                'table' => 'logs',
                '--column' => 'created_at',
                '--days' => 30,
            ]);
        });

        $this->assertCount(1, $queries);
        $this->assertSame(
            "delete from `logs` where `created_at` <= '2026-11-08 12:00:00' order by `created_at` asc limit 1000",
            $queries[0]['query']
        );
    }

    public function testTruncatesWithoutDays()
    {
        $this->seedLogs(3, 3);

        $this->artisan('db:table-empty logs')
            ->expectsOutput('Emptied the table: logs.')
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('logs')->count());
    }

    public function testZeroDaysDeletesUpToNowInsteadOfTruncating()
    {
        $this->seedLogs(2, 2);
        DB::table('logs')->insert(['created_at' => Carbon::now()->addDay()->toDateTimeString()]);

        $this->artisan('db:table-empty logs --column=created_at --days=0')
            ->expectsOutput('Deleted 4 rows older than 0 days from logs.')
            ->assertExitCode(0);

        $this->assertSame(1, DB::table('logs')->count());
    }

    public function testRejectsInvalidBatch()
    {
        $this->seedLogs(3, 0);

        $this->artisan('db:table-empty logs --column=created_at --days=30 --batch=0')
            ->expectsOutput('The --batch option must be an integer greater than 0.')
            ->assertExitCode(1);

        $this->assertSame(3, DB::table('logs')->count());
    }

    public function testRejectsInvalidDays()
    {
        $this->seedLogs(3, 0);

        $this->artisan('db:table-empty logs --column=created_at --days=abc')
            ->expectsOutput('The --days option must be an integer of 0 or more.')
            ->assertExitCode(1);

        $this->assertSame(3, DB::table('logs')->count());
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRejectsInvalidTable(string $table)
    {
        $this->seedLogs(3, 0);

        $this->artisan('db:table-empty', ['table' => $table])
            ->expectsOutputToContain('Invalid table name')
            ->assertExitCode(1);

        $this->assertSame(3, DB::table('logs')->count());
    }

    #[DataProvider('invalidIdentifiers')]
    public function testRejectsInvalidColumn(string $column)
    {
        $this->seedLogs(3, 0);

        $this->artisan('db:table-empty', ['table' => 'logs', '--column' => $column, '--days' => 30])
            ->expectsOutputToContain('Invalid column name')
            ->assertExitCode(1);

        $this->assertSame(3, DB::table('logs')->count());
    }
}
