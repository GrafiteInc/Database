<?php

namespace Grafite\Database\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class DatabaseDownload extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:download {filename} {backup}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Download a db dump from longer term storage.';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $filename = $this->argument('filename');

        if (is_null(config('filesystems.disks.backup'))) {
            $this->error('You need to create a backup filesystem to download from.');

            return self::FAILURE;
        }

        $backupStoragePath = config('backup.path', base_path('database/backups'));

        File::ensureDirectoryExists($backupStoragePath);

        if (! static::streamFromBackupDisk("backups/{$filename}", "{$backupStoragePath}/{$filename}")) {
            $this->error("Unable to download backups/{$filename} from backup storage.");

            return self::FAILURE;
        }

        $this->info('Your db dump has been downloaded.');

        return self::SUCCESS;
    }

    /**
     * Stream a file from the backup disk to a local path without
     * loading its contents into memory.
     */
    public static function streamFromBackupDisk(string $remotePath, string $localPath): bool
    {
        $input = Storage::disk('backup')->readStream($remotePath);

        if (! is_resource($input)) {
            return false;
        }

        $output = fopen($localPath, 'w');

        try {
            return $output !== false && stream_copy_to_stream($input, $output) !== false;
        } finally {
            fclose($input);

            if (is_resource($output)) {
                fclose($output);
            }
        }
    }
}
