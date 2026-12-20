<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxDiscountSplit — how a discount on a whole document is shared out over its tax rates.
 *
 * THE RULE. A discount D on a document whose lines are taxed at several rates reduces each rate's
 * net in proportion to that rate's share of the net total:
 *
 *     D_r   = D × net_r / net_total            (full precision, then rounded to the minor unit)
 *     tax_r = (net_r − D_r) × rate_r
 *
 * The rounded shares always add up to D exactly: what rounding leaves over (a cent or so) goes to
 * the largest share. Example: 19 % lines worth 300 and 7 % lines worth 100, discount 40 → 30 at
 * 19 % and 10 at 7 %; tax 51.30 and 6.30.
 *
 * NET IS THE BASIS, ALSO FOR GROSS-PRICED CUSTOMER GROUPS. The store keeps every price as a net
 * figure and derives gross from it (net × (1 + rate)), so the split is by net share in both modes;
 * a gross-priced group sees each share's gross as D_r × (1 + rate_r). Splitting by gross share
 * would put a different amount on each rate for the same document depending on who looks at it.
 *
 * THE MINOR UNIT. Currencies carry no decimals setting, and every amount the store prints has two
 * decimals, so shares are rounded to two decimals (MINOR_UNIT_DECIMALS).
 *
 * Used by the classic cart (ConfigboxModelCart::applyDiscountToPositions) and its orders
 * (ConfigboxModelOrderrecord, those that round per line: ConfigboxOrderTaxRounding) through overLines(), and
 * by Commerce 2 documents (ConfigboxDocumentDiscount).
 */
class ConfigboxDiscountSplit {

	/** Decimals of the currencies' smallest unit (no currency in the store has another). */
	const MINOR_UNIT_DECIMALS = 2;

	/**
	 * Shares an amount out in proportion to weights. Each share is rounded to $decimals; the rounding
	 * remainder goes to the share with the largest weight (the first of equals), so the shares add up
	 * to the amount exactly.
	 *
	 * @param float     $amount   What to share out (any sign)
	 * @param float[]   $weights  key => weight (the net each key has); keys are kept
	 * @param int       $decimals
	 * @return float[] key => share. All zero when the weights add up to zero.
	 */
	public static function allocate($amount, array $weights, $decimals = self::MINOR_UNIT_DECIMALS) {

		$out = array();
		foreach ($weights as $key => $weight) {
			$out[$key] = 0.0;
		}

		$total = 0.0;
		foreach ($weights as $weight) {
			$total += (float) $weight;
		}

		$amount = round((float) $amount, $decimals);

		if ($amount == 0.0 || $total == 0.0) {
			return $out;
		}

		$largestKey = null;
		$sum = 0.0;

		foreach ($weights as $key => $weight) {
			$out[$key] = round($amount * (float) $weight / $total, $decimals);
			$sum += $out[$key];
			if ($largestKey === null || abs((float) $weight) > abs((float) $weights[$largestKey])) {
				$largestKey = $key;
			}
		}

		$out[$largestKey] = round($out[$largestKey] + ($amount - $sum), $decimals);

		return $out;
	}

	/**
	 * A document discount split over the document's tax rates.
	 *
	 * @param float   $discount  The discount, a positive amount
	 * @param float[] $netByRate rate key (the rate in percent, as a string) => net of the lines at that rate
	 * @param int     $decimals
	 * @return array[] rate key => [rate, net, discount, taxable (net − discount), tax (taxable × rate)]
	 */
	public static function byRate($discount, array $netByRate, $decimals = self::MINOR_UNIT_DECIMALS) {

		$shares = self::allocate($discount, $netByRate, $decimals);

		$out = array();
		foreach ($netByRate as $key => $net) {
			$taxable = round((float) $net - $shares[$key], 4);
			$out[$key] = array(
				'rate'     => (float) $key,
				'net'      => round((float) $net, 4),
				'discount' => $shares[$key],
				'taxable'  => $taxable,
				'tax'      => round($taxable * (float) $key / 100, $decimals),
			);
		}

		return $out;
	}

	/**
	 * The tax of a line: on its whole quantity, rounded once.
	 *
	 * @param float $net     The line's net (price times quantity)
	 * @param float $taxRate percent
	 * @return float
	 */
	public static function lineTax($net, $taxRate) {
		return round((float) $net / 100 * (float) $taxRate, self::MINOR_UNIT_DECIMALS);
	}

	/**
	 * A discount on several lines, per line: each rate takes its share of it by net, within a rate each line by its
	 * net. A rate's tax is then the tax of its reduced net (byRate()), so what comes off the lines' taxes adds up to
	 * exactly what the Commerce documents take off (ConfigboxDocumentDiscount::shares()). A line whose tax rounds
	 * to nothing counts as untaxed, as it does there.
	 *
	 * @param float   $discount The discount, a negative amount
	 * @param array[] $lines    key => [net, tax, rate]
	 * @return array[] key => [net, tax], both zero or negative
	 */
	public static function overLines($discount, array $lines) {

		$out = array();
		$netByRate = array();
		$taxByRate = array();
		$rates = array(); // the rate itself: the key rounds it to two decimals
		$netByLine = array();

		foreach ($lines as $key => $line) {
			$out[$key] = array('net' => 0.0, 'tax' => 0.0);
			if ((float) $line['net'] == 0.0) {
				continue;
			}
			$rateKey = self::rateKey(((float) $line['tax'] != 0.0) ? $line['rate'] : 0);
			$netByRate[$rateKey] = (isset($netByRate[$rateKey]) ? $netByRate[$rateKey] : 0.0) + (float) $line['net'];
			$taxByRate[$rateKey] = (isset($taxByRate[$rateKey]) ? $taxByRate[$rateKey] : 0.0) + (float) $line['tax'];
			$rates[$rateKey] = (float) $rateKey == 0.0 ? 0.0 : (float) $line['rate'];
			$netByLine[$rateKey][$key] = (float) $line['net'];
		}

		if (!$netByRate || round((float) $discount, self::MINOR_UNIT_DECIMALS) == 0.0) {
			return $out;
		}

		foreach (self::byRate(-(float) $discount, $netByRate) as $rateKey => $split) {
			$taxOff = ($rates[$rateKey] != 0.0) ? self::lineTax($split['taxable'], $rates[$rateKey]) - $taxByRate[$rateKey] : 0.0;
			$nets = self::allocate(-$split['discount'], $netByLine[$rateKey]);
			$taxes = self::allocate($taxOff, $netByLine[$rateKey]);
			foreach ($nets as $key => $net) {
				$out[$key] = array('net' => $net, 'tax' => $taxes[$key]);
			}
		}

		return $out;
	}

	/**
	 * The key a tax rate is grouped under - two rates that print the same are one rate.
	 *
	 * @param float $rate percent
	 * @return string
	 */
	public static function rateKey($rate) {
		return number_format(round((float) $rate, 2), 2, '.', '');
	}

}
