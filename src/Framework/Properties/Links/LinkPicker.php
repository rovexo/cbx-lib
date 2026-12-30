<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

use KLink;
use Rovexo\CbxCore\Framework\Compat\OldNames;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Mvc\Model;

/**
 * The select that asks the server while somebody types (the setting `pickerSearch`), for links to large tables.
 */
class LinkPicker
{
    protected const THRESHOLD = 200;
    protected const LIMIT = 50;

    public function __construct(protected Database $database, protected LinkChoices $choices)
    {
    }

    /**
     * @param mixed $declared The setting `pickerSearch`
     * @param mixed $display The linked record's field that is searched where none is named
     * @return array{fields: list<mixed>, threshold: int, limit: int, minChars: int}|null Null for a link without one
     */
    public function getSettings(mixed $declared, mixed $display): ?array
    {
        if (!\is_array($declared) || $declared === []) {
            return null;
        }

        return [
            'fields' => isset($declared['fields']) ? \array_values((array) $declared['fields']) : [$display],
            'threshold' => $this->getNumber($declared, 'threshold', static::THRESHOLD),
            'limit' => \max(1, $this->getNumber($declared, 'limit', static::LIMIT)),
            'minChars' => \max(0, $this->getNumber($declared, 'minChars', 0)),
        ];
    }

    /**
     * @return bool Whether the linked table holds more records than a select should list
     */
    public function isTooLargeForAList(Link $link, int $threshold): bool
    {
        return (int) $this->database->getValue('SELECT COUNT(*) FROM `' . $link->target->getTableName() . '`') > $threshold;
    }

    /**
     * Where the select asks. The endpoint answers only for links that declare `pickerSearch`: it is no generic read.
     *
     * The model goes by its name from before the namespaces, the one place that still writes it: the name is a parameter
     * of an address, and a namespaced one has backslashes. Magento writes a route's parameters into the PATH of the
     * address (.../model/<name>/property/...), where a browser turns a backslash into a slash. The endpoint reads both
     * forms. A store's own model without an old name goes by its class.
     */
    public function getUrl(Model $model, string $propertyName): string
    {
        return (string) KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=search&model=' . OldNames::ofCore($model) . '&property=' . $propertyName . '&output_mode=view_only', false);
    }

    /**
     * What a typed term finds: by the linked model's own searchForPicker() where it has one (a statement with a LIMIT,
     * as a large table wants to be asked), else by the names of the records.
     *
     * @param list<mixed> $fields
     * @param callable(object): string $getLabel
     * @return array<array-key, object>
     */
    public function search(Link $link, string $term, int $limit, array $fields, callable $getLabel): array
    {
        if (\method_exists($link->target, 'searchForPicker')) {
            return \array_filter((array) $link->target->searchForPicker($term, $limit, $fields), '\is_object');
        }

        $found = \array_filter(
            $this->choices->getRecords($link) ?? [],
            static fn (object $record): bool => $term === '' || \mb_stripos($getLabel($record), $term) !== false
        );

        return \array_slice($found, 0, $limit);
    }

    /**
     * @param list<mixed> $fields
     * @return string What a record is called in the select: those of the fields that are filled in
     */
    public function joinFields(object $record, array $fields): string
    {
        $parts = [];

        foreach ($fields as $field) {
            $value = \is_string($field) ? ($record->{$field} ?? null) : null;
            $value = \is_scalar($value) ? \trim((string) $value) : '';

            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return \implode(' - ', $parts);
    }

    /**
     * @param array<array-key, mixed> $declared
     */
    protected function getNumber(array $declared, string $name, int $default): int
    {
        $value = $declared[$name] ?? $default;

        return \is_scalar($value) ? (int) $value : $default;
    }
}
