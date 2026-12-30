<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\OrderTaxRounding;

/**
 * ConfigboxOrderTaxRounding - the name from before the namespaces. Every method forwards to the service
 * OrderTaxRounding (Rovexo\CbxCore\Pricing\Tax); new code asks for that. What callers always passed (numbers as text,
 * NULL) is cast here.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxOrderTaxRounding {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const PER_LINE = OrderTaxRounding::PER_LINE;
	const PER_PIECE = OrderTaxRounding::PER_PIECE;
	const SESSION_KEY = OrderTaxRounding::SESSION_KEY;

	/** @see OrderTaxRounding::isPerLine() */
	public static function isPerLine($record) {
		// What is no record (NULL, an array) never said "per line"
		return is_object($record) && Cbx::get(OrderTaxRounding::class)->isPerLine($record);
	}

	/** @see OrderTaxRounding::forNewRecord() */
	public static function forNewRecord($cartDetails, $status) {
		// What is no cart is a cart without an id and without positions, as before
		return Cbx::get(OrderTaxRounding::class)->forNewRecord(is_object($cartDetails) ? $cartDetails : new stdClass(), (int) $status);
	}

	/** @see OrderTaxRounding::adoptForOpenCheckout() */
	public static function adoptForOpenCheckout($orderId) {
		Cbx::get(OrderTaxRounding::class)->adoptForOpenCheckout((int) $orderId);
	}

}
