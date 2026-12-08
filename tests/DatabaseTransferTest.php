<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class DatabaseTransferTest extends TestCase
{
    protected string $backupDirectory;

    public function setUp(): void
    {
        parent::setUp();

        $this->backupDirectory = sys_get_temp_dir().'/grafite-db-transfer-test-'.uniqid();
        File::ensureDirectoryExists($this->backupDirectory);

        config([
            'backup.path' => $this->backupDirectory,
            'filesystems.disks.backup' => ['driver' => 'local', 'root' => $this->backupDirectory.'/disk'],
        ]);

        Storage::fake('backup');
    }

    public function tearDown(): void
    {
        File::deleteDirectory($this->backupDirectory);

        parent::tearDown();
    }

    public function testUploadStreamsDumpToBackupDisk()
    {
        $backupPath = "{$this->backupDirectory}/db-backup.sql";
        File::put($backupPath, 'CREATE TABLE example (id int);');

        $this->artisan('db:upload', ['filename' => 'nightly', 'backup' => $backupPath])
            ->assertExitCode(0);

        Storage::disk('backup')->assertExists('backups/nightly.sql');
        $this->assertSame('CREATE TABLE example (id int);', Storage::disk('backup')->get('backups/nightly.sql'));
    }

    public function testUploadFailsWhenLocalDumpMissing()
    {
        $this->artisan('db:upload', ['filename' => 'nightly', 'backup' => "{$this->backupDirectory}/missing.sql"])
            ->assertExitCode(1);

        Storage::disk('backup')->assertMissing('backups/nightly.sql');
    }

    public function testDownloadStreamsDumpFromBackupDisk()
    {
        Storage::disk('backup')->put('backups/nightly.sql', 'CREATE TABLE remote (id int);');

        $this->artisan('db:download', ['filename' => 'nightly.sql', 'backup' => 'unused'])
            ->assertExitCode(0);

        $this->assertSame('CREATE TABLE remote (id int);', File::get("{$this->backupDirectory}/nightly.sql"));
    }

    public function testDownloadFailsWhenRemoteDumpMissing()
    {
        $this->artisan('db:download', ['filename' => 'missing.sql', 'backup' => 'unused'])
            ->assertExitCode(1);

        $this->assertFalse(File::exists("{$this->backupDirectory}/missing.sql"));
    }
}
