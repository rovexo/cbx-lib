<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Stores a row of the journal's tables (conversations, turns, events) from loose values, by the rules these
 * rows were always written with: NULL is stored as NULL, every plain value as the text PHP makes of it (FALSE as
 * '', TRUE as '1'), and what is no plain value (a list, an object) is left out, so that the column takes its
 * default.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\JournalWriter`.
 */
class JournalWriter
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param string               $table   With the `#__` in front
     * @param array<string, mixed> $columns Column => value
     * @return int The new row's id
     */
    public function insert(string $table, array $columns): int
    {
        $names = [];
        $places = [];
        $values = [];

        foreach ($columns as $column => $value) {
            if ($value !== null && !\is_scalar($value)) {
                continue;
            }

            $names[] = $this->database->quoteName($column);
            $places[] = ':' . $column;
            $values[$column] = ($value === null) ? null : (string) $value;
        }

        return $this->database->insert(
            'INSERT INTO `' . $table . '` (' . \implode(', ', $names) . ') VALUES (' . \implode(', ', $places) . ')',
            $values
        );
    }
}
