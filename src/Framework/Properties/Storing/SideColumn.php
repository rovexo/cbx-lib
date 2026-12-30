<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * The column with a field's value, mostly one that is not in the model's own table: what a definition with
 * `storeExternally` says.
 */
class SideColumn
{
    /**
     * @param string $table With `#__` for the prefix
     * @param string $key The column that names the record the value belongs to
     */
    public function __construct(
        public readonly string $table,
        public readonly string $key,
        public readonly string $column
    ) {
    }

    /**
     * @param array<string, mixed> $definition
     */
    public static function of(array $definition, string $column): self
    {
        return new self(self::text($definition, 'foreignTableName'), self::text($definition, 'foreignTableKey'), $column);
    }

    /**
     * Where a field's own column is: beside the model's table, or in it.
     */
    public static function ofProperty(Property $property, Model $model): self
    {
        $column = (string) $property->propertyName;

        return $property->getPropertyDefinition('storeExternally')
            ? new self(self::scalar($property->getPropertyDefinition('foreignTableName')), self::scalar($property->getPropertyDefinition('foreignTableKey')), $column)
            : new self((string) $model->getTableName(), (string) $model->getTableKey(), $column);
    }

    /**
     * @param array<string, mixed> $definition
     */
    protected static function text(array $definition, string $name): string
    {
        return self::scalar($definition[$name] ?? '');
    }

    protected static function scalar(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
