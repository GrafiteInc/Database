<?php

namespace Grafite\Database\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Grafite\Database\Commands\Concerns\ValidatesIdentifiers;

class TableStart extends Command
{
    use ValidatesIdentifiers;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:table-start {table}
        {--number= : The next AUTO_INCREMENT value (a positive integer; random when omitted)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the increment of a table.';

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
        $number = $this->option('number');

        if (! $this->isValidIdentifier($table)) {
            return $this->rejectIdentifier('table name', $table);
        }

        if (is_null($number)) {
            $number = random_int(999, 99999);
        } else {
            $number = filter_var($number, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($number === false) {
                $this->error('The --number option must be an integer greater than 0.');

                return self::FAILURE;
            }
        }

        // DDL cannot bind values: $table is a validated identifier and $number a validated int.
        $sql = "ALTER TABLE `{$table}` AUTO_INCREMENT = {$number};";

        DB::unprepared($sql);

        $this->info("Set increment of: {$table} to {$number}.");

        return self::SUCCESS;
    }
}
