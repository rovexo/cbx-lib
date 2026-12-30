<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

/**
 * The records a link can point at, for the select of a form and the filter of a list.
 */
class LinkChoices
{
    /**
     * @return array<array-key, object>|null Null where the linked model does not have the method the definition names
     */
    public function getRecords(Link $link): ?array
    {
        if (!\method_exists($link->target, $link->method)) {
            return null;
        }

        return \array_filter((array) $link->target->{$link->method}(), '\is_object');
    }

    /**
     * @param iterable<object> $records
     * @param string $groupBy The records' field that names their group; '' for no groups
     * @return array<array-key, mixed> Key => name, or group => (key => name)
     */
    public function getOptions(Link $link, iterable $records, string $groupBy = ''): array
    {
        $options = [];
        $groups = [];

        foreach ($records as $record) {
            $key = $this->read($record, $link->key);
            $name = $record->{$link->display} ?? null;

            if ($groupBy === '') {
                $options[$key] = $name;
            } else {
                $groups[$this->read($record, $groupBy)][$key] = $name;
            }
        }

        return ($groupBy === '') ? $options : $groups;
    }

    /**
     * @param iterable<mixed> $options As a select takes them: groups are arrays, or objects with `options`
     */
    public function contain(iterable $options, string $value): bool
    {
        foreach ($options as $key => $option) {
            $group = \is_object($option) ? ($option->options ?? null) : $option;

            if (\is_iterable($group)) {
                if ($this->contain($group, $value)) {
                    return true;
                }
            } elseif (\is_scalar($key) && (string) $key === $value) {
                return true;
            }
        }

        return false;
    }

    protected function read(object $record, string $field): string
    {
        $value = $record->{$field} ?? null;

        return \is_scalar($value) ? (string) $value : '';
    }
}
