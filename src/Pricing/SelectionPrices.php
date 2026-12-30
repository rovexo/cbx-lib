<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use ConfigboxCalculation;
use ConfigboxConfiguration;
use ConfigboxQuestion;
use Rovexo\CbxCore\Catalog\Assignments\AnswerAssignments;
use Rovexo\CbxCore\Catalog\Assignments\QuestionAssignments;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;

/**
 * What the choices of a configuration cost and weigh: the price of a question and of an answer - regular, recurring
 * and the reference ("was") price - and their weight, in a set of selections, for the customer of this request.
 *
 * THE SELECTIONS are named by the caller, keyed by question id (the shape of
 * ConfigboxConfiguration::getSelections()): a caller says which set it prices, so a rule on a preview, a formula, or
 * a read for another cart position never gets the session's set by accident. For the live configuration pass
 * ConfigboxConfiguration::getInstance()->getSelections() - or use ConfigboxQuestion::getPrice() /
 * ConfigboxAnswer::getPrice(), which do that for you.
 *
 * WHERE A PRICE IS FROM (the product's pricing, ProductPricing): a question with a
 * price calculation costs what the calculation comes to; any other question costs what its chosen answer costs. An
 * answer costs what its calculation comes to - the customer group's own calculation where it has one, and a group's
 * calculation that says "none" means no calculation for this group - else its fixed price, or the group's own.
 *
 * IDS ARE TAKEN AS THE CALLER HAS THEM, a whole number or a text of digits. They go to the calculation exactly as
 * they came, because the calculation (ConfigboxCalculation, the encoded engine) remembers what it worked out by
 * exactly what it was asked: the same id once as 12 and once as "12" would be worked out twice.
 *
 * WHAT COMES BACK is a number as the store keeps it (KeptNumber): a float wherever tax or a currency was worked out
 * on it, else the price as it is kept - what a calculation left, a group's price as the form wrote it (90 for
 * 90.00), the whole number 0 for none.
 *
 * This runs for every price on every page: the cache's lists are read in place, and PHP's own functions are written
 * with a backslash, which spares the lookup in this namespace.
 */
class SelectionPrices
{
    public function __construct(
        protected PriceDisplay $display,
        protected NetGrossConversion $conversion,
        protected CurrencyContext $currency,
        protected Customers $customers,
        protected QuestionAssignments $questionAssignments,
        protected AnswerAssignments $answerAssignments,
        protected ProductPricing $pricing
    ) {
    }

    /**
     * @param array<array-key, mixed> $selections The selections to price, keyed by question id
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     *                       (PriceDisplay::showsNet())
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Question price in the given configuration
     */
    #[LegacyName('ConfigboxPrices::getQuestionPrice')]
    public function getQuestionPrice(int|string $questionId, array $selections, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->questionPrice($questionId, $selections, $net ?? $this->display->showsNet(), $inBaseCurrency, false);
    }

    /**
     * @param array<array-key, mixed> $selections The selections to price, keyed by question id
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Question recurring price in the given configuration
     */
    #[LegacyName('ConfigboxPrices::getQuestionPriceRecurring')]
    public function getQuestionRecurringPrice(int|string $questionId, array $selections, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->questionPrice($questionId, $selections, $net ?? $this->display->showsNet(), $inBaseCurrency, true);
    }

    /**
     * @param int|string $questionId The answer's question (redundant but speeds things up a bit)
     * @param array<array-key, mixed> $selections The selections to price, keyed by question id
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Answer price in the given configuration
     */
    #[LegacyName('ConfigboxPrices::getAnswerPrice')]
    public function getAnswerPrice(int|string $answerId, int|string $questionId, array $selections, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->answerPrice($answerId, $questionId, $selections, $net ?? $this->display->showsNet(), $inBaseCurrency, false);
    }

    /**
     * @param int|string $questionId The answer's question (redundant but speeds things up a bit)
     * @param array<array-key, mixed> $selections The selections to price, keyed by question id
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Answer recurring price in the given configuration
     */
    #[LegacyName('ConfigboxPrices::getAnswerPriceRecurring')]
    public function getAnswerRecurringPrice(int|string $answerId, int|string $questionId, array $selections, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->answerPrice($answerId, $questionId, $selections, $net ?? $this->display->showsNet(), $inBaseCurrency, true);
    }

    /**
     * @param int|string $questionId The answer's question (redundant but speeds things up a bit)
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int The answer's was price
     */
    #[LegacyName('ConfigboxPrices::getAnswerWasPrice')]
    public function getAnswerWasPrice(int|string $answerId, int|string $questionId, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->answerWasPrice($answerId, $questionId, $net ?? $this->display->showsNet(), $inBaseCurrency, 'wasPriceByAnswer');
    }

    /**
     * @param int|string $questionId The answer's question (redundant but speeds things up a bit)
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int The answer's recurring was price
     */
    #[LegacyName('ConfigboxPrices::getAnswerWasPriceRecurring')]
    public function getAnswerRecurringWasPrice(int|string $answerId, int|string $questionId, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->answerWasPrice($answerId, $questionId, $net ?? $this->display->showsNet(), $inBaseCurrency, 'wasPriceRecurringByAnswer');
    }

    /**
     * @param array<array-key, mixed> $selections The selections to weigh, keyed by question id
     * @return float|int What the question weighs in the given configuration
     */
    #[LegacyName('ConfigboxPrices::getQuestionWeight')]
    public function getQuestionWeight(int|string $questionId, array $selections): float|int
    {
        $pricing = $this->pricing->getOfProduct($this->questionAssignments->getProductId((int) $questionId));
        $calculations = $pricing['calcModelWeightByQuestion'] ?? null;

        if (\is_array($calculations) && isset($calculations[$questionId])) {
            return KeptNumber::of(ConfigboxCalculation::calculate($calculations[$questionId], $questionId, 0, $selections));
        }

        $answerId = $this->chosenAnswerOf($questionId, $selections);

        return ($answerId !== null) ? $this->getAnswerWeight($answerId, $selections) : 0;
    }

    /**
     * @param array<array-key, mixed> $selections The selections to weigh, keyed by question id
     * @return float|int What the answer weighs in the given configuration
     */
    #[LegacyName('ConfigboxPrices::getAnswerWeight')]
    public function getAnswerWeight(int|string $answerId, array $selections): float|int
    {
        $pricing = $this->pricing->getOfProduct($this->answerAssignments->getProductId((int) $answerId));
        $calculations = $pricing['calcModelWeightByAnswer'] ?? null;
        $calculation = \is_array($calculations) ? ($calculations[$answerId] ?? null) : null;

        if (\is_array($calculation)) {
            return KeptNumber::of(ConfigboxCalculation::calculate($calculation['calcmodelWeight'] ?? null, $calculation['regardingQuestion'] ?? null, $answerId, $selections));
        }

        $weights = $pricing['weightByAnswer'] ?? null;

        return KeptNumber::of(\is_array($weights) ? ($weights[$answerId] ?? 0) : 0);
    }

    /**
     * The price of a question in the session's configuration, unless selections are named - the way of asking from
     * before ConfigBox 4, when a question was an "element" (ConfigboxPrices::getElementPrice()). Code of today names
     * the selections: getQuestionPrice().
     *
     * @param array<array-key, mixed>|null $selections Null: the session's configuration
     */
    #[LegacyName('ConfigboxPrices::getElementPrice')]
    public function getLiveQuestionPrice(int|string $questionId, ?bool $net = null, bool $inBaseCurrency = true, ?array $selections = null): float|int
    {
        return $this->getQuestionPrice($questionId, $selections ?? $this->liveSelections(), $net, $inBaseCurrency);
    }

    /**
     * The recurring price of a question in the session's configuration, unless selections are named
     * (ConfigboxPrices::getElementPriceRecurring()). Code of today names the selections: getQuestionRecurringPrice().
     *
     * @param array<array-key, mixed>|null $selections Null: the session's configuration
     */
    #[LegacyName('ConfigboxPrices::getElementPriceRecurring')]
    public function getLiveQuestionRecurringPrice(int|string $questionId, ?bool $net = null, bool $inBaseCurrency = true, ?array $selections = null): float|int
    {
        return $this->getQuestionRecurringPrice($questionId, $selections ?? $this->liveSelections(), $net, $inBaseCurrency);
    }

    /**
     * The weight of a question in the session's configuration, unless selections are named
     * (ConfigboxPrices::getElementWeight()). Code of today names the selections: getQuestionWeight().
     *
     * @param array<array-key, mixed>|null $selections Null: the session's configuration
     */
    #[LegacyName('ConfigboxPrices::getElementWeight')]
    public function getLiveQuestionWeight(int|string $questionId, ?array $selections = null): float|int
    {
        return $this->getQuestionWeight($questionId, $selections ?? $this->liveSelections());
    }

    /**
     * @return array<array-key, mixed> The selections of the session's configuration
     */
    protected function liveSelections(): array
    {
        return ConfigboxConfiguration::getInstance()->getSelections();
    }

    /**
     * @param array<array-key, mixed> $selections
     */
    protected function questionPrice(int|string $questionId, array $selections, bool $net, bool $inBaseCurrency, bool $recurring): float|int
    {
        $productId = $this->questionAssignments->getProductId((int) $questionId);
        $pricing = $this->pricing->getOfProduct($productId);
        $calculations = $pricing[$recurring ? 'calcModelRecurringByQuestion' : 'calcModelByQuestion'] ?? null;

        if (\is_array($calculations) && isset($calculations[$questionId])) {
            $price = KeptNumber::of(ConfigboxCalculation::calculate($calculations[$questionId], $questionId, null, $selections));

            if (!$inBaseCurrency) {
                $price *= $this->currency->get()->rate ?? 0;
            }

            $taxClasses = $pricing[$recurring ? 'taxClassIdByQuestionRecurring' : 'taxClassIdByQuestion'] ?? null;
            $taxClassId = \is_array($taxClasses) ? ($taxClasses[$questionId] ?? null) : null;

            return $this->conversion->fromEntered($price, $net, \is_scalar($taxClassId) ? (int) $taxClassId : 0, (int) $productId);
        }

        // The question's own selection in the set: if it has predefined answers and the selection seems to refer
        // to one, that answer's pricing
        $answerId = $this->chosenAnswerOf($questionId, $selections);

        if ($answerId === null) {
            return 0;
        }

        return $recurring
            ? $this->getAnswerRecurringPrice($answerId, $questionId, $selections, $net, $inBaseCurrency)
            : $this->getAnswerPrice($answerId, $questionId, $selections, $net, $inBaseCurrency);
    }

    /**
     * @param array<array-key, mixed> $selections
     */
    protected function answerPrice(int|string $answerId, int|string $questionId, array $selections, bool $net, bool $inBaseCurrency, bool $recurring): float|int
    {
        $productId = $this->answerAssignments->getProductId((int) $answerId);
        $pricing = $this->pricing->getOfProduct($productId);

        // First check if we got a price calculation for the answer
        $calculations = $pricing[$recurring ? 'calcModelRecurringByAnswer' : 'calcModelByAnswer'] ?? null;
        $calculation = \is_array($calculations) ? ($calculations[$answerId] ?? null) : null;
        $calculationId = \is_array($calculation) ? ($calculation[$recurring ? 'calcmodelRecurring' : 'calcmodel'] ?? null) : null;

        // Then check if there are overrides - mind that a calculation override can say 0 (or NULL) and it means
        // that no calculation should be used for this group.
        $overrides = $pricing[$recurring ? 'priceRecurringCalculationOverridesByAnswer' : 'priceCalculationOverridesByAnswer'] ?? null;
        $overrides = \is_array($overrides) ? ($overrides[$answerId] ?? null) : null;

        if (\is_array($overrides)) {
            $groupId = $this->customers->getGroupId();
            foreach ($overrides as $override) {
                if (\is_array($override) && ($override['group_id'] ?? null) == $groupId) {
                    $calculationId = $override['calculation_id'] ?? null;
                }
            }
        }

        if ($calculationId) {
            // Now we know about calculations - if there is one, do the calculation..
            $regardingQuestionId = (\is_array($calculation) && isset($calculation['regardingQuestion'])) ? $calculation['regardingQuestion'] : $questionId;
            $price = KeptNumber::of(ConfigboxCalculation::calculate($calculationId, $regardingQuestionId, $answerId, $selections));
        } else {
            // ..otherwise check for a static price (and group price overrides)
            $prices = $pricing[$recurring ? 'priceRecurringByAnswer' : 'priceByAnswer'] ?? null;
            $price = KeptNumber::of(\is_array($prices) ? ($prices[$answerId] ?? 0) : 0);

            $overrides = $pricing[$recurring ? 'priceRecurringOverridesByAnswer' : 'priceOverridesByAnswer'] ?? null;
            $overrides = \is_array($overrides) ? ($overrides[$answerId] ?? null) : null;

            if (\is_array($overrides) && $overrides !== []) {
                $groupId = $this->customers->getGroupId();
                foreach ($overrides as $override) {
                    if (\is_array($override) && ($override['group_id'] ?? null) == $groupId) {
                        $price = KeptNumber::of($override['price'] ?? null);
                    }
                }
            }
        }

        // Convert to the 'current' currency if requested
        if (!$inBaseCurrency) {
            $price *= $this->currency->get()->rate ?? 0;
        }

        // Get the tax class ID used in that product
        $taxClasses = $pricing[$recurring ? 'taxClassIdByQuestionRecurring' : 'taxClassIdByQuestion'] ?? null;
        $taxClassId = \is_array($taxClasses) ? ($taxClasses[$questionId] ?? null) : null;

        // Get the price out correctly
        return $this->conversion->fromEntered($price, $net, \is_scalar($taxClassId) ? (int) $taxClassId : 0, (int) $productId);
    }

    /**
     * @param string $bucket The pricing cache's list of the was price asked for
     */
    protected function answerWasPrice(int|string $answerId, int|string $questionId, bool $net, bool $inBaseCurrency, string $bucket): float|int
    {
        $productId = $this->answerAssignments->getProductId((int) $answerId);
        $pricing = $this->pricing->getOfProduct($productId);

        $prices = $pricing[$bucket] ?? null;
        $price = KeptNumber::of(\is_array($prices) ? ($prices[$answerId] ?? 0) : 0);

        if (!$inBaseCurrency) {
            $price *= $this->currency->get()->rate ?? 0;
        }

        // The tax class of the question's regular price, for the recurring was price too: as it always was
        $taxClasses = $pricing['taxClassIdByQuestion'] ?? null;
        $taxClassId = \is_array($taxClasses) ? ($taxClasses[$questionId] ?? null) : null;

        return $this->conversion->fromEntered($price, $net, \is_scalar($taxClassId) ? (int) $taxClassId : 0, (int) $productId);
    }

    /**
     * The answer a question's selection names, where the question has predefined answers and the selection seems to
     * refer to one.
     *
     * @param array<array-key, mixed> $selections
     * @return int|string|null The selection as the set has it; null where there is none, or it is no answer of the
     *         question (a text, a number typed in)
     */
    protected function chosenAnswerOf(int|string $questionId, array $selections): int|string|null
    {
        $selection = $selections[$questionId] ?? null;

        if (!$selection) {
            return null;
        }

        // A selection is a text or a whole number; anything else names an answer the way PHP reads a list's key
        if (!\is_int($selection) && !\is_string($selection)) {
            $selection = \is_scalar($selection) ? (int) $selection : '';
        }

        $question = ConfigboxQuestion::getQuestion((int) $questionId);

        return (\count($question->answers) && !empty($question->answers[$selection])) ? $selection : null;
    }
}
