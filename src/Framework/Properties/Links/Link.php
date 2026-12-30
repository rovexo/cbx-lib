<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * A field that points at a record of another model, as its definition says it: which model, which of its fields is
 * stored, which one names the record to people, and how much of the linked record comes along when records are read.
 */
class Link
{
    /**
     * @param string $method The method of the linked model that gives the records to choose from
     * @param string $key The field of the linked record that is stored
     * @param string $display The field that names the linked record
     * @param list<array{property: string, alias: string}> $additional More fields of the linked record that are read
     *                                                                 along; `alias` is their name on the record, or ''
     * @param bool $goesOn Whether the linked record's own links are followed too (the setting `parent`)
     */
    public function __construct(
        public readonly string $field,
        public readonly string $owner,
        public readonly Model $target,
        public readonly string $targetClass,
        public readonly string $method,
        public readonly string $key,
        public readonly string $display,
        public readonly array $additional = [],
        public readonly bool $goesOn = false
    ) {
    }

    /**
     * @param Model $model The model the field belongs to: the linked records are read in its language
     */
    public static function of(Property $property, Model $model): self
    {
        $class = self::text($property, 'modelClass');
        $target = Model::getModel($class);
        $target->languageTag = $model->languageTag;

        return new self(
            (string) $property->propertyName,
            (string) $model->getModelName(),
            $target,
            $class,
            self::text($property, 'modelMethod'),
            self::text($property, 'propNameKey'),
            self::text($property, 'propNameDisplay'),
            self::getAdditional($property->getPropertyDefinition('joinAdditionalProps')),
            $property->getPropertyDefinition('parent', 0) == 1
        );
    }

    /**
     * The link alone: nothing of the linked record comes along but its name.
     */
    public function withNameOnly(): self
    {
        return new self($this->field, $this->owner, $this->target, $this->targetClass, $this->method, $this->key, $this->display);
    }

    /**
     * @return array<string, Property> The fields of the linked model by their names, a store's own among them
     */
    public function getTargetProperties(): array
    {
        $properties = [];

        foreach ($this->target->getProperties() as $name => $property) {
            $properties[(string) $name] = $property;
        }

        return $properties;
    }

    /**
     * @return bool False for a model that keeps its records elsewhere (a folder, a list in the code)
     */
    public function hasTable(): bool
    {
        return (string) $this->target->getTableName() !== '';
    }

    /**
     * What the names of the linked record's fields begin with on the record that is read.
     */
    public function getPrefix(string $prefix): string
    {
        return $prefix . 'joinedby_' . $this->field . '_to_' . $this->target->getModelName() . '_';
    }

    protected static function text(Property $property, string $setting): string
    {
        $value = $property->getPropertyDefinition($setting);

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return list<array{property: string, alias: string}>
     */
    protected static function getAdditional(mixed $declared): array
    {
        $additional = [];

        foreach (\is_array($declared) ? $declared : [] as $one) {
            $name = \is_array($one) ? ($one['propertyName'] ?? null) : null;
            $alias = \is_array($one) ? ($one['selectAliasOverride'] ?? null) : null;

            if (\is_string($name)) {
                $additional[] = ['property' => $name, 'alias' => \is_string($alias) ? $alias : ''];
            }
        }

        return $additional;
    }
}
