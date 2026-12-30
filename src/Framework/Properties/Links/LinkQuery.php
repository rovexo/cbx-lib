<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Properties\Property;
use Rovexo\CbxCore\Framework\Properties\Types\JoinProperty;

/**
 * What a link adds to the statement that reads records: the linked table and the fields that come along - the linked
 * record's name, the additional fields and, where the link goes on, what the linked model's own links add in turn.
 *
 * getSelects(), getCasts() and getTexts() walk the same way: change them together.
 */
class LinkQuery
{
    /**
     * @param string $prefix What the names of the fields begin with
     * @param string $alias The link's own name on the record, where it is not the field's
     * @return array<array-key, string>
     * @throws Exception For a definition that names a field the linked model does not have
     */
    public function getSelects(Link $link, string $prefix = '', string $alias = ''): array
    {
        $properties = $link->getTargetProperties();
        $selects = [];

        if ($link->display !== '' && $link->hasTable()) {
            $display = $this->getRequired($link, $properties, 'propNameDisplay', $link->display);
            $selects[] = (array) $display->getSelectsForGetRecord('', $prefix . ($alias !== '' ? $alias : $link->field) . '_display_value');
        }

        foreach ($link->additional as $additional) {
            $property = $this->getAdditional($link, $properties, $additional['property']);

            if ($property !== null) {
                $selects[] = (array) $property->getSelectsForGetRecord($this->getPrefix($link, $prefix, $additional['alias']), $additional['alias']);
            }
        }

        foreach ($this->getFurtherLinks($link, $properties) as $property) {
            $selects[] = (array) $property->getSelectsForGetRecord($link->getPrefix($prefix));
        }

        return \array_merge([], ...$selects);
    }

    /**
     * The types of the fields getSelects() adds. The linked record's name is none of them: it stays a text, whatever
     * its column is.
     *
     * @return array<string, string> Name on the record => 'int' or 'float'
     */
    public function getCasts(Link $link, string $prefix = ''): array
    {
        $properties = $link->getTargetProperties();
        $casts = [];

        foreach ($link->additional as $additional) {
            if (isset($properties[$additional['property']])) {
                $casts[] = (array) $properties[$additional['property']]->getSelectCasts($this->getPrefix($link, $prefix, $additional['alias']), $additional['alias']);
            }
        }

        foreach ($this->getFurtherLinks($link, $properties) as $property) {
            $casts[] = (array) $property->getSelectCasts($link->getPrefix($prefix));
        }

        return \array_merge([], ...$casts);
    }

    /**
     * The translatable ones among the fields getSelects() adds.
     *
     * @param string $key The name of the field with the linked record's id, without the prefix
     * @return list<array{alias: string, key: string, langType: int}> The field with the text, the field with the linked
     *                                                                record's id, the kind of text
     */
    public function getTexts(Link $link, string $key, string $prefix = ''): array
    {
        $properties = $link->getTargetProperties();
        $texts = [];

        if ($link->display !== '' && $link->hasTable()) {
            $texts[] = $this->describeText($properties[$link->display] ?? null, $prefix . $link->field . '_display_value', $prefix . $key);
        }

        foreach ($link->additional as $additional) {
            $property = $properties[$additional['property']] ?? null;
            $alias = ($additional['alias'] !== '') ? $prefix . $additional['alias'] : $link->getPrefix($prefix) . $property?->getSelectAlias();
            $texts[] = $this->describeText($property, $alias, $prefix . $key);
        }

        foreach ($this->getFurtherLinks($link, $properties) as $property) {
            if ($property instanceof JoinProperty) {
                $texts[] = $property->getLinkedTexts($link->getPrefix($prefix));
            }
        }

        return \array_merge([], ...$texts);
    }

    /**
     * @param string $from The table (its name in the statement) and column that hold the linked record's key, quoted
     * @return array<string, string> Name of a table in the statement => its JOIN
     * @throws Exception For a definition that names a field the linked model does not have
     */
    public function getJoins(Link $link, string $from): array
    {
        $properties = $link->getTargetProperties();
        $joins = [];

        if ($link->hasTable()) {
            $alias = (string) $this->getRequired($link, $properties, 'propNameKey', $link->key)->getTableAlias();

            $joins[] = [$alias => 'LEFT JOIN `' . $link->target->getTableName() . '` AS `' . $alias . "`\n\t\t\t\t\tON `" . $alias . '`.`' . $link->key . '` = ' . $from];
            $joins[] = isset($properties[$link->display]) ? (array) $properties[$link->display]->getJoinsForGetRecord() : [];

            foreach ($link->additional as $additional) {
                $joins[] = (array) $this->getAdditional($link, $properties, $additional['property'])?->getJoinsForGetRecord();
            }
        }

        if ($link->goesOn) {
            foreach ($properties as $property) {
                $type = $property->getPropertyDefinition('type');

                if ($type == 'join' || ($type == 'multiselect' && $property->getPropertyDefinition('addDropdownFilter'))) {
                    $joins[] = (array) $property->getJoinsForGetRecord();
                }
            }
        }

        return \array_merge([], ...$joins);
    }

    /**
     * The links of the linked model that are followed as well.
     *
     * @param array<string, Property> $properties
     * @return array<string, Property>
     */
    protected function getFurtherLinks(Link $link, array $properties): array
    {
        if (!$link->goesOn) {
            return [];
        }

        return \array_filter($properties, static fn (Property $property): bool => $property->getPropertyDefinition('type') == 'join' && $property->getPropertyDefinition('parent'));
    }

    /**
     * @return string The prefix of an additional field: one with a name of its own does without the linked model's
     */
    protected function getPrefix(Link $link, string $prefix, string $alias): string
    {
        return ($alias !== '') ? $prefix : $link->getPrefix($prefix);
    }

    /**
     * @param array<string, Property> $properties
     * @throws Exception
     */
    protected function getRequired(Link $link, array $properties, string $setting, string $name): Property
    {
        return $properties[$name] ?? throw new Exception(
            'Property "' . $link->field . '" in "' . $link->owner . '" has a ' . $setting . ' def with value "' . $name . '", for model "' . $link->targetClass . '". Problem is that there is no such prop there.'
        );
    }

    /**
     * @param array<string, Property> $properties
     */
    protected function getAdditional(Link $link, array $properties, string $name): ?Property
    {
        if (!isset($properties[$name])) {
            KLog::log('Property: ' . $link->owner . ':' . $link->field . ' has joinAdditionalProps, but parent prop "' . $name . '", does not exist', 'error');
        }

        return $properties[$name] ?? null;
    }

    /**
     * @return list<array{alias: string, key: string, langType: int}> Empty for a field that is no translatable text
     */
    protected function describeText(?Property $property, string $alias, string $key): array
    {
        $langType = $property?->getPropertyDefinition('langType');

        if ($property?->getPropertyDefinition('type') != 'translatable' || !\is_numeric($langType) || (int) $langType === 0) {
            return [];
        }

        return [['alias' => $alias, 'key' => $key, 'langType' => (int) $langType]];
    }
}
