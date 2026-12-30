<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use ConfigboxConfiguratorApiHelper;
use ConfigboxQuestionCalculatedinfo;
use ConfigboxRulesJsonHelper;
use KenedoObserver;
use Rovexo\CbxCore\Configurator\Calculations\CalculationRecords;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use TypeError;

/**
 * Says which of a product's calculations give a price away, so that an endpoint that evaluates any
 * calculation (configuratorpage/getCalculationResult) does not tell what the page hides.
 *
 * A calculation gives a price away when
 *   - a question or an answer uses it as its price, regular or recurring, also for one customer group only
 *   - its formula or code reads a price (the fields `price`, `priceRecurring`, `selectedAnswer.price`, ...)
 *   - it works with a calculation that gives a price away
 *   - nothing but price calculations use it: a rate per square metre is as telling as the price itself
 *
 * Everything else - lengths, weights, quantities, limits, texts - is no price and stays available.
 *
 * A store can say otherwise with the event onConfigBoxGetCalculationPriceKinds(&$kinds, $calculationId, $productId)
 * (a sub-calculation that its own question type shows, for example): $kinds is the list of REGULAR and RECURRING the
 * calculation gives away, and what the observers leave is what counts.
 *
 * What was found is kept per product for the request (forget() drops it).
 */
class CalculationPrices
{
    /** The price of a question or an answer */
    public const REGULAR = 'regular';

    /** Its recurring price */
    public const RECURRING = 'recurring';

    /** @var array<int, array<int, list<string>>> What findPriceKinds() found: product id => calculation id => kinds */
    protected array $kinds = [];

    public function __construct(protected CalculationRecords $calculations, protected Database $database)
    {
    }

    /**
     * Whether THIS customer may be told what a calculation comes to.
     *
     * @param int $productId The product the calculation belongs to
     */
    #[LegacyName('ConfigboxCalculationPrices::mayShowResult')]
    public function mayShowResult(int $calculationId, int $productId): bool
    {
        $shown = ConfigboxConfiguratorApiHelper::getShownPrices($productId);

        if ($shown['questions'] && $shown['questionsRecurring']) {
            return true;
        }

        $kinds = $this->getPriceKinds($calculationId, $productId);

        return ($shown['questions'] || !\in_array(self::REGULAR, $kinds, true))
            && ($shown['questionsRecurring'] || !\in_array(self::RECURRING, $kinds, true));
    }

    /**
     * @return array<array-key, mixed> The prices the calculation's result gives away: REGULAR, RECURRING, both or
     *         none - as the observers of onConfigBoxGetCalculationPriceKinds left the list
     * @throws TypeError When an observer left something that is no list, or a stored formula cannot be read
     */
    #[LegacyName('ConfigboxCalculationPrices::getPriceKinds')]
    public function getPriceKinds(int $calculationId, int $productId): array
    {
        if (!isset($this->kinds[$productId])) {
            $this->kinds[$productId] = $this->findPriceKinds($productId);
        }

        $left = $this->askObservers($this->kinds[$productId][$calculationId] ?? [], $calculationId, $productId);

        // Nothing is guessed about a price that may have to stay hidden
        if (!\is_array($left)) {
            throw new TypeError('An observer of onConfigBoxGetCalculationPriceKinds left ' . get_debug_type($left) . ' where the kinds of prices are a list.');
        }

        return $left;
    }

    /**
     * Forgets what was found - after a calculation or its use changed within one request.
     */
    #[LegacyName('ConfigboxCalculationPrices::forget')]
    public function forget(): void
    {
        $this->kinds = [];
    }

    /**
     * A store's observers have the last word on a calculation.
     *
     * @param list<string> $kinds What the calculation gives away as far as the component can tell
     * @return mixed What the observers left of it
     */
    protected function askObservers(array $kinds, int $calculationId, int $productId): mixed
    {
        KenedoObserver::triggerEvent('onConfigBoxGetCalculationPriceKinds', [&$kinds, $calculationId, $productId]);

        return $kinds;
    }

    /**
     * @return array<int, list<string>> Calculation id => kinds, only for the calculations that give a price away
     */
    protected function findPriceKinds(int $productId): array
    {
        $calculations = $this->calculationsOf($productId);

        if ($calculations === []) {
            return [];
        }

        $uses = $this->getUses($productId);
        $kinds = [];
        $parts = [];

        foreach ($calculations as $id => $calculation) {
            $found = $this->readCalculation($calculation);
            $kinds[$id] = $found['kinds'] + ($uses['prices'][$id] ?? []);
            $parts[$id] = array_intersect_key($found['parts'], $calculations);
        }

        // Up: what works with a price calculation gives that price away. Repeated until nothing is new, so
        // the order does not matter and calculations that refer to each other do no harm.
        do {
            $changed = false;
            foreach ($parts as $id => $partIds) {
                foreach ($partIds as $partId => $true) {
                    $sum = $kinds[$id] + $kinds[$partId];
                    $changed = $changed || (count($sum) > count($kinds[$id]));
                    $kinds[$id] = $sum;
                }
            }
        } while ($changed);

        // Down: a part that only price calculations work with, and nothing else uses
        $users = [];
        foreach ($parts as $id => $partIds) {
            foreach ($partIds as $partId => $true) {
                $users[$partId][$id] = true;
            }
        }

        do {
            $changed = false;
            foreach ($users as $partId => $userIds) {
                if ($kinds[$partId] !== [] || isset($uses['other'][$partId])) {
                    continue;
                }
                $sum = [];
                foreach ($userIds as $id => $true) {
                    if ($kinds[$id] === []) {
                        continue 2;
                    }
                    $sum += $kinds[$id];
                }
                $kinds[$partId] = $sum;
                $changed = true;
            }
        } while ($changed);

        return array_map('array_keys', array_filter($kinds));
    }

    /**
     * @return array<int, object> The product's calculations by their id, as the cache has them
     */
    protected function calculationsOf(int $productId): array
    {
        $calculations = [];

        foreach ($this->calculations->getOfProduct($productId) as $id => $calculation) {
            if (is_object($calculation)) {
                $calculations[(int) $id] = $calculation;
            }
        }

        return $calculations;
    }

    /**
     * Where a product's questions and answers use calculations.
     *
     * @return array{prices: array<int, array<string, true>>, other: array<int, true>} 'prices': calculation id => the
     *         kinds of prices it is used as (as keys); 'other': the calculations used for a limit, a weight or a text
     */
    protected function getUses(int $productId): array
    {
        // The calculations whose results a question shows in its text count as other uses, too
        $infoColumns = '';
        foreach (ConfigboxQuestionCalculatedinfo::getCalculationProperties(true) as $column) {
            $infoColumns .= ', q.`' . $column . '`';
        }

        $rows = Row::listOf($this->database->getRows(
            'SELECT q.`calcmodel`, q.`calcmodel_recurring`, q.`calcmodel_weight`, q.`size_length_calc`, q.`size_width_calc`, q.`size_height_calc`, q.`calcmodel_id_min_val`, q.`calcmodel_id_max_val`, q.`calendar_calc_min`, q.`calendar_calc_max`, q.`text_calcmodel`' . $infoColumns . '
            FROM `#__cbx_questions` AS q
            INNER JOIN `#__cbx_pages` AS p ON p.id = q.page_id
            WHERE p.`product_id` = :product',
            ['product' => $productId]
        ));

        $rows = array_merge($rows, Row::listOf($this->database->getRows(
            'SELECT a.`calcmodel`, a.`calcmodel_recurring`, a.`calcmodel_weight`, a.`size_length_calc`, a.`size_width_calc`, a.`size_height_calc`, a.`price_calculation_overrides`, a.`price_recurring_calculation_overrides`
            FROM `#__cbx_answers` AS a
            INNER JOIN `#__cbx_questions` AS q ON q.id = a.question_id
            INNER JOIN `#__cbx_pages` AS p ON p.id = q.page_id
            WHERE p.`product_id` = :product',
            ['product' => $productId]
        )));

        $prices = [];
        $other = [];

        foreach ($rows as $row) {
            foreach ($row->all() as $column => $value) {
                if (empty($value)) {
                    continue;
                }

                $column = (string) $column;
                $kind = str_contains($column, 'recurring') ? self::RECURRING : self::REGULAR;

                if ($column === 'price_calculation_overrides' || $column === 'price_recurring_calculation_overrides') {
                    $overrides = is_string($value) ? json_decode($value, true) : null;
                    foreach (is_array($overrides) ? $overrides : [] as $override) {
                        if (is_array($override) && !empty($override['calculation_id'])) {
                            $prices[$this->idOf($override['calculation_id'])][$kind] = true;
                        }
                    }
                } elseif ($column === 'calcmodel' || $column === 'calcmodel_recurring') {
                    $prices[$this->idOf($value)][$kind] = true;
                } else {
                    $other[$this->idOf($value)] = true;
                }
            }
        }

        return ['prices' => $prices, 'other' => $other];
    }

    /**
     * @param mixed $value A calculation's id as a column, a stored override or a formula's term has it
     */
    protected function idOf(mixed $value): int
    {
        // What is no number counts as PHP casts it, as before: a list with something in it is 1
        return is_scalar($value) ? (int) $value : (int) !empty($value);
    }

    /**
     * @param object $calculation A calculation as the cache has it (ConfigboxCalculationData)
     * @return array{kinds: array<string, true>, parts: array<int, true>} 'kinds': the prices it reads itself; 'parts':
     *         the ids of the calculations it works with - both as keys
     * @throws TypeError When the formula cannot be read
     */
    protected function readCalculation(object $calculation): array
    {
        $values = new Row(get_object_vars($calculation));
        $kinds = [];
        $parts = [];

        if ($values->string('type') === 'matrix') {
            foreach (['column_calc_id', 'row_calc_id', 'calcmodel_id_multi'] as $column) {
                if (!empty($values->raw($column))) {
                    $parts[$values->int($column)] = true;
                }
            }
        } elseif ($values->string('type') === 'code') {
            $code = $values->string('code');

            if (preg_match_all('/Calculation\(\s*(\d+)/i', $code, $matches)) {
                $parts += array_fill_keys(array_map('intval', $matches[1]), true);
            }
            // QuestionPrice(12), QuestionPriceRecurring(12), QuestionProperty(12.selectedAnswer.price), RegardingQuestion(price)
            if (preg_match_all('/QuestionPrice\w*|(?:QuestionProperty|RegardingQuestion)\([^),]*/i', $code, $matches)) {
                foreach ($matches[0] as $term) {
                    $kinds += $this->getKindsOfField($term);
                }
            }
        } else {
            $terms = json_decode($values->string('calc'), true) ?: [];

            // As before: a formula stored as one value and not as terms is an error, not "no price"
            if (!is_array($terms)) {
                throw new TypeError('The formula of calculation ' . $values->int('id') . ' is ' . get_debug_type($terms) . ' where terms are a list.');
            }

            $this->readTerms($terms, $kinds, $parts);
        }

        return ['kinds' => $kinds, 'parts' => $parts];
    }

    /**
     * @param array<array-key, mixed> $terms A formula's terms, or a function's parameters (lists of terms)
     * @param array<string, true> $kinds
     * @param array<int, true> $parts
     * @throws TypeError When a term's field is no text
     */
    protected function readTerms(array $terms, array &$kinds, array &$parts): void
    {
        foreach ($terms as $term) {
            if (!is_array($term)) {
                continue;
            }

            if (!isset($term['type'])) {
                $this->readTerms($term, $kinds, $parts);
                continue;
            }

            $term = ConfigboxRulesJsonHelper::normalizeItem($term);
            $item = new Row($term);
            $type = strtolower($item->string('type'));

            if ($type === 'calculation' && !empty($item->raw('value'))) {
                $parts[$this->idOf($item->raw('value'))] = true;
            } elseif ($type === 'questionproperty' && $item->has('field')) {
                $field = $item->raw('field');

                // As before: a field that is no text is an error, not "no price"
                if (!is_scalar($field)) {
                    throw new TypeError('The field of a term is ' . get_debug_type($field) . ' where it is a text.');
                }

                $kinds += $this->getKindsOfField((string) $field);
            }

            if (!empty($term['parameters']) && is_array($term['parameters'])) {
                $this->readTerms($term['parameters'], $kinds, $parts);
            }
        }
    }

    /**
     * @param string $field A question's field, or a code calculation's term with it
     * @return array<string, true> The price it holds, as key
     */
    protected function getKindsOfField(string $field): array
    {
        // QuestionPrice, QuestionPriceRecurring, price, priceRecurring, selectedAnswer.price, price_recurring
        if (stripos($field, 'price') === false) {
            return [];
        }

        return [(stripos($field, 'recurring') !== false) ? self::RECURRING : self::REGULAR => true];
    }
}
