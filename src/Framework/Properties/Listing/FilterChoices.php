<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Listing;

use KText;

/**
 * The choices of a list's dropdown filter, from the records the list can show: each value once.
 */
class FilterChoices
{
    /** Types with a flag: their values read as yes and no */
    protected const FLAGS = ['boolean', 'published', 'checkbox'];

    /** Types with a fixed set of values, whose labels are in the definition */
    protected const SETS = ['radio', 'dropdown'];

    /**
     * @param iterable<object> $records
     * @param string $type The field's
     * @param string $fieldName As the records have it
     * @param string $tableKey The column with a record's id
     * @param array<array-key, mixed> $labels Of a fixed set: value => label
     * @param string $groupBy A field of the records, for groups in the dropdown; '' for none
     * @return array<array-key, mixed> What the filter sends => label, or group => the same
     */
    public function collect(iterable $records, string $type, string $fieldName, string $tableKey, array $labels, string $groupBy = ''): array
    {
        $groups = [];

        foreach ($records as $record) {
            $label = $this->getLabel($record, $type, $fieldName, $labels);
            // A text is searched for as it is, anything else goes by the record's id
            $key = ($type === 'string') ? $label : $this->read($record, $tableKey);
            $group = ($groupBy === '') ? '' : $this->read($record, $groupBy);

            if (!\in_array($label, $groups[$group] ?? [])) {
                $groups[$group][$key] = $label;
            }
        }

        return ($groupBy === '') ? ($groups[''] ?? []) : $groups;
    }

    /**
     * @param array<array-key, mixed> $labels
     */
    protected function getLabel(object $record, string $type, string $fieldName, array $labels): string
    {
        if ($type === 'join') {
            return $this->read($record, $fieldName . '_display_value');
        }

        $value = $this->read($record, $fieldName);

        if (\in_array($type, static::FLAGS, true)) {
            return (string) ($value ? KText::_('CBYES') : KText::_('CBNO'));
        }

        if (\in_array($type, static::SETS, true)) {
            $label = $labels[$value] ?? '';

            return \is_scalar($label) ? (string) $label : '';
        }

        return $value;
    }

    protected function read(object $record, string $name): string
    {
        $value = $record->$name ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }
}
