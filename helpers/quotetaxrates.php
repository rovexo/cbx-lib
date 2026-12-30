<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\QuoteTaxRates;

/**
 * ConfigboxQuoteTaxRates - the name from before the namespaces. follow() forwards to the service QuoteTaxRates
 * (Rovexo\CbxCore\Pricing\Tax); new code asks for that. The steps behind it (which rates count, where a quote is
 * taxed, which quotes follow) are the service's protected methods: a store changes one in its own class
 * CbxCustom\Pricing\Tax\QuoteTaxRates.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxQuoteTaxRates {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const OPEN_STATUSES = QuoteTaxRates::OPEN_STATUSES;

	/**
	 * @see QuoteTaxRates::follow()
	 * @template T
	 * @param callable(): T $change Stores or deletes the record
	 * @return T what $change returns
	 * @throws Exception what $change throws
	 */
	public static function follow(callable $change) {
		return Cbx::get(QuoteTaxRates::class)->follow($change);
	}

}
