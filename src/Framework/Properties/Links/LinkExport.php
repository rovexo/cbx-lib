<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Links;

use Throwable;

/**
 * What a package says about a linked record that is not in the package itself: the other installation finds its own
 * record of that name (a tax class "Standard 19%" has another id there).
 */
class LinkExport
{
    /**
     * @param array<array-key, mixed> $definition Of the field
     * @param mixed                $carried    The name that came along with the record; null where it was read without
     *
     * @return array<string, mixed>|null null where the field links to nothing
     */
    public function describe(Link $link, array $definition, mixed $value, mixed $carried): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        return [
            'model' => $definition['modelClass'] ?? null,
            // A pseudo join has its options from a method, which differs per field: whether a template or a connector
            // is there on the other side cannot be checked without it
            'modelMethod' => $definition['modelMethod'] ?? null,
            'id' => $value,
            // What is stored, which is not what is shown: a template is stored as `default` and shown as "Default"
            'keyField' => $definition['propNameKey'] ?? null,
            'displayKey' => $definition['propNameDisplay'] ?? null,
            'displayValue' => $this->findName($link, $definition, $value, $carried),
            // It stores the key of an option (a folder's name) and no id: the same text means the same thing there
            'isPseudo' => !empty($definition['isPseudoJoin']),
            'required' => !empty($definition['required']),
        ];
    }

    /**
     * A record that was read on its own does not carry the names of its linked records. The other installation finds
     * the record by this name and by nothing else, so it is looked up then: one short query, for the few links that
     * leave a package.
     *
     * @param array<array-key, mixed> $definition
     */
    protected function findName(Link $link, array $definition, mixed $value, mixed $carried): mixed
    {
        if (($carried !== null && $carried !== '') || empty($definition['propNameDisplay']) || !empty($definition['isPseudoJoin'])) {
            return $carried;
        }

        // Through the model and not from the column: a translatable name is no column of the table
        try {
            $record = ($link->hasTable() && \is_scalar($value)) ? $link->target->getRecord((int) $value) : null;
        } catch (Throwable) {
            return $carried;
        }

        return $record->{$link->display} ?? $carried;
    }
}
