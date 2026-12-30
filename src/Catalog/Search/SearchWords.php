<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Takes a query apart.
 */
class SearchWords
{
    /**
     * The query's words in lower case, each once. A single character is dropped: a stray "a" would match most of the
     * catalog and drown the words that mean something. Two characters (sizes, codes) stay.
     *
     * @return list<string>
     */
    #[LegacyName('ConfigboxCatalogSearchBuiltinProvider::getWords')]
    public function getOf(string $query): array
    {
        $words = \preg_split('/[^\p{L}\p{N}]+/u', \mb_strtolower($query, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);

        if (!\is_array($words)) {
            return [];
        }

        return \array_values(\array_unique(\array_filter($words, static fn (string $word): bool => \mb_strlen($word, 'UTF-8') > 1)));
    }
}
