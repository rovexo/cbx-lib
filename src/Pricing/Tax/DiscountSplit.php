<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * How a discount on a whole document is shared out over its tax rates.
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
 * (ConfigboxModelOrderrecord, those that round per line: OrderTaxRounding) through overLines(), and
 * by Commerce 2 documents (ConfigboxDocumentDiscount).
 *
 * Nothing here asks the database or keeps anything: amounts in, amounts out. The amounts are plain arrays, as the
 * cart, the orders and the documents hold them. rateKey() and lineTax() run for every line of a document; PHP's own
 * functions are written with a backslash there (\round()), which spares the lookup in this namespace.
 */
class DiscountSplit
{
    /** Decimals of the currencies' smallest unit (no currency in the store has another). */
    public const MINOR_UNIT_DECIMALS = 2;

    /**
     * Shares an amount out in proportion to weights. Each share is rounded to $decimals; the rounding
     * remainder goes to the share with the largest weight (the first of equals), so the shares add up
     * to the amount exactly.
     *
     * @param float $amount What to share out (any sign)
     * @param array<array-key, float|int> $weights key => weight (the net each key has); keys are kept
     * @return array<array-key, float> key => share. All zero when the weights add up to zero.
     */
    #[LegacyName('ConfigboxDiscountSplit::allocate')]
    public function allocate(float $amount, array $weights, int $decimals = self::MINOR_UNIT_DECIMALS): array
    {
        $out = [];
        $total = 0.0;

        foreach ($weights as $key => $weight) {
            $out[$key] = 0.0;
            $total += $weight;
        }

        $amount = \round($amount, $decimals);

        if ($amount == 0.0 || $total == 0.0) {
            return $out;
        }

        $largestKey = null;
        $largest = 0.0;
        $sum = 0.0;

        foreach ($weights as $key => $weight) {
            $out[$key] = \round($amount * $weight / $total, $decimals);
            $sum += $out[$key];
            if ($largestKey === null || \abs($weight) > $largest) {
                $largestKey = $key;
                $largest = \abs($weight);
            }
        }

        if ($largestKey !== null) {
            $out[$largestKey] = \round($out[$largestKey] + ($amount - $sum), $decimals);
        }

        return $out;
    }

    /**
     * A document discount split over the document's tax rates.
     *
     * @param float $discount The discount, a positive amount
     * @param array<array-key, float|int> $netByRate rate key (the rate in percent, as rateKey() writes it) => net of
     *                                               the lines at that rate
     * @return array<array-key, array{rate: float, net: float, discount: float, taxable: float, tax: float}> rate key =>
     *         the rate, its net, its share of the discount, taxable (net − discount) and tax (taxable × rate)
     */
    #[LegacyName('ConfigboxDiscountSplit::byRate')]
    public function byRate(float $discount, array $netByRate, int $decimals = self::MINOR_UNIT_DECIMALS): array
    {
        $shares = $this->allocate($discount, $netByRate, $decimals);
        $out = [];

        foreach ($netByRate as $key => $net) {
            $rate = (float) $key;
            $taxable = \round($net - $shares[$key], 4);
            $out[$key] = [
                'rate' => $rate,
                'net' => \round((float) $net, 4),
                'discount' => $shares[$key],
                'taxable' => $taxable,
                'tax' => \round($taxable * $rate / 100, $decimals),
            ];
        }

        return $out;
    }

    /**
     * The tax of a line: on its whole quantity, rounded once.
     *
     * @param float $net The line's net (price times quantity)
     * @param float $taxRate Percent
     */
    #[LegacyName('ConfigboxDiscountSplit::lineTax')]
    public function lineTax(float $net, float $taxRate): float
    {
        return \round($net / 100 * $taxRate, self::MINOR_UNIT_DECIMALS);
    }

    /**
     * A discount on several lines, per line: each rate takes its share of it by net, within a rate each line by its
     * net. A rate's tax is then the tax of its reduced net (byRate()), so what comes off the lines' taxes adds up to
     * exactly what the Commerce documents take off (ConfigboxDocumentDiscount::shares()). A line whose tax rounds
     * to nothing counts as untaxed, as it does there.
     *
     * @param float $discount The discount, a negative amount
     * @param array<array-key, array{net: float|int, tax: float|int, rate: float|int}> $lines key => the line's net,
     *                                                                                    its tax and its rate (percent)
     * @return array<array-key, array{net: float, tax: float}> key => what comes off the line, both zero or negative
     */
    #[LegacyName('ConfigboxDiscountSplit::overLines')]
    public function overLines(float $discount, array $lines): array
    {
        $out = [];
        $netByRate = [];
        $taxByRate = [];
        $rates = []; // the rate itself: the key rounds it to two decimals
        $netByLine = [];

        foreach ($lines as $key => $line) {
            $out[$key] = ['net' => 0.0, 'tax' => 0.0];
            if ($line['net'] == 0.0) {
                continue;
            }
            $rateKey = $this->rateKey(($line['tax'] != 0.0) ? (float) $line['rate'] : 0.0);
            $netByRate[$rateKey] = ($netByRate[$rateKey] ?? 0.0) + $line['net'];
            $taxByRate[$rateKey] = ($taxByRate[$rateKey] ?? 0.0) + $line['tax'];
            $rates[$rateKey] = ((float) $rateKey == 0.0) ? 0.0 : (float) $line['rate'];
            $netByLine[$rateKey][$key] = (float) $line['net'];
        }

        if ($netByRate === [] || \round($discount, self::MINOR_UNIT_DECIMALS) == 0.0) {
            return $out;
        }

        foreach ($this->byRate(-$discount, $netByRate) as $rateKey => $split) {
            $taxOff = ($rates[$rateKey] != 0.0) ? $this->lineTax($split['taxable'], $rates[$rateKey]) - $taxByRate[$rateKey] : 0.0;
            $nets = $this->allocate(-$split['discount'], $netByLine[$rateKey]);
            $taxes = $this->allocate($taxOff, $netByLine[$rateKey]);
            foreach ($nets as $key => $net) {
                $out[$key] = ['net' => $net, 'tax' => $taxes[$key]];
            }
        }

        return $out;
    }

    /**
     * The key a tax rate is grouped under - two rates that print the same are one rate.
     *
     * @param float $rate Percent
     */
    #[LegacyName('ConfigboxDiscountSplit::rateKey')]
    public function rateKey(float $rate): string
    {
        return \number_format(\round($rate, 2), 2, '.', '');
    }
}
