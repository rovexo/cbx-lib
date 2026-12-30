<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Definitions;

/**
 * The settings of a field's definition from before their present names: a store's definitions may still use them.
 */
class OldSettings
{
    protected const NAMES = ['listingwidth' => true, 'listing' => true, 'order' => true, 'search' => true, 'filter' => true, 'listinglink' => true, 'size' => true];

    /**
     * @param array<string, mixed> $definition
     * @param bool $isUpload Whether the field takes a file: `size` was the limit of an upload in kilobytes there, and
     *                       the length of a text everywhere else
     * @return array<string, mixed> The definition with the names of today; the old ones are gone
     */
    public function translate(array $definition, bool $isUpload): array
    {
        $old = \array_intersect_key($definition, static::NAMES);

        // Every field of every model passes here
        if ($old === []) {
            return $definition;
        }

        if (isset($definition['listingwidth'])) {
            $definition['listCellWidth'] = $definition['listingwidth'];
        }

        if (isset($definition['listing'])) {
            $definition['positionList'] = $definition['listing'];
        }

        // Any value of it, 0 too: it was the position among the columns a list is sorted by
        if (isset($definition['order'])) {
            $definition['canSortBy'] = true;
        }

        foreach (['search' => 'addSearchBox', 'filter' => 'addDropdownFilter'] as $name => $new) {
            if (isset($definition[$name]) && $definition[$name] != '0') {
                $definition[$new] = true;
            }
        }

        if (isset($definition['listinglink'])) {
            $definition['makeEditLink'] = (bool) $definition['listinglink'];
        }

        if (isset($definition['size'])) {
            $definition[$isUpload ? 'maxFileSizeKb' : 'maxLength'] = $definition['size'];
        }

        // One that is null stays, as it always did
        return \array_diff_key($definition, \array_filter($old, static fn (mixed $value): bool => $value !== null));
    }
}
