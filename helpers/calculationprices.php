<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\CalculationPrices;

/**
 * ConfigboxCalculationPrices - the name from before the namespaces. Every method forwards to the service
 * CalculationPrices (Rovexo\CbxCore\Pricing); new code asks for that. Ids that callers passed as text or NULL are
 * cast here. How the kinds of prices are found (the uses, the formulas, the code) are the service's protected
 * methods: a store changes one in its own class CbxCustom\Pricing\CalculationPrices, or says otherwise per
 * calculation with the event onConfigBoxGetCalculationPriceKinds, as before.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCalculationPrices {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * @see CalculationPrices::mayShowResult()
	 * @param int $calculationId
	 * @param int $productId The product the calculation belongs to
	 * @return bool
	 */
	public static function mayShowResult($calculationId, $productId) {
		return Cbx::get(CalculationPrices::class)->mayShowResult((int) $calculationId, (int) $productId);
	}

	/**
	 * @see CalculationPrices::getPriceKinds()
	 * @param int $calculationId
	 * @param int $productId
	 * @return string[] 'regular', 'recurring', both or none
	 */
	public static function getPriceKinds($calculationId, $productId) {
		return Cbx::get(CalculationPrices::class)->getPriceKinds((int) $calculationId, (int) $productId);
	}

	/** @see CalculationPrices::forget() */
	public static function forget() {
		Cbx::get(CalculationPrices::class)->forget();
	}

}
