<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

/**
 * The catalog search every platform has: it scores the products' search documents itself.
 *
 * It reads what a host's index is fed (SearchDocuments), so a store's own fields and searchable properties are found
 * here too, with their context and boost.
 *
 * Each word found in a field adds the field's weight (FieldWeights). Words of four letters or more match inside others
 * ("bench" finds the workbench), which an assistant's paraphrases need; shorter ones match as whole words only, or "in"
 * would match half of the descriptions.
 *
 * Assistants send phrases ("a table in oak for the kitchen"), and no language's filler words are known here. So a word
 * counts less the more products it is found in: one that every product has adds almost nothing.
 *
 * The time grows with the catalog, and the texts are kept (SearchTexts). A host with a real index registers its own
 * SearchProvider.
 */
class BuiltInSearch implements SearchProvider
{
    public const NAME = 'builtin';

    /** Words shorter than this match as whole words only */
    public const LENGTH_TO_MATCH_INSIDE = 4;

    public function __construct(protected SearchWords $words, protected SearchTexts $texts)
    {
    }

    public function getName(): string
    {
        return static::NAME;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * @param string $query
     * @param string $languageTag
     * @param int $limit
     * @return list<array{productId: int, score: float}>
     */
    public function search($query, $languageTag, $limit): array
    {
        $words = $this->words->getOf((string) $query);

        if ($words === []) {
            return [];
        }

        $texts = $this->texts->getOfLanguage((string) $languageTag);
        $scores = [];

        foreach ($words as $word) {
            $found = $this->scoreWord($word, $texts);

            if ($found === []) {
                continue;
            }

            // A word that every product has still counts once, a rare one several times
            $rarity = 1 + \log(\count($texts) / \count($found));

            foreach ($found as $productId => $score) {
                $scores[$productId] = ($scores[$productId] ?? 0) + $score * $rarity;
            }
        }

        \arsort($scores);

        $hits = [];

        foreach (\array_slice($scores, 0, \max(1, (int) $limit), true) as $productId => $score) {
            $hits[] = ['productId' => $productId, 'score' => \round($score, 2)];
        }

        return $hits;
    }

    /**
     * @param array<int, list<array{text: string, weight: float}>> $texts By product
     * @return array<int, float> The products the word is found in, with the weight it earns in each
     */
    protected function scoreWord(string $word, array $texts): array
    {
        $pattern = (\mb_strlen($word, 'UTF-8') < static::LENGTH_TO_MATCH_INSIDE) ? '/(?<![\p{L}\p{N}])' . \preg_quote($word, '/') . '(?![\p{L}\p{N}])/u' : null;
        $scores = [];

        foreach ($texts as $productId => $fields) {
            $score = 0.0;

            foreach ($fields as $field) {
                if ($pattern !== null ? \preg_match($pattern, $field['text']) === 1 : \mb_strpos($field['text'], $word) !== false) {
                    $score += $field['weight'];
                }
            }

            if ($score > 0) {
                $scores[$productId] = $score;
            }
        }

        return $scores;
    }
}
