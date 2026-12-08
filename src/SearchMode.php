<?php

namespace Grafite\Database;

use InvalidArgumentException;

enum SearchMode: string
{
    /**
     * LIKE '%term%': matches anywhere, but cannot use a B-tree index.
     * A fallback for small tables.
     */
    case Contains = 'contains';

    /**
     * LIKE 'term%': matches the start of the value and can range-scan an index.
     */
    case Prefix = 'prefix';

    /**
     * MATCH ... AGAINST: needs a FULLTEXT index on the searched columns.
     */
    case FullText = 'fulltext';

    /**
     * The escape character used in the LIKE clause. It is not a backslash,
     * because backslashes are treated differently across engines and SQL modes.
     */
    public const ESCAPE = '!';

    public static function resolve(SearchMode|string $mode): self
    {
        if ($mode instanceof self) {
            return $mode;
        }

        return self::tryFrom(strtolower($mode)) ?? throw new InvalidArgumentException(
            'Unknown whereLike search mode [' . $mode . ']; expected one of: '
            . implode(', ', array_column(self::cases(), 'value')) . '.'
        );
    }

    public function usesLike(): bool
    {
        return $this !== self::FullText;
    }

    /**
     * Build the LIKE pattern for a term, escaping its wildcards so the input
     * matches literally.
     */
    public function pattern(string $term): string
    {
        $escaped = str_replace(
            [self::ESCAPE, '%', '_'],
            [self::ESCAPE . self::ESCAPE, self::ESCAPE . '%', self::ESCAPE . '_'],
            $term
        );

        return match ($this) {
            self::Prefix => $escaped . '%',
            default => '%' . $escaped . '%',
        };
    }
}
