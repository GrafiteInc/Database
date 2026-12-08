<?php

namespace Grafite\Database\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class DatabaseUpload extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:upload {filename} {backup}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Upload a db dump to a longer term storage.';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $backupPath = $this->argument('backup');
        $filename = $this->argument('filename');

        if (is_null(config('filesystems.disks.backup'))) {
            $this->error('You need to create a backup filesystem to upload to.');

            return self::FAILURE;
        }

        if (! File::exists($backupPath)) {
            $this->error("No backup file found at {$backupPath}.");

            return self::FAILURE;
        }

        $stream = fopen($backupPath, 'r');

        try {
            $uploaded = Storage::disk('backup')->writeStream(
                "backups/{$filename}.sql",
                $stream,
                ['visibility' => 'private']
            );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($uploaded === false) {
            $this->error('Unable to upload your db dump.');

            return self::FAILURE;
        }

        $this->info('Your db dump has been uploaded.');

        return self::SUCCESS;
    }
}
