<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The taxes a tax rate is made of, and what they come to on an amount.
 *
 * A tax rate (the default rate of a tax class, or a country's, state's, county's or city's own rate for the class)
 * is one tax - or two: it may carry a SECOND TAX with a name, a rate and the choice whether it is charged on the net
 * (the usual way: GST 5 % + PST 7 % = 12 % of the net) or on the net plus the first tax (compounded: Quebec's QST
 * until 2013, 5 % + 9.975 % of 105 % = 15.47375 %). The first tax may carry a name too (GST, HST, VAT ...); without one
 * documents use the store's usual label (COMMERCE2_STORE_TAX_AT_RATE, "VAT %s").
 *
 * THE COMBINED RATE IS WHAT A LINE IS TAXED AT, ITS TAXES ARE ROUNDED ONE BY ONE. Prices, the cart, the classic order,
 * the Commerce lines, discounts and currencies work with one rate per line, as they always did - the combined one. But
 * a line's tax at a rate of two taxes is each tax on its own base, rounded to the cent on its own, added up (taxOn(),
 * parts()) - as Canada has it: GST is the federal tax (Excise Tax Act s. 165, rounded per s. 165.2(2): half a cent and
 * more up), PST and QST are the provinces' own, each on the price without the GST (QST since 2013). 12 % of 824.49 is
 * 98.9388, but GST 41.22 + PST 57.71 = 98.93. Like the VAT, this is done per line (DiscountSplit::lineTax()).
 * Where a document shows the tax, each tax is a line of its own with its label (split() / expand()): the sum of the
 * lines' own amounts of it, and the taxes add up to the document's tax to the cent. A rate without a second tax is
 * exactly what it was before.
 *
 * ONE TAX IS A PLAIN ARRAY {kind, name, rate, compound}: that is what a line stores as JSON (encode()), what templates
 * and API responses show and what a store's observer changes (TaxRateResolver). So the taxes come in as they are and
 * are read with care: a rate may be text, a key may be missing.
 *
 * Nothing here asks the database. Which taxes a tax class has at a place: TaxRateResolver. The key a rate is grouped
 * under comes from DiscountSplit (rateKey()), which is handed in.
 *
 * taxOn() and what it calls run for every price of a page. There, PHP's own functions are written with a backslash
 * (\round()): known at compile time, they cost less than a name PHP first looks up in this namespace.
 *
 * @see docs/technical/com_configbox_tax_treatment.md, docs/admin-guide/commerce/set-up-taxes.md
 */
class TaxComponents
{
    public const PRIMARY = 'primary';
    public const SECONDARY = 'secondary';

    public function __construct(protected DiscountSplit $discountSplit)
    {
    }

    /**
     * The taxes a tax rate entry (a place's or the tax class's own) stands for.
     *
     * @param array<array-key, mixed> $entry tax_rate, tax_name, tax2_name, tax2_rate, tax2_compound
     * @param array<array-key, mixed> $skip Kinds left out (PRIMARY, SECONDARY)
     * @return list<array{kind: string, name: string, rate: float, compound: bool}>
     */
    #[LegacyName('ConfigboxTaxRates::componentsOf')]
    public function fromEntry(array $entry, array $skip = []): array
    {
        $values = new Row($entry);
        $withFirst = !in_array(self::PRIMARY, $skip, true);
        $components = [];

        if ($withFirst) {
            $components[] = [
                'kind' => self::PRIMARY,
                'name' => trim($values->string('tax_name')),
                'rate' => $values->float('tax_rate'),
                'compound' => false,
            ];
        }

        // A second tax: a rate entered (a 0 without a name is no second tax)
        $hasSecond = $values->has('tax2_rate') && $values->raw('tax2_rate') !== ''
            && ($values->float('tax2_rate') != 0.0 || trim($values->string('tax2_name')) !== '');

        if ($hasSecond && !in_array(self::SECONDARY, $skip, true)) {
            $components[] = [
                'kind' => self::SECONDARY,
                'name' => trim($values->string('tax2_name')),
                'rate' => $values->float('tax2_rate'),
                'compound' => !empty($entry['tax2_compound']) && $withFirst,
            ];
        }

        return $components;
    }

    /**
     * The rate the taxes add up to, in percent: the first plus the second, a compounded second on the net plus the first.
     *
     * @param array<array-key, mixed> $components
     * @return float Rounded to 5 decimals
     */
    #[LegacyName('ConfigboxTaxRates::combine')]
    public function combine(array $components): float
    {
        $rate = 0.0;
        $first = 0.0;

        foreach ($components as $index => $component) {
            // Read in place, not through Row: this runs for every price of a rate with two taxes
            $own = \is_array($component) ? ($component['rate'] ?? null) : null;
            $own = \is_scalar($own) ? (float) $own : 0.0;

            if ($index === 0) {
                $first = $own;
                $rate += $own;
            } else {
                $rate += (\is_array($component) && !empty($component['compound'])) ? $own * (1 + $first / 100) : $own;
            }
        }

        return \round($rate, 5);
    }

    /**
     * Whether the components are more than the one tax of the old days (two taxes, or one with a name of its own).
     *
     * @param array<array-key, mixed>|null $components
     */
    #[LegacyName('ConfigboxTaxRates::isSplit')]
    public function isSplit(?array $components): bool
    {
        if ($components === null || count($components) === 0) {
            return false;
        }

        $first = $components[0] ?? null;

        return count($components) > 1 || (is_array($first) && isset($first['name']) && $first['name'] !== '');
    }

    /**
     * What a line stores in tax_components: null for a single tax without a name (as every line before 3.8.404).
     *
     * @param array<array-key, mixed>|null $components
     * @return string|null JSON
     */
    #[LegacyName('ConfigboxTaxRates::encode')]
    public function encode(?array $components): ?string
    {
        if ($components === null || !$this->isSplit($components)) {
            return null;
        }

        $json = json_encode(array_values($components), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return ($json === false) ? null : $json;
    }

    /**
     * @param string|null $json tax_components of a line
     * @return array<array-key, mixed>|null The taxes as they were stored
     */
    #[LegacyName('ConfigboxTaxRates::decode')]
    public function decode(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        $components = json_decode($json, true);

        return is_array($components) ? $components : null;
    }

    /**
     * Whether a line at this rate is taxed tax by tax (parts()): two taxes or more that add up to the rate. One tax, or
     * components that are not the rate (a rate changed by hand, a host's own rate), is rate x net as before.
     *
     * @param float $rate Percent, the combined rate the line is taxed at
     * @param array<array-key, mixed>|null $components
     */
    #[LegacyName('ConfigboxTaxRates::roundsSeparately')]
    public function roundsSeparately(float $rate, ?array $components): bool
    {
        return $components !== null && \count($components) > 1 && \abs($this->combine($components) - $rate) < 0.0001;
    }

    /**
     * Each tax of a net amount on its own: on the net (a compounded one on the net plus the first tax), rounded to the
     * cent half up (Excise Tax Act s. 165.2(2): under half a cent drops, half a cent and more is a cent).
     *
     * @param array<array-key, mixed> $components
     * @return list<float> The amount of each tax, in the components' order
     */
    #[LegacyName('ConfigboxTaxRates::parts')]
    public function parts(float $net, array $components): array
    {
        $out = [];
        $first = 0.0;
        $index = 0;

        foreach ($components as $component) {
            // Read in place, not through Row: this runs for every price of a rate with two taxes
            $own = \is_array($component) ? ($component['rate'] ?? null) : null;
            $own = \is_scalar($own) ? (float) $own : 0.0;
            $base = $net;

            if ($index === 0) {
                $first = $own;
            } elseif (\is_array($component) && !empty($component['compound'])) {
                $base = $this->cents($net * $first / 100) + $net;
            }

            $out[] = $this->cents($base * $own / 100);
            $index++;
        }

        return $out;
    }

    /**
     * The tax of a line: each tax on its own, rounded to the cent, added up (parts()) where the rate is made of several
     * (roundsSeparately()); else rate x net rounded to $decimals, as it always was.
     *
     * @param float $rate Percent
     * @param array<array-key, mixed>|null $components The taxes the rate is made of
     * @param int $decimals For a rate of one tax (the cart rounds to the cent, the Commerce documents to 4)
     */
    #[LegacyName('ConfigboxTaxRates::taxOn')]
    public function taxOn(float $net, float $rate, ?array $components = null, int $decimals = 2): float
    {
        if ($rate == 0.0 || $net == 0.0) {
            return 0.0;
        }

        // Asked only where the answer can be yes: this runs for every price, and most rates are one tax
        if ($components !== null && \count($components) > 1 && $this->roundsSeparately($rate, $components)) {
            return \round(\array_sum($this->parts($net, \array_values($components))), 2);
        }

        return \round($net * $rate / 100, $decimals);
    }

    /**
     * A tax amount at a combined rate, split into its taxes. Each tax but the last is its own amount: the sum of the
     * lines' own amounts of it (lineAmount, byRateOf()) where those add up to the amount, else that tax on its own of
     * the taxable amount, rounded to the cent (a discount on the document, a converted currency, lines taxed before
     * 3.8.4xx). The last is what remains, so the taxes add up to the amount exactly.
     *
     * @param float $taxable The net the tax is on
     * @param float $amount The tax at the combined rate
     * @param array<array-key, mixed> $components Each may carry lineAmount (the lines' own sum of it)
     * @return list<array{kind: mixed, name: string, rate: float, compound: bool, taxable: float, amount: float}>
     */
    #[LegacyName('ConfigboxTaxRates::split')]
    public function split(float $taxable, float $amount, array $components): array
    {
        $out = [];
        $taxes = [];

        foreach ($components as $component) {
            $taxes[] = new Row(is_array($component) ? $component : []);
        }

        $count = count($taxes);
        $first = $count ? $taxes[0]->float('rate') : 0.0;
        $rest = $amount;

        // The lines' own amounts, where every tax has one and they are what is charged
        $lineAmounts = [];
        foreach ($taxes as $tax) {
            if (!$tax->has('lineAmount')) {
                $lineAmounts = null;
                break;
            }
            $lineAmounts[] = $tax->float('lineAmount');
        }
        if ($lineAmounts !== null && abs(array_sum($lineAmounts) - $amount) > 0.00005) {
            $lineAmounts = null;
        }
        $own = $lineAmounts ?? $this->parts($taxable, array_values($components));

        foreach ($taxes as $index => $tax) {
            $base = $taxable;
            if ($index > 0 && !empty($tax->raw('compound'))) {
                $base = $taxable * (1 + $first / 100);
            }

            $share = ($index === $count - 1) ? round($rest, 4) : $own[$index];
            $rest -= $share;

            $out[] = [
                'kind' => $tax->has('kind') ? $tax->raw('kind') : ($index ? self::SECONDARY : self::PRIMARY),
                'name' => $tax->string('name'),
                'rate' => $tax->float('rate'),
                'compound' => !empty($tax->raw('compound')),
                'taxable' => round($base, 4),
                'amount' => $share,
            ];
        }

        return $out;
    }

    /**
     * Tax per rate, each rate whose lines carry several taxes replaced by those taxes (split()). For every place a
     * document shows "VAT 19 %" lines: the checkout summary, the documents, the mails, the PDFs, the API.
     *
     * @param array<array-key, array<array-key, mixed>> $byRate Rows {rate, amount, taxable?, name?, ...} as the caller has them
     * @param array<array-key, mixed> $componentsByRate rateKey (DiscountSplit::rateKey()) => components; a
     *                                                  rate missing here stays as it is
     * @return list<array<array-key, mixed>> The same rows, plus name (the tax's own name, '' for the store's usual
     *                                       one), kind and compound; rate is the tax's own rate
     */
    #[LegacyName('ConfigboxTaxRates::expand')]
    public function expand(array $byRate, array $componentsByRate): array
    {
        $out = [];

        foreach ($byRate as $row) {
            $values = new Row($row);
            $components = $componentsByRate[$this->discountSplit->rateKey($values->float('rate'))] ?? null;

            if (!is_array($components) || !$this->isSplit($components)) {
                $out[] = $row;
                continue;
            }

            $rate = $values->float('rate');
            $amount = $values->float('amount');
            $taxable = $values->has('taxable') ? $values->float('taxable') : ($rate != 0.0 ? $amount * 100 / $rate : 0.0);

            foreach ($this->split($taxable, $amount, $components) as $part) {
                $copy = $row;
                $copy['rate'] = $part['rate'];
                $copy['amount'] = $part['amount'];
                if ($values->has('taxable')) {
                    $copy['taxable'] = $part['taxable'];
                }
                if ($values->has('tax')) {
                    $copy['tax'] = $part['amount'];
                }
                $copy['name'] = $part['name'];
                $copy['kind'] = $part['kind'];
                $copy['compound'] = $part['compound'];
                $out[] = $copy;
            }
        }

        return $out;
    }

    /**
     * The components of lines by their combined rate - what expand() needs. A rate whose lines carry different sets of
     * taxes is left whole (one line with the combined rate).
     *
     * @param array<array-key, mixed> $lines Each (a record or an array) with tax_rate (or rate) and tax_components (or
     *                                       components; JSON or array). With net and tax, the components get
     *                                       lineAmount: the sum of the lines' own amounts of each tax (parts()), where
     *                                       every line of the rate was taxed tax by tax (its tax is the sum of its parts)
     * @return array<string, array<array-key, mixed>> rateKey => components (only the rates whose lines all agree)
     */
    #[LegacyName('ConfigboxTaxRates::componentsByRateOf')]
    public function byRateOf(array $lines): array
    {
        $found = [];
        $conflict = [];
        $sums = [];

        foreach ($lines as $line) {
            $values = new Row((array) $line);
            $rate = $values->has('tax_rate') ? $values->float('tax_rate') : $values->float('rate');
            $components = $values->has('tax_components') ? $values->raw('tax_components') : $values->raw('components');

            if (is_string($components)) {
                $components = $this->decode($components);
            }

            $components = (is_array($components) && $this->isSplit($components)) ? $components : null;
            $key = $this->discountSplit->rateKey($rate);

            if (isset($found[$key]) && json_encode($found[$key]) !== json_encode($components)) {
                $conflict[$key] = true;
            }
            $found[$key] = $components;

            // Each tax's own amount on this line
            if (!array_key_exists($key, $sums) || $sums[$key] !== null) {
                $parts = null;
                if ($components !== null && $values->has('net') && $values->has('tax') && $this->roundsSeparately($rate, $components)) {
                    $parts = $this->parts($values->float('net'), array_values($components));
                    if (abs(array_sum($parts) - $values->float('tax')) > 0.00005) {
                        $parts = null;
                    }
                }
                if ($parts === null) {
                    $sums[$key] = null;
                } else {
                    foreach ($parts as $index => $part) {
                        $sums[$key][$index] = ($sums[$key][$index] ?? 0.0) + $part;
                    }
                }
            }
        }

        $out = [];

        foreach ($found as $key => $components) {
            if ($components === null || isset($conflict[$key])) {
                continue;
            }
            if (!empty($sums[$key])) {
                foreach (array_keys($components) as $index) {
                    $tax = $components[$index];
                    $tax = is_array($tax) ? $tax : [];
                    $tax['lineAmount'] = round($sums[$key][$index] ?? 0.0, 2);
                    $components[$index] = $tax;
                }
            }
            $out[$key] = $components;
        }

        return $out;
    }

    /**
     * Rounded to the cent, half up - a product like 0.125 that a float holds as 0.12499... too.
     */
    protected function cents(float $amount): float
    {
        return \round(\round($amount, 6), 2);
    }
}
