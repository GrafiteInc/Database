<?php

namespace Grafite\Database\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class DatabaseRestore extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:restore {--backup=} {--connection=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restore a dump file for the database.';

    /**
     * Execute the console command.
     *
     * The dump is streamed into the mysql client, so it is never
     * loaded into PHP memory regardless of its size.
     *
     * @return int
     */
    public function handle()
    {
        $connection = $this->option('connection') ?? config('database.default');
        $config = config("database.connections.{$connection}");

        if (! is_array($config)) {
            $this->error("Database connection [{$connection}] is not configured.");

            return self::FAILURE;
        }

        $backupPath = $this->option('backup');

        if (is_null($backupPath)) {
            $backupStoragePath = config('backup.path', base_path('database/backups'));
            $backupName = config('backup.filename', 'db-backup');

            $backupPath = "{$backupStoragePath}/{$backupName}.sql";
        }

        if (! File::exists($backupPath)) {
            $this->info('No local backup found. Downloading from backup storage...');

            $remotePath = 'backups/'.basename($backupPath);

            File::ensureDirectoryExists(dirname($backupPath));

            if (! DatabaseDownload::streamFromBackupDisk($remotePath, $backupPath)) {
                $this->error("Unable to download {$remotePath} from backup storage.");

                return self::FAILURE;
            }
        }

        $this->info('Starting Database restore');

        $credentialsFile = tempnam(sys_get_temp_dir(), 'grafite-db-restore-');
        $input = null;

        try {
            chmod($credentialsFile, 0600);
            file_put_contents($credentialsFile, $this->credentialsFileContents($config));

            $input = fopen($backupPath, 'r');

            $result = Process::forever()
                ->input($input)
                ->run($this->restoreCommand($config, $credentialsFile));
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }

            if (is_string($credentialsFile) && file_exists($credentialsFile)) {
                unlink($credentialsFile);
            }
        }

        if ($result->failed()) {
            $this->error('Database restore failed.');
            $this->error(trim($result->errorOutput()));

            return self::FAILURE;
        }

        $this->info('Completed');

        return self::SUCCESS;
    }

    /**
     * Build the mysql client command used to apply the dump.
     */
    protected function restoreCommand(array $config, string $credentialsFile): array
    {
        return [
            'mysql',
            "--defaults-extra-file={$credentialsFile}",
            $config['database'] ?? '',
        ];
    }

    /**
     * Build a mysql option file so credentials never appear in the
     * process list.
     */
    protected function credentialsFileContents(array $config): string
    {
        $values = [
            'user' => $config['username'] ?? '',
            'password' => $config['password'] ?? '',
        ];

        if (! empty($config['unix_socket'])) {
            $values['socket'] = $config['unix_socket'];
        } else {
            $host = $config['host'] ?? '127.0.0.1';
            $values['host'] = is_array($host) ? reset($host) : $host;
            $values['port'] = $config['port'] ?? 3306;
        }

        $lines = ['[client]'];

        foreach ($values as $key => $value) {
            $value = str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $value);
            $lines[] = "{$key} = '{$value}'";
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }
}
