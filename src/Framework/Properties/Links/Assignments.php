<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Reads and writes which records are assigned to a record (the multi-select fields).
 *
 * The statements belong together with the record that is being stored: the model has its transaction open.
 */
class Assignments
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<string|null> The ids assigned to the record; everything the table holds when it belongs to no record
     */
    public function getOf(AssignmentTable $table, int $recordId): array
    {
        $select = 'SELECT ' . $this->quote($table->otherColumn) . ' FROM ' . $this->quote($table->name);

        return $table->belongsToRecords()
            ? $this->database->getColumn($select . ' WHERE ' . $this->quote($table->ownColumn) . ' = :id', ['id' => $recordId])
            : $this->database->getColumn($select);
    }

    /**
     * Makes these the assignments of the record. What stays keeps its row, with its place and what else is in it.
     *
     * @param list<string> $values
     */
    public function replace(AssignmentTable $table, int $recordId, array $values): void
    {
        $values = array_values(array_unique($values));
        $present = $this->getOf($table, $recordId);
        $gone = array_values(array_diff(array_filter($present, 'is_string'), $values));

        if ($gone !== []) {
            $this->database->run(
                'DELETE FROM ' . $this->quote($table->name) . ' WHERE ' . $this->quote($table->otherColumn) . ' IN (:gone)'
                . ($table->belongsToRecords() ? ' AND ' . $this->quote($table->ownColumn) . ' = :id' : ''),
                ['gone' => $gone] + ($table->belongsToRecords() ? ['id' => $recordId] : [])
            );
        }

        foreach (array_diff($values, $present) as $value) {
            $this->add($table, $recordId, $value);
        }

        if ($table->isOrdered) {
            $this->placeNewOnes($table, $values);
        }
    }

    /**
     * Gives a copy of a record the same assignments, with everything else that is in their rows.
     *
     * @param list<string> $values
     */
    public function copy(AssignmentTable $table, int $fromId, int $toId, array $values): void
    {
        $rows = [];
        foreach ($this->database->getRows('SELECT * FROM ' . $this->quote($table->name) . ' WHERE ' . $this->quote($table->ownColumn) . ' = :id', ['id' => $fromId]) as $row) {
            $rows[(string) $row[$table->otherColumn]] = $row;
        }

        foreach (array_unique($values) as $value) {
            if (!isset($rows[$value])) {
                $this->add($table, $toId, $value);
                continue;
            }

            $row = [$table->ownColumn => $toId] + $rows[$value];

            // The copy gets a row of its own, or it would take over the original's
            if ($table->mayHaveRowId()) {
                unset($row['id']);
            }

            $this->insert($table, $row);
        }
    }

    public function deleteOf(AssignmentTable $table, int $recordId): void
    {
        $this->database->run('DELETE FROM ' . $this->quote($table->name) . ' WHERE ' . $this->quote($table->ownColumn) . ' = :id', ['id' => $recordId]);
    }

    protected function add(AssignmentTable $table, int $recordId, string $value): void
    {
        $this->insert(
            $table,
            ($table->belongsToRecords() ? [$table->ownColumn => $recordId] : [])
            + [$table->otherColumn => $value]
            + ($table->isOrdered ? ['ordering' => 0] : [])
        );
    }

    /**
     * @param array<string, scalar|null> $row
     */
    protected function insert(AssignmentTable $table, array $row): void
    {
        $columns = array_keys($row);

        $this->database->run(
            'INSERT INTO ' . $this->quote($table->name)
            . ' (' . implode(', ', array_map($this->quote(...), $columns)) . ')'
            . ' VALUES (:' . implode(', :', $columns) . ')',
            $row
        );
    }

    /**
     * A record that is new in a list goes to its end. A row without a place (0) is one that is new.
     *
     * @param list<string> $values
     */
    protected function placeNewOnes(AssignmentTable $table, array $values): void
    {
        [$name, $own, $other] = [$this->quote($table->name), $this->quote($table->ownColumn), $this->quote($table->otherColumn)];

        foreach ($values as $value) {
            $last = (int) $this->database->getValue("SELECT MAX(`ordering`) FROM $name WHERE $other = :value", ['value' => $value]);

            foreach ($this->database->getColumn("SELECT $own FROM $name WHERE `ordering` = 0 AND $other = :value", ['value' => $value]) as $recordId) {
                $this->database->run("UPDATE $name SET `ordering` = :place WHERE $other = :value AND $own = :id", ['place' => ++$last, 'value' => $value, 'id' => $recordId]);
            }
        }
    }

    protected function quote(string $name): string
    {
        return $this->database->quoteName($name);
    }
}
