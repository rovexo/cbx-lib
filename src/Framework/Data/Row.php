<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Data;

/**
 * Reads the values of a database row, or of any loose record, with real types.
 *
 * The database gives every number as text and a missing column as nothing at all. Code that is
 * strict about types asks here for what it expects: `$row->float('rate')`. A value that is no
 * plain value (an array, an object) or is missing gives the default.
 */
class Row
{
    /**
     * @param array<array-key, mixed> $values
     */
    public function __construct(protected array $values)
    {
    }

    /**
     * @param object|array<array-key, mixed>|null $record A row as the database gives it
     * @return self|null Null for no row
     */
    public static function of(object|array|null $record): ?self
    {
        if ($record === null) {
            return null;
        }

        return new self(is_array($record) ? $record : get_object_vars($record));
    }

    /**
     * @param iterable<object|array<array-key, mixed>> $records
     * @return list<self>
     */
    public static function listOf(iterable $records): array
    {
        $rows = [];

        foreach ($records as $record) {
            $rows[] = new self(is_array($record) ? $record : get_object_vars($record));
        }

        return $rows;
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function int(string $name, int $default = 0): int
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (int) $value : $default;
    }

    public function float(string $name, float $default = 0.0): float
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (float) $value : $default;
    }

    public function string(string $name, string $default = ''): string
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function bool(string $name, bool $default = false): bool
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (bool) $value : $default;
    }

    public function intOrNull(string $name): ?int
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (int) $value : null;
    }

    public function floatOrNull(string $name): ?float
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (float) $value : null;
    }

    public function stringOrNull(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return mixed The value as it came
     */
    public function raw(string $name): mixed
    {
        return $this->values[$name] ?? null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }
}
