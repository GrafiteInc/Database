<?php

class TestCase extends Orchestra\Testbench\TestCase
{
    protected $app;

    protected function getEnvironmentSetUp($app)
    {
        $app->make('Illuminate\Contracts\Http\Kernel');
    }

    protected function getPackageProviders($app)
    {
        return [
            \Grafite\Database\GrafiteDatabaseProvider::class,
        ];
    }

    public function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();
    }

    /**
     * Names that must never reach a SQL statement: quote breakouts, statement
     * separators, comments, whitespace, expressions, qualified names, and
     * values that are empty, start with a digit, or are too long.
     */
    public static function invalidIdentifiers(): array
    {
        return [
            'backtick breakout' => ['tester`; DROP DATABASE x; --'],
            'semicolon' => ['tester; DROP TABLE x'],
            'whitespace' => ['test er'],
            'line comment' => ['tester -- x'],
            'block comment' => ['tester/*x*/'],
            'hash comment' => ['tester#'],
            'expression' => ['tester OR 1=1'],
            'alias' => ['logs as x'],
            'qualified' => ['db.logs'],
            'parenthesis' => ['id) or (1=1'],
            'leading digit' => ['1tester'],
            'hyphen' => ['my-app'],
            'empty' => [''],
            'trailing newline' => ["tester\n"],
            'too long' => [str_repeat('a', 65)],
        ];
    }
}
