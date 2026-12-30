<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Review;

use KText;
use Rovexo\CbxCore\Catalog\Translation\TextPlaces;
use Rovexo\CbxCore\Catalog\Translation\TranslatableField;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationQueue;
use Rovexo\CbxCore\Catalog\Translation\TranslationRecords;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The texts of a language for a person who checks them: the list in the back office, and what is on a page of the shop.
 */
class ReviewList
{
    protected const OTHER_LANGUAGES = 2;

    /** Model => the element of the shop's pages that shows its record, before the record's id */
    protected const ELEMENTS = ['questions' => 'question-', 'answers' => 'answer-', 'products' => 'cb-product-'];

    public function __construct(
        protected Database $database,
        protected TranslationQueue $queue,
        protected TranslationRecords $records,
        protected TextPlaces $places
    ) {
    }

    /**
     * @param string $which  TranslationRecords::LIST_…
     * @param string $group  One of the plan's groups, '' for all
     * @param int    $productId 0 for all
     * @return array{total: int, texts: list<ReviewText>}
     */
    public function find(TranslationPlan $plan, string $which, string $group, int $productId, string $search, int $limit, int $offset): array
    {
        $keysOf = ($productId === 0) ? null : fn (TranslatableField $field): array => $this->places->getKeysOfProduct($field, $productId) ?? [];

        return $this->collect($plan, $which, $group, $keysOf, $search, $limit, $offset);
    }

    /**
     * @param int $pageId 0 for a product without a configurator page, or for all of its pages
     * @return list<ReviewText> Those of the product, the page, its questions and answers
     */
    public function getOfPage(TranslationPlan $plan, int $productId, int $pageId): array
    {
        return $this->collect($plan, TranslationRecords::LIST_ALL, '', fn (TranslatableField $field): array => $this->places->getKeysOfProduct($field, $productId, $pageId) ?? [], '', 2000, 0)['texts'];
    }

    /**
     * @return list<ReviewText> The product list itself, and its products
     */
    public function getOfProductList(TranslationPlan $plan, int $listId): array
    {
        $productIds = \array_map('intval', $this->database->getColumn('SELECT `product_id` FROM `#__cbx_xref_list_product` WHERE `list_id` = :id', ['id' => $listId]));

        return $this->collect(
            $plan,
            TranslationRecords::LIST_ALL,
            '',
            static fn (TranslatableField $field): array => ['lists' => [$listId], 'products' => $productIds][$field->model] ?? [],
            '',
            2000,
            0
        )['texts'];
    }

    public function get(TranslationPlan $plan, int $type, int $key): ?ReviewText
    {
        $only = static fn (TranslatableField $field): array => ($field->type === $type) ? [$key] : [];

        return $this->collect($plan, TranslationRecords::LIST_ALL, '', $only, '', 1, 0)['texts'][0] ?? null;
    }

    /**
     * How far the approval of each product is.
     *
     * @return array<int, int> Product id => texts that are not approved yet; products without any are left out
     */
    public function countUnapproved(TranslationPlan $plan): array
    {
        $counts = [];

        foreach ($this->queue->getFields($plan) as $field) {
            foreach ($this->queue->getSources($plan) as $index => $from) {
                $rows = $this->records->list($field, $from, $plan->to, \array_slice($this->queue->getSources($plan), 0, $index), TranslationRecords::LIST_UNAPPROVED, null, '', 100000, 0)['rows'];
                $keys = \array_column($rows, 'key');

                if ($keys === []) {
                    continue;
                }

                foreach ($this->places->getChains($field, $keys, $from, $plan->to) as $chain) {
                    $last = \end($chain);

                    if ($last !== false && $last['model'] === 'products') {
                        $counts[$last['id']] = ($counts[$last['id']] ?? 0) + 1;
                    }
                }
            }
        }

        return $counts;
    }

    /**
     * @param (\Closure(TranslatableField): list<int>)|null $keysOf Only these records of a field; null for all
     * @return array{total: int, texts: list<ReviewText>}
     */
    protected function collect(TranslationPlan $plan, string $which, string $group, ?\Closure $keysOf, string $search, int $limit, int $offset): array
    {
        $total = 0;
        $texts = [];

        foreach ($this->queue->getFields($plan) as $field) {
            if ($group !== '' && $field->group !== $group) {
                continue;
            }

            $keys = ($keysOf === null) ? null : $keysOf($field);
            $before = [];

            foreach ($this->queue->getSources($plan) as $from) {
                $found = $this->records->list($field, $from, $plan->to, $before, $which, $keys, $search, \max(0, $limit - \count($texts)), \max(0, $offset - $total));
                $total += $found['total'];
                $before[] = $from;
                \array_push($texts, ...$this->describe($plan, $field, $from, $found['rows']));
            }
        }

        return ['total' => $total, 'texts' => $texts];
    }

    /**
     * @param list<array{key: int, source: string, target: string, note: string, problem: string, wish: string, isMachines: bool, isApproved: bool, isAgain: bool, hasFailed: bool, isOutdated: bool}> $rows
     * @return list<ReviewText>
     */
    protected function describe(TranslationPlan $plan, TranslatableField $field, string $from, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $keys = \array_column($rows, 'key');
        $chains = $this->places->getChains($field, $keys, $from, $plan->to);
        $others = $this->records->getTexts($field->type, $keys, \array_slice(\array_values(\array_diff($this->queue->getSources($plan), [$from])), 0, static::OTHER_LANGUAGES));
        $texts = [];

        foreach ($rows as $row) {
            $chain = $chains[$row['key']] ?? [];
            $top = \end($chain);
            $isSelf = $top !== false && $top['model'] === $field->model;

            $texts[] = new ReviewText(
                $field,
                $row['key'],
                $from,
                $row['source'],
                $row['target'],
                $this->getPlace($field, $chain),
                ($top === false || $isSelf) ? '' : $top['title'],
                ($top !== false && $top['model'] === 'products') ? $top['id'] : 0,
                $others[$row['key']] ?? [],
                $this->getState($row),
                $this->getReason($row),
                $row['wish'],
                $row['target'] !== '' && !$row['isMachines'],
                $row['isOutdated'],
                isset(static::ELEMENTS[$field->model]) ? static::ELEMENTS[$field->model] . $row['key'] : ''
            );
        }

        return $texts;
    }

    /**
     * @param array{target: string, note: string, isApproved: bool, isAgain: bool, isOutdated: bool, ...} $row
     */
    protected function getState(array $row): string
    {
        return match (true) {
            $row['target'] === '' => ReviewText::MISSING,
            $row['isAgain'] => ReviewText::AGAIN,
            $row['isOutdated'], $row['note'] !== '' => ReviewText::LOOK,
            $row['isApproved'] => ReviewText::APPROVED,
            default => ReviewText::UNAPPROVED,
        };
    }

    /**
     * @param array{note: string, problem: string, isOutdated: bool, hasFailed: bool, ...} $row
     */
    protected function getReason(array $row): string
    {
        if ($row['note'] !== '') {
            return $row['note'];
        }

        if ($row['hasFailed']) {
            return ($row['problem'] === 'placeholder')
                ? KText::_('CBX_TRANSLATE_WHY_PLACEHOLDER', 'It came back three times without one of the placeholders in curly brackets.')
                : KText::_('CBX_TRANSLATE_WHY_FAILED', 'It came back damaged three times and was left out.');
        }

        return $row['isOutdated'] ? KText::_('CBX_TRANSLATE_WHY_CHANGED', 'The original is newer than this translation.') : '';
    }

    /**
     * @param list<array{model: string, id: int, title: string, translated: string}> $chain
     * @return string "Question", "Description of the answer Oak"
     */
    protected function getPlace(TranslatableField $field, array $chain): string
    {
        $names = [
            'products' => KText::_('Product'), 'pages' => KText::_('Page'), 'questions' => KText::_('Question'), 'answers' => KText::_('Answer'), 'lists' => KText::_('Product list'),
        ];
        $name = $names[$field->model] ?? '';
        $own = $chain[0] ?? null;

        if ($name === '') {
            return $field->label;
        }

        // The title of a record is the record; its other texts say whose they are
        if ($field->property === 'title') {
            return $name;
        }

        return $field->label . ' · ' . $name . (($own !== null && $own['title'] !== '') ? ' “' . $own['title'] . '”' : '');
    }
}
