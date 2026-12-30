<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\DiscountSplit;

/**
 * ConfigboxDiscountSplit - the name from before the namespaces. Every method forwards to the service DiscountSplit
 * (Rovexo\CbxCore\Pricing\Tax); new code asks for that. What callers always passed (amounts and rates as text, NULL)
 * is cast here; what comes back is what always came back: floats in plain arrays, the rate key as text.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxDiscountSplit {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const MINOR_UNIT_DECIMALS = DiscountSplit::MINOR_UNIT_DECIMALS;

	/**
	 * @see DiscountSplit::allocate()
	 * @return float[] key => share
	 */
	public static function allocate($amount, array $weights, $decimals = self::MINOR_UNIT_DECIMALS) {
		return Cbx::get(DiscountSplit::class)->allocate((float) $amount, array_map('floatval', $weights), (int) $decimals);
	}

	/**
	 * @see DiscountSplit::byRate()
	 * @return array[] rate key => [rate, net, discount, taxable, tax]
	 */
	public static function byRate($discount, array $netByRate, $decimals = self::MINOR_UNIT_DECIMALS) {
		return Cbx::get(DiscountSplit::class)->byRate((float) $discount, array_map('floatval', $netByRate), (int) $decimals);
	}

	/** @see DiscountSplit::lineTax() */
	public static function lineTax($net, $taxRate) {
		return Cbx::get(DiscountSplit::class)->lineTax((float) $net, (float) $taxRate);
	}

	/**
	 * @see DiscountSplit::overLines()
	 * @return array[] key => [net, tax]
	 */
	public static function overLines($discount, array $lines) {

		// Read as they always were: the net first, the tax of a line that has a net, the rate of a line that has a tax
		$amounts = array();
		foreach ($lines as $key => $line) {
			$net = (float) $line['net'];
			$tax = ($net != 0.0) ? (float) $line['tax'] : 0.0;
			$amounts[$key] = array('net' => $net, 'tax' => $tax, 'rate' => ($tax != 0.0) ? (float) $line['rate'] : 0.0);
		}

		return Cbx::get(DiscountSplit::class)->overLines((float) $discount, $amounts);
	}

	/** @see DiscountSplit::rateKey() */
	public static function rateKey($rate) {
		return Cbx::get(DiscountSplit::class)->rateKey((float) $rate);
	}

}
