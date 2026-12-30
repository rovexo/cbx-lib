<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\LinePrices;

use Commerce2QuoteService;
use ConfigboxDocumentDiscount;
use KenedoObject;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Currency\DocumentTables;
use Rovexo\CbxCore\Pricing\Tax\DiscountSplit;

/**
 * THE customer copy of a sales partner's document - what the partner's customer pays, worked out in
 * one place for the pages, the PDFs, the storefront MCP, /v1/my and REST.
 *
 * Lines: the partner's price, else the store's (LinePriceLayers::getCustomerLayer()). The document discount the
 * store gives the partner is PASSED THROUGH (Martin: "The discounts on partners are passed through to their
 * customers. They see the discount and all."): the customer group's discount the cart carried
 * (cart_discount) as the same share of the customer's lines that it was of the lines at list prices,
 * plus the quote's own percentage (discount_pct) of the customer's lines - capped at their worth, split over
 * the tax rates by net share (ConfigboxDocumentDiscount::shares()). What the partner earns is not changed by
 * it (Commerce2CommissionService - commission on the buy price, overage on the difference of the unit prices,
 * both before any discount).
 *
 * What comes back are plain arrays and copies of the database rows: they go to templates, PDFs and the API's
 * answers as they are.
 *
 * @see docs/technical/com_configbox_quote_line_prices.md
 */
class PartnerCustomerPrices
{
    public function __construct(protected LinePriceLayers $layers, protected DiscountSplit $split, protected Database $database)
    {
    }

    /**
     * The figures of the customer copy.
     *
     * @param object $doc The quote or order row
     * @param array<array-key, mixed> $lines Its line rows
     * @return array{
     *     lines: array<int, array{unitNet: float, net: float, tax: float, gross: float}>,
     *     subtotal: float,
     *     discount: float,
     *     discountPct: float|null,
     *     net: float,
     *     tax: float,
     *     gross: float,
     *     taxes: array<string, array{rate: float, taxable: float, amount: float}>,
     *     discountByRate: list<array{rate: float, net: float, tax: float}>
     * } lines: line id => its figures; subtotal: the lines' net; taxes: rate key => after the discount;
     *   discountByRate: per rate the share (net) and what it takes off the tax
     */
    #[LegacyName('ConfigboxLinePrices::customerCopy')]
    public function getCopy(object $doc, array $lines): array
    {
        $byLine = [];
        $netByRate = [];
        $taxByRate = [];
        /** @var array<string, float> $rates */
        $rates = [];
        $sumNet = 0.0;
        $sumTax = 0.0;

        foreach ($lines as $line) {
            if (!\is_object($line)) {
                continue;
            }

            $row = new Row(\get_object_vars($line));
            $figures = $this->layers->getCustomerLayer($line);
            $byLine[$row->int('id')] = $figures;

            $key = $this->split->rateKey(($figures['tax'] != 0.0) ? $row->float('tax_rate') : 0.0);
            $netByRate[$key] = ($netByRate[$key] ?? 0.0) + $figures['net'];
            $taxByRate[$key] = ($taxByRate[$key] ?? 0.0) + $figures['tax'];
            $rates[$key] = ($figures['tax'] != 0.0) ? $row->float('tax_rate') : 0.0;
            $sumNet += $figures['net'];
            $sumTax += $figures['tax'];
        }

        $docRow = new Row(\get_object_vars($doc));
        $pct = $docRow->has('discount_pct') ? $docRow->float('discount_pct') : 0.0;
        $decimals = DiscountSplit::MINOR_UNIT_DECIMALS;

        if ($docRow->has('cart_discount')) {
            // The customer-group discount the cart gave the partner, frozen as an amount on the lines at list
            // prices: passed on as the same SHARE of the customer's lines - a 10 % group discount is 10 % off
            // for the customer too (Martin: "They see the discount and all"). Without the list total (a
            // document from before 3.8.205) the amount itself.
            $cart = $docRow->float('cart_discount');
            $listNet = $docRow->has('list_total_net') ? $docRow->float('list_total_net') : 0.0;
            $cartPart = ($cart != 0.0 && $listNet > 0.0) ? \round($sumNet * $cart / $listNet, $decimals) : \round($cart, $decimals);
            // The store's own discount on the quote: the same percentage of the customer's lines.
            $wanted = \round($cartPart + \round($sumNet * $pct / 100, $decimals), $decimals);
        } else {
            // From before 3.8.205: total_discount already holds the percentage's share of the store's net -
            // passed on as that amount, not counted twice.
            $wanted = \round($docRow->float('total_discount'), $decimals);
        }

        $shares = Row::of(ConfigboxDocumentDiscount::shares($wanted, $netByRate, $taxByRate)) ?? new Row([]);
        $shareRows = $shares->raw('rows');

        \ksort($rates, SORT_NUMERIC);
        $taxes = [];
        $discountByRate = [];

        foreach ($rates as $key => $rate) {
            $share = new Row((\is_array($shareRows) && isset($shareRows[$key]) && \is_array($shareRows[$key])) ? $shareRows[$key] : []);

            if ($rate != 0.0) {
                $taxes[$key] = [
                    'rate' => $rate,
                    'taxable' => \round($netByRate[$key] - $share->float('discount'), 4),
                    'amount' => \round($taxByRate[$key] + $share->float('taxOff'), 4),
                ];
            }

            if ($share->float('discount') != 0.0) {
                $discountByRate[] = ['rate' => \round($rate, 2), 'net' => \round($share->float('discount'), 2), 'tax' => \round(-$share->float('taxOff'), 2)];
            }
        }

        $net = \round($sumNet - $shares->float('discount'), 4);
        $tax = \round($sumTax + $shares->float('discountTax'), 4);

        return [
            'lines' => $byLine,
            'subtotal' => \round($sumNet, 4),
            'discount' => $shares->float('discount'),
            'discountPct' => ($pct != 0.0) ? $pct : null,
            'net' => $net,
            'tax' => $tax,
            'gross' => \round($net + $tax, 4),
            'taxes' => $taxes,
            'discountByRate' => $discountByRate,
        ];
    }

    /**
     * A document's rows as the customer of a sales partner sees them, for the storefront pages that print
     * rows (the quote page, the order page): copies of the lines with the customer's unit price, net and tax, a copy of
     * the document with its totals and the store's discount passed through (getCopy()), the tax per
     * rate, and the configurations without per-selection prices. The rows themselves are untouched.
     *
     * @param object $doc The quote or order row
     * @param array<array-key, mixed> $lines Its line rows
     * @param array<array-key, mixed> $configsByLine line id => config rows
     * @return array{doc: object, lines: array<array-key, object>, taxesByRate: list<array{name: string, rate: string, taxable: string, amount: string}>, configsByLine: array<array-key, array<array-key, object>>}
     */
    #[LegacyName('ConfigboxLinePrices::customerPricedRows')]
    public function getRows(object $doc, array $lines, array $configsByLine): array
    {
        $copy = $this->getCopy($doc, $lines);
        $copies = [];

        foreach ($lines as $key => $line) {
            if (!\is_object($line)) {
                continue;
            }

            $figures = $copy['lines'][(new Row(\get_object_vars($line)))->int('id')];

            $copies[$key] = $this->copyWith($line, [
                // The unit price too: what the store charges the partner must not reach its customer
                'unit_price_net' => $figures['unitNet'],
                'price_override_net' => null,
                'line_total_net' => $figures['net'],
                'tax_amount' => $figures['tax'],
            ]);
        }

        $docCopy = $this->copyWith($doc, [
            'total_net' => $copy['net'],
            'total_tax' => $copy['tax'],
            'total_gross' => $copy['gross'],
            'total_discount' => $copy['discount'],
        ]);

        $configs = [];

        foreach ($configsByLine as $lineId => $rows) {
            if (!\is_array($rows)) {
                continue;
            }

            foreach ($rows as $index => $config) {
                if (\is_object($config)) {
                    $configs[$lineId][$index] = $this->copyWith($config, ['price_net' => 0]);
                }
            }
        }

        return ['doc' => $docCopy, 'lines' => $copies, 'taxesByRate' => $this->taxRows($copy['taxes']), 'configsByLine' => $configs];
    }

    /**
     * A projection (Commerce2QuoteService::projectQuote() / the storefront order) as the customer of a sales
     * partner sees it: the partner's prices, else the store's; the store's discount to the partner passed
     * through (getCopy()); tax per rate at those prices after the discount.
     *
     * @param array<array-key, mixed> $projection Commerce2QuoteService::projectQuote() shape, with prices
     * @param string $docType quote | order
     * @return array<array-key, mixed>
     */
    #[LegacyName('ConfigboxLinePrices::atCustomerPrices')]
    public function project(array $projection, string $docType = 'quote'): array
    {
        if (!isset($projection['totals'])) {
            return $projection;
        }

        $ids = new Row($projection);
        $docId = ($docType === 'quote' || !$ids->has('orderId')) ? $ids->int('quoteId') : $ids->int('orderId');
        $tables = DocumentTables::of($docType);

        $doc = $this->database->getRow('SELECT * FROM `' . $tables->document . '` WHERE `id` = :id', ['id' => $docId]);
        $rows = $this->database->getRows('SELECT * FROM `' . $tables->line . '` WHERE `' . $tables->foreignKey . '` = :id', ['id' => $docId]);

        if ($doc === null) {
            return $projection;
        }

        // The rows as records, the way getCopy() takes them from everybody: every value text or NULL
        $copy = $this->getCopy(new KenedoObject($doc), \array_map(static fn (array $row): KenedoObject => new KenedoObject($row), $rows));
        $lines = $projection['lines'] ?? null;

        if (\is_array($lines)) {
            foreach ($lines as $index => $line) {
                if (!\is_array($line)) {
                    continue;
                }

                $figures = $copy['lines'][(new Row($line))->int('lineId')] ?? null;

                if ($figures === null) {
                    continue;
                }

                $line['unitPriceNet'] = $this->decimal($figures['unitNet']);
                $line['lineTotalNet'] = $this->decimal($figures['net']);
                $line['taxAmount'] = $this->decimal($figures['tax']);

                // What a single choice costs is the store's figure - it does not add up to the partner's price.
                if (isset($line['selections']) && \is_array($line['selections'])) {
                    foreach ($line['selections'] as $selectionIndex => $selection) {
                        if (\is_array($selection)) {
                            unset($selection['priceNet']);
                            $line['selections'][$selectionIndex] = $selection;
                        }
                    }
                }

                $lines[$index] = $line;
            }

            $projection['lines'] = $lines;
        }

        $projection['totals'] = [
            'net' => $this->decimal($copy['net']),
            'tax' => $this->decimal($copy['tax']),
            'taxes' => $this->taxRows($copy['taxes']),
            'gross' => $this->decimal($copy['gross']),
            'discount' => $this->decimal($copy['discount']),
            'discountByRate' => $copy['discountByRate'],
        ];

        return $projection;
    }

    /**
     * @param array<string, array{rate: float, taxable: float, amount: float}> $taxes getCopy()'s taxes
     * @return list<array{name: string, rate: string, taxable: string, amount: string}> The rows a page or an answer shows
     */
    protected function taxRows(array $taxes): array
    {
        $rows = [];

        foreach ($taxes as $tax) {
            $rate = Commerce2QuoteService::rateDecimal($tax['rate']);

            $rows[] = [
                'name' => KText::_('COMMERCE2_TAXNAME_DEFAULT'),
                'rate' => \is_string($rate) ? $rate : '',
                'taxable' => $this->decimal($tax['taxable']),
                'amount' => $this->decimal($tax['amount']),
            ];
        }

        return $rows;
    }

    /**
     * @param object $row A database row
     * @param array<string, mixed> $values Column => what the copy says instead
     * @return object A copy of the row - the row itself is untouched
     */
    protected function copyWith(object $row, array $values): object
    {
        $copy = clone $row;

        foreach ($values as $name => $value) {
            $copy->{$name} = $value;
        }

        return $copy;
    }

    /**
     * @return string A decimal string - money never travels as a JSON number (as Commerce2QuoteService::decimal())
     */
    protected function decimal(float $value, int $decimals = 2): string
    {
        return \number_format($value, $decimals, '.', '');
    }
}
