<?php

namespace Grafite\Database\Commands;

use Illuminate\Support\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Grafite\Database\Commands\Concerns\ValidatesIdentifiers;

class TableEmpty extends Command
{
    use ValidatesIdentifiers;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:table-empty {table}
        {--column=failed_at : Date column to compare against (should be indexed)}
        {--days= : Delete rows older than this many days instead of truncating}
        {--batch=1000 : Rows deleted per statement when --days is used}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Empty a table, or delete rows older than --days in bounded batches (index the --column for best performance).';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $table = $this->argument('table');
        $column = $this->option('column') ?? 'failed_at';
        $days = $this->option('days');
        $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (! $this->isValidIdentifier($table)) {
            return $this->rejectIdentifier('table name', $table);
        }

        if (! $this->isValidIdentifier($column)) {
            return $this->rejectIdentifier('column name', $column);
        }

        if ($batch === false) {
            $this->error('The --batch option must be an integer greater than 0.');

            return self::FAILURE;
        }

        if ($days === null) {
            DB::table($table)->truncate();

            $this->info("Emptied the table: {$table}.");

            return self::SUCCESS;
        }

        $days = filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($days === false) {
            $this->error('The --days option must be an integer of 0 or more.');

            return self::FAILURE;
        }

        $cutoff = Carbon::now()->subDays($days);
        $total = 0;

        do {
            $deleted = DB::table($table)
                ->where($column, '<=', $cutoff)
                ->orderBy($column)
                ->limit($batch)
                ->delete();

            $total += $deleted;
        } while ($deleted >= $batch);

        $this->info("Deleted {$total} rows older than {$days} days from {$table}.");

        return self::SUCCESS;
    }
}
