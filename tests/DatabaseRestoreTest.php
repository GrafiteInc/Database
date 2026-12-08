<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class DatabaseRestoreTest extends TestCase
{
    protected string $backupDirectory;

    public function setUp(): void
    {
        parent::setUp();

        $this->backupDirectory = sys_get_temp_dir().'/grafite-db-restore-test-'.uniqid();
        File::ensureDirectoryExists($this->backupDirectory);

        config([
            'backup.path' => $this->backupDirectory,
            'backup.filename' => 'db-backup',
            'filesystems.disks.backup' => ['driver' => 'local', 'root' => $this->backupDirectory.'/disk'],
            'database.connections.mysql' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => 3306,
                'database' => 'grafite',
                'username' => 'root',
                'password' => "se'cret",
            ],
        ]);
    }

    public function tearDown(): void
    {
        File::deleteDirectory($this->backupDirectory);

        parent::tearDown();
    }

    public function testRestorePipesLocalDumpIntoMysqlClient()
    {
        Process::fake();

        $backupPath = "{$this->backupDirectory}/custom.sql";
        File::put($backupPath, 'CREATE TABLE example (id int);');

        $this->artisan('db:restore', ['--backup' => $backupPath, '--connection' => 'mysql'])
            ->assertExitCode(0);

        Process::assertRanTimes(function ($process) {
            $command = $process->command;

            return $command[0] === 'mysql'
                && str_starts_with($command[1], '--defaults-extra-file=')
                && $command[2] === 'grafite'
                && str_starts_with(gettype($process->input), 'resource');
        }, 1);

        Process::assertRan(function ($process) {
            $credentialsFile = substr($process->command[1], strlen('--defaults-extra-file='));

            return ! file_exists($credentialsFile);
        });
    }

    public function testRestoreReturnsFailureWhenMysqlClientFails()
    {
        Process::fake(['*' => Process::result(errorOutput: 'ERROR 1045: Access denied', exitCode: 1)]);

        $backupPath = "{$this->backupDirectory}/custom.sql";
        File::put($backupPath, 'SELECT 1;');

        $this->artisan('db:restore', ['--backup' => $backupPath, '--connection' => 'mysql'])
            ->expectsOutput('ERROR 1045: Access denied')
            ->assertExitCode(1);
    }

    public function testRestoreStreamsMissingDumpFromBackupStorage()
    {
        Process::fake();
        Storage::fake('backup');
        Storage::disk('backup')->put('backups/db-backup.sql', 'CREATE TABLE remote (id int);');

        $this->artisan('db:restore', ['--connection' => 'mysql'])
            ->assertExitCode(0);

        $this->assertSame(
            'CREATE TABLE remote (id int);',
            File::get("{$this->backupDirectory}/db-backup.sql")
        );

        Process::assertRanTimes(fn ($process) => $process->command[0] === 'mysql', 1);
    }

    public function testRestoreFailsWhenDumpMissingEverywhere()
    {
        Process::fake();
        Storage::fake('backup');

        $this->artisan('db:restore', ['--connection' => 'mysql'])
            ->assertExitCode(1);

        Process::assertNothingRan();
    }

    public function testCredentialsFileEscapesValues()
    {
        $command = new class extends \Grafite\Database\Commands\DatabaseRestore {
            public function contents(array $config): string
            {
                return $this->credentialsFileContents($config);
            }
        };

        $contents = $command->contents(config('database.connections.mysql'));

        $this->assertStringContainsString("[client]", $contents);
        $this->assertStringContainsString("user = 'root'", $contents);
        $this->assertStringContainsString("password = 'se\\'cret'", $contents);
        $this->assertStringContainsString("host = '127.0.0.1'", $contents);
        $this->assertStringContainsString("port = '3306'", $contents);
    }
}
