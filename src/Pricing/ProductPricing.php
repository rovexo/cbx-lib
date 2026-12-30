<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a product's prices are worked out from, as the store entered it: the product's base prices, reference
 * prices and tax classes, and for each answer either its fixed amounts or the calculation that prices it.
 * One cache entry per product (`pricing.product_<id>`), read once per request.
 *
 * The lists in it (by answer id, question id or product id; a list is missing when it would be empty):
 *
 *   priceByAnswer, priceRecurringByAnswer, weightByAnswer, wasPriceByAnswer, wasPriceRecurringByAnswer   amounts that are not 0
 *   priceOverridesByAnswer, priceRecurringOverridesByAnswer                 the amounts per customer group
 *   calcModelByAnswer, calcModelRecurringByAnswer, calcModelWeightByAnswer  [calcmodel..., regardingQuestion, regardingElement]
 *   priceCalculationOverridesByAnswer, priceRecurringCalculationOverridesByAnswer
 *   calcModelByQuestion, calcModelRecurringByQuestion, calcModelWeightByQuestion
 *   sizeByAnswer, sizeByQuestion   what a choice does to the size of a piece, see getSizeEntry()
 *   taxClassIdByQuestion, taxClassIdByQuestionRecurring                     the product's tax classes, per question
 *   taxClassIdByProduct, taxClassIdByProductRecurring, priceByProduct, priceRecurringByProduct,
 *   wasPriceByProduct, wasPriceRecurringByProduct, priceOverridesByProduct, priceRecurringOverridesByProduct
 *
 * An answer's switches `price_calculated` and `price_recurring_calculated` say which set of its price fields
 * applies: the calculation, or the fixed amount. The other set stays out, so a value the answer's form hides
 * never prices anything. Weight and the reference prices stand outside the switches.
 *
 * The names from when a question was an element (calcModelByElement, taxClassIdByElement ..., regardingElement)
 * are in the entry as copies, for stores' code that still reads them.
 *
 * ProductPrices and SelectionPrices make prices of this; ask them for a price.
 */
class ProductPricing implements Forgettable
{
    /** @var array<int|string, array<string, mixed>> Product id ('' for no product) => its lists */
    protected array $pricing = [];

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * A product's lists. By reference, as before: a caller that binds them by reference and changes them
     * changes what every later price of the request is worked out from.
     *
     * @param int|null $productId Null for "no product" (a question or an answer that has none): lists without
     *                            entries, kept under a key of their own (`pricing.product_`) as they always were
     * @return array<string, mixed>
     */
    #[LegacyName('ConfigboxCacheHelper::getPricingForProduct')]
    public function &getOfProduct(?int $productId): array
    {
        $memoryKey = $productId ?? '';

        if (!isset($this->pricing[$memoryKey])) {
            $this->pricing[$memoryKey] = $this->entries->remember('pricing.product_' . $productId, fn (): array => $this->build($productId));
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('pricing.product_' . $productId);
        }

        return $this->pricing[$memoryKey];
    }

    /**
     * A product's lists as the cache keeps them. Reads the tables (three statements); getOfProduct() is the
     * way to the lists. Also what the cache's check mode builds to compare an entry with.
     *
     * @return array<string, mixed>
     */
    public function build(?int $productId): array
    {
        KLog::start('populatePriceCache');

        $db = KenedoPlatform::getDb();
        $id = (int) $productId;

        // STRAIGHT_JOIN here and below: see Catalog\Questions\ProductQuestionIds
        $db->setQuery('
			SELECT STRAIGHT_JOIN answer.question_id AS question_id, answer.id AS answer_id,
					answer.calcmodel AS answer_calcmodel, answer.calcmodel_recurring AS answer_calcmodel_recurring,
					answer.calcmodel_weight AS answer_calcmodel_weight, answer.price_calculated, answer.price_recurring_calculated,
					answer.price_calculation_overrides, answer.price_recurring_calculation_overrides,
					answer.price AS answer_price, answer.price_recurring AS answer_price_recurring, answer.weight AS answer_weight,
					answer.price_overrides AS answer_price_overrides, answer.price_recurring_overrides AS answer_price_recurring_overrides,
					answer.was_price AS answer_was_price, answer.was_price_recurring AS answer_was_price_recurring,
					answer.size_mode, answer.size_length, answer.size_width, answer.size_height,
					answer.size_length_calc, answer.size_width_calc, answer.size_height_calc

			FROM `#__cbx_pages` AS p
			INNER JOIN `#__cbx_questions` AS q ON q.page_id = p.id
			INNER JOIN `#__cbx_answers` AS answer ON answer.question_id = q.id

			WHERE p.product_id = ' . $id);

        $pricing = [];

        foreach ($db->loadAssocList() as $item) {
            $answerId = $item['answer_id'];

            if (!empty($item['price_calculated'])) {
                $overrides = \json_decode((string) $item['price_calculation_overrides'], true);
                if (!empty($overrides)) {
                    $pricing['priceCalculationOverridesByAnswer'][$answerId] = $overrides;
                }

                if ($item['answer_calcmodel']) {
                    $pricing['calcModelByAnswer'][$answerId] = ['calcmodel' => (int) $item['answer_calcmodel'], 'regardingQuestion' => (int) $item['question_id']];
                }
            } else {
                if ($item['answer_price'] != 0) {
                    $pricing['priceByAnswer'][$answerId] = (float) $item['answer_price'];
                }

                $overrides = \json_decode((string) $item['answer_price_overrides'], true);
                if (!empty($overrides)) {
                    $pricing['priceOverridesByAnswer'][$answerId] = $overrides;
                }
            }

            if (!empty($item['price_recurring_calculated'])) {
                $overrides = \json_decode((string) $item['price_recurring_calculation_overrides'], true);
                if (!empty($overrides)) {
                    $pricing['priceRecurringCalculationOverridesByAnswer'][$answerId] = $overrides;
                }

                if ($item['answer_calcmodel_recurring']) {
                    $pricing['calcModelRecurringByAnswer'][$answerId] = ['calcmodelRecurring' => (int) $item['answer_calcmodel_recurring'], 'regardingQuestion' => (int) $item['question_id']];
                }
            } else {
                if ($item['answer_price_recurring'] != 0) {
                    $pricing['priceRecurringByAnswer'][$answerId] = (float) $item['answer_price_recurring'];
                }

                $overrides = \json_decode((string) $item['answer_price_recurring_overrides'], true);
                if (!empty($overrides)) {
                    $pricing['priceRecurringOverridesByAnswer'][$answerId] = $overrides;
                }
            }

            if ($item['answer_calcmodel_weight']) {
                $pricing['calcModelWeightByAnswer'][$answerId] = ['calcmodelWeight' => (int) $item['answer_calcmodel_weight'], 'regardingQuestion' => (int) $item['question_id']];
            }

            if ($item['answer_weight'] != 0) {
                $pricing['weightByAnswer'][$answerId] = (float) $item['answer_weight'];
            }

            $size = $this->getSizeEntry($item);
            if ($size !== null) {
                $pricing['sizeByAnswer'][$answerId] = $size;
            }

            if ($item['answer_was_price'] != 0) {
                $pricing['wasPriceByAnswer'][$answerId] = (float) $item['answer_was_price'];
            }

            if ($item['answer_was_price_recurring'] != 0) {
                $pricing['wasPriceRecurringByAnswer'][$answerId] = (float) $item['answer_was_price_recurring'];
            }
        }

        $db->setQuery('
		SELECT STRAIGHT_JOIN
			q.id AS question_id, q.calcmodel, q.calcmodel_recurring, q.calcmodel_weight,
			q.size_mode, q.size_length_calc, q.size_width_calc, q.size_height_calc,
			p.id AS product_id,
			p.taxclass_id, p.taxclass_recurring_id,
			p.baseprice AS product_price, p.baseprice_recurring AS product_price_recurring

		FROM `#__cbx_products` AS p
		INNER JOIN `#__cbx_pages` AS c ON c.product_id = p.id
		INNER JOIN `#__cbx_questions` AS q ON q.page_id = c.id
		WHERE p.id = ' . $id);

        foreach ($db->loadAssocList() as $item) {
            $questionId = $item['question_id'];

            if ($item['calcmodel']) {
                $pricing['calcModelByQuestion'][$questionId] = (int) $item['calcmodel'];
            }
            if ($item['calcmodel_recurring']) {
                $pricing['calcModelRecurringByQuestion'][$questionId] = (int) $item['calcmodel_recurring'];
            }
            if ($item['calcmodel_weight']) {
                $pricing['calcModelWeightByQuestion'][$questionId] = (int) $item['calcmodel_weight'];
            }
            $size = $this->getSizeEntry($item);
            if ($size !== null) {
                $pricing['sizeByQuestion'][$questionId] = $size;
            }

            $pricing['taxClassIdByQuestion'][$questionId] = $item['taxclass_id'];
            $pricing['taxClassIdByQuestionRecurring'][$questionId] = $item['taxclass_recurring_id'];
        }

        $db->setQuery('
		SELECT 
		p.id AS product_id, 
		p.baseprice AS product_price, 
		p.baseprice_recurring AS product_price_recurring,
		p.was_price AS product_was_price, 
		p.was_price_recurring AS product_was_price_recurring, 
		p.taxclass_id, 
		p.taxclass_recurring_id,
		p.baseprice_overrides,
		p.baseprice_recurring_overrides
		
		FROM `#__cbx_products` AS p
		WHERE p.id = ' . $id);

        foreach ((array) $db->loadAssocList() as $item) {
            $ownId = $item['product_id'];

            $pricing['taxClassIdByProduct'][$ownId] = $item['taxclass_id'];
            $pricing['taxClassIdByProductRecurring'][$ownId] = $item['taxclass_recurring_id'];
            $pricing['priceByProduct'][$ownId] = (float) $item['product_price'];
            $pricing['priceRecurringByProduct'][$ownId] = (float) $item['product_price_recurring'];
            $pricing['wasPriceByProduct'][$ownId] = (float) $item['product_was_price'];
            $pricing['wasPriceRecurringByProduct'][$ownId] = (float) $item['product_was_price_recurring'];

            // Made a list HERE: json_decode() gives null for what is no JSON, and the column holds '' where a
            // row was written by something else than the group price field (an import, a fixture). Every reader
            // then counted null - an error from a render path, where the product list just failed
            $pricing['priceOverridesByProduct'][$ownId] = (array) \json_decode((string) $item['baseprice_overrides'], true);
            $pricing['priceRecurringOverridesByProduct'][$ownId] = (array) \json_decode((string) $item['baseprice_recurring_overrides'], true);
        }

        // The names from when a question was an element, as copies (docs/customization/migration-to-cb4)
        $oldNames = [
            'calcModelByQuestion' => 'calcModelByElement',
            'calcModelRecurringByQuestion' => 'calcModelRecurringByElement',
            'calcModelWeightByQuestion' => 'calcModelWeightByElement',
            'taxClassIdByQuestion' => 'taxClassIdByElement',
            'taxClassIdByQuestionRecurring' => 'taxClassIdByElementRecurring',
        ];

        foreach ($oldNames as $name => $oldName) {
            if (isset($pricing[$name])) {
                $pricing[$oldName] = $pricing[$name];
            }
        }

        foreach (['calcModelByAnswer', 'calcModelRecurringByAnswer', 'calcModelWeightByAnswer'] as $list) {
            foreach ($pricing[$list] ?? [] as $answerId => $entry) {
                if (\is_array($entry) && isset($entry['regardingQuestion'])) {
                    $entry['regardingElement'] = $entry['regardingQuestion'];
                    $pricing[$list][$answerId] = $entry;
                }
            }
        }

        // Written here as well, as the loader always did (see Framework\Texts\RecordTexts::build())
        $this->entries->set('pricing.product_' . $productId, $pricing);

        KLog::stop('populatePriceCache');

        return $pricing;
    }

    /**
     * Drops the lists read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->pricing = [];
    }

    /**
     * What an answer or a question does to the size of a piece (Sales\Shipping\Parcels\ConfiguredSize), null for nothing.
     *
     * @param array<array-key, mixed> $item The size_... columns
     * @return array<string, mixed>|null mode, and per side (length, width, height) its number and <side>_calc
     */
    protected function getSizeEntry(array $item): ?array
    {
        $entry = [];
        $used = false;

        foreach (['length', 'width', 'height'] as $side) {
            $number = $item['size_' . $side] ?? 0;
            $calculation = $item['size_' . $side . '_calc'] ?? 0;
            $number = \is_numeric($number) ? (float) $number : 0.0;
            $calculation = \is_numeric($calculation) ? (int) $calculation : 0;
            $entry[$side] = $number;
            $entry[$side . '_calc'] = $calculation;
            $used = $used || $number !== 0.0 || $calculation !== 0;
        }

        if (!$used) {
            return null;
        }

        $entry['mode'] = \is_string($item['size_mode'] ?? null) ? $item['size_mode'] : 'adds';

        return $entry;
    }
}
