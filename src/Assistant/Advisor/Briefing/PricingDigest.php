<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use ConfigboxMcpCalculationsHelper;
use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * How the calculated prices of a product come about, for the catalog half of the briefing: every question and
 * answer whose price is the result of a calculation (a "driver"), and the calculations themselves - formula,
 * matrix or code - with the ones they refer to.
 *
 * With it the model can say what drives a price ("each 100 mm of width adds ...") instead of guessing; the exact
 * figure still comes from preview_selection. The block is catalog data and part of the cached prompt. It is
 * left out for a visitor who is shown no prices and for a product that hides its questions' prices.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\PricingDigest` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class PricingDigest
{
    /** At most this many calculations are listed */
    public const MAX_CALCULATIONS = 40;

    /** A matrix with more cells is given as its breakpoints and its range of values */
    public const MAX_MATRIX_CELLS = 150;

    /** A calculation's code is cut at this many characters */
    public const MAX_CODE_CHARS = 1500;

    public function __construct(
        protected Database $database,
        protected PriceVisibility $priceVisibility
    ) {
    }

    /**
     * @param array<array-key, mixed> $structure What ProductStructure::read() answered
     * @return array<string, mixed>|null howToRead, drivers, calculations[, note]; NULL when the visitor is shown
     *                                  no question prices or nothing of the product is calculated
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildPricingDigest')]
    public function build(array $structure): ?array
    {
        $product = LooseValue::items($structure['product'] ?? null);
        $productId = isset($product['id']) ? LooseValue::number($product['id']) : 0;

        if (!$productId || !$this->priceVisibility->canSee() || !$this->priceVisibility->mayShowQuestionPrices($productId)) {
            return null;
        }

        $showRecurring = !empty($this->priceVisibility->getProductVisibility($productId)['recurringQuestionPrices']);

        $questionTitles = [];
        $answerTitles = [];
        $answerQuestion = [];

        foreach (LooseValue::items($structure['pages'] ?? null) as $page) {
            foreach (LooseValue::items(LooseValue::items($page)['questions'] ?? null) as $question) {
                $question = LooseValue::items($question);
                $questionId = LooseValue::number($question['id'] ?? null);
                $questionTitles[$questionId] = LooseValue::text($question['title'] ?? null);

                foreach (LooseValue::items($question['answers'] ?? null) as $answer) {
                    $answer = LooseValue::items($answer);
                    $answerId = LooseValue::number($answer['id'] ?? null);
                    $answerTitles[$answerId] = LooseValue::text($answer['title'] ?? null);
                    $answerQuestion[$answerId] = $questionId;
                }
            }
        }

        if (!\count($questionTitles)) {
            return null;
        }

        $questionRows = $this->database->getRows(
            'SELECT `id`, `calcmodel`, `calcmodel_recurring` FROM `#__cbx_questions`'
            . ' WHERE `id` IN (:ids) AND (`calcmodel` > 0 OR `calcmodel_recurring` > 0) ORDER BY `id`',
            ['ids' => \array_keys($questionTitles)]
        );

        $answerRows = $this->database->getRows(
            'SELECT `id`, `question_id`, `calcmodel`, `calcmodel_recurring`, `price_calculated`, `price_recurring_calculated` FROM `#__cbx_answers`'
            . ' WHERE `question_id` IN (:ids) AND `published` = 1'
            . ' AND ((`price_calculated` = 1 AND `calcmodel` > 0) OR (`price_recurring_calculated` = 1 AND `calcmodel_recurring` > 0)) ORDER BY `id`',
            ['ids' => \array_keys($questionTitles)]
        );

        $drivers = [];
        $calculationIds = [];

        foreach ($questionRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $calculation = (int) ($row['calcmodel'] ?? 0);
            $recurring = (int) ($row['calcmodel_recurring'] ?? 0);

            $driver = [
                'kind' => 'question',
                'questionId' => $id,
                'title' => $questionTitles[$id] ?? null,
            ];

            if ((float) ($row['calcmodel'] ?? 0) > 0) {
                $driver['pricedBy'] = $calculation;
                $calculationIds[] = $calculation;
            }

            if ($showRecurring && (float) ($row['calcmodel_recurring'] ?? 0) > 0) {
                $driver['recurringPricedBy'] = $recurring;
                $calculationIds[] = $recurring;
            }

            if (isset($driver['pricedBy']) || isset($driver['recurringPricedBy'])) {
                $drivers[] = $driver;
            }
        }

        foreach ($answerRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $calculation = (int) ($row['calcmodel'] ?? 0);
            $recurring = (int) ($row['calcmodel_recurring'] ?? 0);

            if (!isset($answerTitles[$id])) {
                continue;
            }

            $driver = [
                'kind' => 'answer',
                'answerId' => $id,
                'title' => $answerTitles[$id],
                'questionId' => $answerQuestion[$id],
                'question' => $questionTitles[$answerQuestion[$id]],
            ];

            if (!empty($row['price_calculated']) && (float) ($row['calcmodel'] ?? 0) > 0) {
                $driver['pricedBy'] = $calculation;
                $calculationIds[] = $calculation;
            }

            if ($showRecurring && !empty($row['price_recurring_calculated']) && (float) ($row['calcmodel_recurring'] ?? 0) > 0) {
                $driver['recurringPricedBy'] = $recurring;
                $calculationIds[] = $recurring;
            }

            if (isset($driver['pricedBy']) || isset($driver['recurringPricedBy'])) {
                $drivers[] = $driver;
            }
        }

        if (!\count($drivers)) {
            return null;
        }

        // The calculations the drivers name, and the ones those refer to (a formula can call another)
        $calculations = [];
        $queue = \array_values(\array_unique($calculationIds));
        $truncated = false;

        while (\count($queue)) {
            $calculationId = (int) \array_shift($queue);

            if (isset($calculations[$calculationId])) {
                continue;
            }

            if (\count($calculations) >= static::MAX_CALCULATIONS) {
                $truncated = true;
                break;
            }

            try {
                $read = $this->readCalculation($calculationId);
            } catch (Exception $e) {
                continue;
            }

            $calculations[$calculationId] = $this->describeCalculation($read);

            foreach ($this->collectReferences($read) as $referenced) {
                if (!isset($calculations[$referenced])) {
                    $queue[] = $referenced;
                }
            }
        }

        $out = [
            'howToRead' => 'A driver is a question or an answer whose price is not a fixed amount but the result of the calculation named in pricedBy (recurringPricedBy for the recurring price); its price changes whenever the values that calculation reads change. Answers not listed here carry the fixed price shown next to them above. In a formula, {"question": id, "field": "selected"} is the visitor\'s current value of that question (a length, a quantity, an entry; other fields name its price, weight or a member of a composite value), {"calculation": id} is another calculation\'s result, and operators, numbers and functions read as arithmetic. A matrix looks up the cell at the row and column values: lookup "nextHigher" prices a value between two breakpoints at the next higher one, "nextLower" at the next lower, "exact" only at a listed value. So a formula that multiplies a length, an area or a quantity means a smaller value costs less, and a matrix price only moves when a value crosses a breakpoint. Ask preview_selection for the exact figure at any value before quoting it.',
            'drivers' => $drivers,
            'calculations' => $calculations,
        ];

        if ($truncated) {
            $out['note'] = 'Only the first ' . static::MAX_CALCULATIONS . ' calculations are listed; a driver whose calculation is missing here is still calculated - use preview_selection to see what a value costs.';
        }

        return $out;
    }

    /**
     * A calculation as the model reads it: its name and type and, by type, the formula, the code (cut) with the
     * questions its letters stand for, or the matrix (a large one as its breakpoints).
     *
     * @param array<array-key, mixed> $read What the calculations' reader gives for one calculation
     * @return array<string, mixed>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::describeCalculationForModel')]
    public function describeCalculation(array $read): array
    {
        $type = $read['type'] ?? null;

        $out = [
            'name' => $read['name'] ?? null,
            'type' => $type,
        ];

        if ($type === 'formula') {
            $out['formula'] = $read['formula'] ?? null;
        } elseif ($type === 'code') {
            $program = LooseValue::items($read['code'] ?? null);
            $code = isset($program['code']) ? LooseValue::text($program['code']) : '';

            if (\mb_strlen($code) > static::MAX_CODE_CHARS) {
                $code = \mb_substr($code, 0, static::MAX_CODE_CHARS) . ' …';
            }

            $out['code'] = $code;
            $out['codeQuestions'] = isset($program['questions']) ? \array_filter(LooseValue::items($program['questions'])) : [];
            $out['codeNote'] = 'A PHP expression; the letters in codeQuestions stand for the values of the questions named, QuestionPrice(n) for a question\'s price, Total for the running total.';
        } elseif ($type === 'matrix' && isset($read['matrix']) && \is_array($read['matrix'])) {
            $matrix = $read['matrix'];
            $cells = LooseValue::items($matrix['cells'] ?? null);

            if (\count($cells) > static::MAX_MATRIX_CELLS) {
                $rows = [];
                $columns = [];
                $values = [];

                foreach ($cells as $cell) {
                    $cell = LooseValue::items($cell);
                    $rows[LooseValue::text($cell['row'] ?? null)] = $cell['row'] ?? null;
                    $columns[LooseValue::text($cell['column'] ?? null)] = $cell['column'] ?? null;
                    $values[] = LooseValue::decimal($cell['value'] ?? null);
                }

                $matrix['cellCount'] = \count($cells);
                $matrix['rowBreakpoints'] = \array_values($rows);
                $matrix['columnBreakpoints'] = \array_values($columns);
                // More cells than the cap: there is at least one value
                $matrix['valueRange'] = $values === [] ? [] : [\min($values), \max($values)];
                $matrix['note'] = 'The table is too large to list; the breakpoints show where the price steps, and preview_selection gives the exact cell.';
                unset($matrix['cells']);
            }

            $out['matrix'] = $matrix;
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $read What the calculations' reader gives for one calculation
     * @return list<int> The calculations its formula or its matrix refers to
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::collectCalculationReferences')]
    public function collectReferences(array $read): array
    {
        $found = [];

        $this->walk($read['formula'] ?? null, $found);
        $this->walk($read['matrix'] ?? null, $found);

        return \array_values(\array_unique($found));
    }

    /**
     * @param list<int> $found The references so far; the node's are added
     */
    protected function walk(mixed $node, array &$found): void
    {
        if (!\is_array($node)) {
            return;
        }

        if (isset($node['calculation']) && \is_numeric($node['calculation'])) {
            $found[] = (int) $node['calculation'];
        }

        foreach ($node as $child) {
            $this->walk($child, $found);
        }
    }

    /**
     * @return array<array-key, mixed> A calculation as the calculations' reader gives it: name, type, formula,
     *                                 code, matrix
     * @throws Exception For a calculation that is not there
     */
    protected function readCalculation(int $calculationId): array
    {
        return LooseValue::items(ConfigboxMcpCalculationsHelper::read($calculationId));
    }
}
