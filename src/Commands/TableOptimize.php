<?php

namespace Grafite\Database\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Grafite\Database\Commands\Concerns\ValidatesIdentifiers;

class TableOptimize extends Command
{
    use ValidatesIdentifiers;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:table-optimize {table}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Optimize a database table';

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
        $table = $this->argument('table');

        if (! $this->isValidIdentifier($table)) {
            return $this->rejectIdentifier('table name', $table);
        }

        $sql = "OPTIMIZE table `{$table}`";

        DB::unprepared($sql);

        $this->info("Table: $table has been optimized");

        return self::SUCCESS;
    }
}
