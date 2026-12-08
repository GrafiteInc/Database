<?php

namespace Grafite\Database\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use Grafite\Database\Commands\Concerns\ValidatesIdentifiers;

class DatabaseCreate extends Command
{
    use ValidatesIdentifiers;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:create {name}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an empty database';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $name = $this->argument('name');
        $charset = config('database.connections.mysql.charset', 'utf8mb4');

        if (! $this->isValidIdentifier($name)) {
            return $this->rejectIdentifier('database name', $name);
        }

        if (! is_string($charset) || preg_match('/\A[A-Za-z0-9_]+\z/', $charset) !== 1) {
            $this->error("Invalid charset [{$charset}] in database.connections.mysql.charset.");

            return self::FAILURE;
        }

        $connection = config('database.default');
        $db = "database.connections.{$connection}.database";

        Config::set($db, null);

        // Both values are validated above, so neither can contain a backtick.
        $sql = "CREATE DATABASE `{$name}` DEFAULT CHARACTER SET = `{$charset}`";

        DB::unprepared($sql);

        $this->info('Created database: '.$name);

        return self::SUCCESS;
    }
}
