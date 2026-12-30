<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Shared;

use PDO;
use PDOStatement;
use ReflectionClass;

/**
 * The rows a statement on a PDO connection found, with what CBX uses of mysqli_result.
 */
class PdoResult
{
    public int $num_rows;

    /** @var list<array<array-key, mixed>>|null null: still with the statement */
    protected ?array $rows = null;

    /** Whether $rows have the names of their columns */
    protected bool $areNamed = false;

    protected int $next = 0;

    public function __construct(protected PdoLink $link, protected ?PDOStatement $statement, protected bool $asText)
    {
        $this->num_rows = $statement?->rowCount() ?? 0;
    }

    /**
     * @return list<mixed>|null null after the last row
     */
    public function fetch_row(): ?array
    {
        // By number, because two columns may have the same name
        $row = $this->getNext(false);

        return ($row === null) ? null : \array_values($row);
    }

    /**
     * @return array<array-key, mixed>|null null after the last row
     */
    public function fetch_assoc(): ?array
    {
        $row = $this->getNext(true);

        return ($row === null || $this->areNamed) ? $row : \array_combine($this->getNames(), $row);
    }

    /**
     * The row's values are there when the constructor runs, as with mysqli.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T|null null after the last row
     */
    public function fetch_object(string $class): ?object
    {
        $row = $this->fetch_assoc();

        if ($row === null) {
            return null;
        }

        $reflection = new ReflectionClass($class);
        $object = $reflection->newInstanceWithoutConstructor();

        foreach ($row as $name => $value) {
            $object->{$name} = $value;
        }

        $reflection->getConstructor()?->invoke($object);

        return $object;
    }

    public function free(): void
    {
        $this->rows = [];
        $this->statement = null;
    }

    /**
     * Takes the rows that are still with the statement, which is about to run again.
     */
    public function fetchAll(): void
    {
        $this->load(false);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    protected function getNext(bool $named): ?array
    {
        $row = $this->load($named)[$this->next] ?? null;
        $this->next++;

        return $row;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    protected function load(bool $named): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $statement = $this->statement;
        $this->areNamed = $named;

        /** @var list<array<array-key, mixed>> $rows */
        $rows = ($statement === null) ? [] : $this->link->withSettings(
            $this->asText,
            static fn (): array => $statement->fetchAll($named ? PDO::FETCH_ASSOC : PDO::FETCH_NUM)
        );

        return $this->rows = $rows;
    }

    /**
     * @return list<string>
     */
    protected function getNames(): array
    {
        $names = [];

        for ($column = 0, $count = $this->statement?->columnCount() ?? 0; $column < $count; $column++) {
            $meta = $this->statement?->getColumnMeta($column);
            $names[] = \is_array($meta) ? $meta['name'] : (string) $column;
        }

        return $names;
    }
}
