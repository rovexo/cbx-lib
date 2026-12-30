<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

/**
 * What a word counts for the built-in search, by the context of the field it is found in: Joomla's own figures, so
 * that both searches agree in spirit.
 */
class FieldWeights
{
    /** @var array<string, float> */
    public const BY_CONTEXT = [
        SearchFields::CONTEXT_TITLE => 1.7,
        SearchFields::CONTEXT_TEXT => 0.7,
        SearchFields::CONTEXT_META => 1.2,
        SearchFields::CONTEXT_PATH => 2.0,
        SearchFields::CONTEXT_MISC => 0.3,
    ];

    public function getOf(string $context): float
    {
        return static::BY_CONTEXT[$context] ?? 1.0;
    }
}
