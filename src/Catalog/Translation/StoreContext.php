<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What a translator is told about the shop as a whole, once and not with every text: what the store says about itself,
 * what it sells, and how its own people write in the language.
 *
 * Event: onConfigboxGetTranslationContext(&$lines, $plan), for what a store knows better (its trade, a style guide).
 */
class StoreContext
{
    protected const TITLE_OF_PRODUCT = 1;
    protected const TITLE_OF_LIST = 20;

    protected const MOST_PRODUCTS = 12;
    protected const MOST_LISTS = 8;
    protected const MOST_EXAMPLES = 10;

    public function __construct(protected Database $database, protected TranslationRecords $records, protected TranslationQueue $queue)
    {
    }

    /**
     * @return list<string> A line each, '' never
     */
    public function getLines(TranslationPlan $plan): array
    {
        $lines = [];

        if (\trim($plan->about) !== '') {
            $lines[] = 'The shop about itself: ' . \trim($plan->about);
        }

        $sells = \array_filter([
            'lists' => $this->getTitles(self::TITLE_OF_LIST, '#__cbx_lists', $plan->from, static::MOST_LISTS),
            'products' => $this->getTitles(self::TITLE_OF_PRODUCT, '#__cbx_products', $plan->from, static::MOST_PRODUCTS),
        ]);

        foreach ($sells as $what => $titles) {
            $lines[] = 'Some of its ' . (($what === 'lists') ? 'product lists' : 'products') . ': ' . \implode(', ', $titles) . '.';
        }

        $examples = $this->records->findWrittenByPeople(\array_keys($this->queue->getFields($plan)), $plan->from, $plan->to, static::MOST_EXAMPLES);

        if ($examples !== []) {
            $lines[] = 'Written or corrected by the shop itself. Follow its terms and its style: '
                . \implode('; ', \array_map(static fn (array $example): string => '"' . $example['source'] . '" = "' . $example['text'] . '"', $examples));
        }

        KenedoObserver::triggerEvent('onConfigboxGetTranslationContext', [&$lines, $plan]);

        return \array_values(\array_filter(\array_map('strval', (array) $lines), static fn (string $line): bool => \trim($line) !== ''));
    }

    /**
     * @return list<string> Of records customers see
     */
    protected function getTitles(int $type, string $table, string $languageTag, int $limit): array
    {
        $rows = $this->database->getRows(
            'SELECT DISTINCT s.`text` FROM `#__cbx_strings` AS s INNER JOIN `' . $table . "` AS r ON r.`id` = s.`key` AND r.`published` = '1'
            WHERE s.`type` = :type AND s.`language_tag` = :tag AND s.`text` <> '' ORDER BY s.`text` LIMIT " . $limit,
            ['type' => $type, 'tag' => $languageTag]
        );

        return \array_map(static fn (array $row): string => (string) $row['text'], $rows);
    }
}
