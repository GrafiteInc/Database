<?php

namespace Grafite\Database\Commands\Concerns;

trait ValidatesIdentifiers
{
    /**
     * Whether the value is a plain SQL identifier: a letter or underscore
     * followed by letters, digits or underscores, at most 64 characters.
     * Anything else (backticks, whitespace, dots, comments, operators) is
     * refused before it can reach a statement.
     */
    protected function isValidIdentifier(?string $value): bool
    {
        return is_string($value)
            && strlen($value) <= 64
            && preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $value) === 1;
    }

    /**
     * Report an invalid identifier and return the failure exit code.
     */
    protected function rejectIdentifier(string $label, ?string $value): int
    {
        $this->error("Invalid {$label} [{$value}]. Use letters, numbers and underscores only, starting with a letter or underscore.");

        return self::FAILURE;
    }
}
