<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\LinePrices;

use Commerce2QuoteService;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\PricerNames;
use Rovexo\CbxCore\Pricing\Tax\TaxComponents;

/**
 * The three prices a quote or order line can carry, and which one a reader sees (3.8.205).
 *
 * The layers of a line (the columns are named in LinePricePermissions): list (what the product's pricing
 * calculated), approver (the store's own price), partner (what a sales partner charges ITS customer) - and
 * "store": what the store charges, the approver price, else the list price.
 *
 * WHO SEES WHICH (viewerOf()):
 *   staff (back office, pricing page, store API, webhooks)  all three
 *   the sales partner that raised the quote                 the store's price (its buy price) and its own
 *   the partner's customer                                  the partner's price, else the store's, with the
 *                                                           store's discount to the partner passed through
 *                                                           (PartnerCustomerPrices)
 *   a direct customer                                       the store's price - never the list price next
 *                                                           to an approver price
 *
 * TAX OF A LAYER: its net times the line's frozen rate, none on a line that is not taxed - the same rule
 * the line's own tax follows. The partner layer uses the store's rate as well; where the partner
 * invoices its customer under other rules (another country) its own invoice decides, not this figure.
 *
 * The figures of a layer are a plain array {unitNet, net, tax, gross} of floats, as the documents'
 * projections, the API and the templates hold them. A line is its database row.
 *
 * @see docs/technical/com_configbox_quote_line_prices.md
 */
class LinePriceLayers
{
    /** Who reads a document, for viewerOf() */
    public const VIEWER_STAFF = 'staff';
    public const VIEWER_PARTNER = 'partner';
    public const VIEWER_PARTNER_CUSTOMER = 'partner_customer';
    public const VIEWER_DIRECT = 'direct';

    /** The layers of a line, for getLayer() */
    public const LIST = 'list';
    public const APPROVER = 'approver';
    public const PARTNER = 'partner';
    public const STORE = 'store';

    public function __construct(
        protected TaxComponents $taxes,
        protected PricerNames $names,
        protected Partners $partners
    ) {
    }

    /**
     * Who reads a document, for picking the prices they see.
     *
     * @param object|null $doc A #__cbx_quote or #__cbx_order row
     * @param int|null $partyId The reader's party; null: the store (staff)
     * @return string VIEWER_STAFF | VIEWER_PARTNER | VIEWER_PARTNER_CUSTOMER | VIEWER_DIRECT
     */
    #[LegacyName('ConfigboxLinePrices::viewerOf')]
    public function viewerOf(?object $doc, ?int $partyId): string
    {
        if ($partyId === null) {
            return self::VIEWER_STAFF;
        }

        $row = Row::of($doc);

        if ($row === null || empty($row->raw('sales_partner_id'))) {
            return self::VIEWER_DIRECT;
        }

        $partner = $this->partners->getOfParty($partyId);

        if (is_object($partner) && (new Row(get_object_vars($partner)))->int('id') === $row->int('sales_partner_id')) {
            return self::VIEWER_PARTNER;
        }

        return self::VIEWER_PARTNER_CUSTOMER;
    }

    /**
     * The figures of one line in one layer.
     *
     * @param object $line A line row
     * @param string $layer LIST | APPROVER | PARTNER | STORE (what the store charges; any other text too)
     * @return array{unitNet: float, net: float, tax: float, gross: float}|null Null where the line has no such layer
     */
    #[LegacyName('ConfigboxLinePrices::lineLayer')]
    public function getLayer(object $line, string $layer): ?array
    {
        return $this->layerOf($line, new Row(get_object_vars($line)), $layer);
    }

    /**
     * What the customer of a sales partner pays for a line: the partner's price, else the store's.
     *
     * @param object $line A line row
     * @return array{unitNet: float, net: float, tax: float, gross: float}
     */
    #[LegacyName('ConfigboxLinePrices::customerLayer')]
    public function getCustomerLayer(object $line): array
    {
        $row = new Row(get_object_vars($line));

        return $this->layerOf($line, $row, self::PARTNER) ?? $this->storeLayerOf($line, $row);
    }

    /**
     * The three layers of a line for the store's readers (back office, store API, webhooks): decimal
     * strings, who set a price and when.
     *
     * @param object $line A line row
     * @return array{list: array<string, mixed>|null, approver: array<string, mixed>|null, partner: array<string, mixed>|null}
     */
    #[LegacyName('ConfigboxLinePrices::projectLayers')]
    public function project(object $line): array
    {
        $row = new Row(get_object_vars($line));

        $approver = $this->format($this->layerOf($line, $row, self::APPROVER));
        if ($approver !== null) {
            $setBy = $row->raw('approver_price_by_user_id');
            $approver['setById'] = !empty($setBy) ? $row->int('approver_price_by_user_id') : null;
            $approver['setBy'] = !empty($setBy) ? $this->names->getLinePricerName($line) : null;
            $approver['setAt'] = !empty($row->raw('approver_price_at')) ? $row->string('approver_price_at') : null;
            // Below the list price is allowed for the store, and flagged: by how much per piece.
            $gap = round($row->float('unit_price_net') - $row->float('price_override_net'), 4);
            $approver['belowList'] = ($gap > 0);
            $approver['belowListBy'] = ($gap > 0) ? $this->decimal($gap, 4) : null;
        }

        $partner = $this->format($this->layerOf($line, $row, self::PARTNER));
        if ($partner !== null) {
            $partner['enteredUnitNet'] = $this->decimal($row->float('partner_unit_price_net'), 4);
            $partner['setByPartyId'] = !empty($row->raw('partner_price_by_party_id')) ? $row->int('partner_price_by_party_id') : null;
            $partner['setAt'] = !empty($row->raw('partner_price_at')) ? $row->string('partner_price_at') : null;
        }

        return [
            'list' => $this->format($this->layerOf($line, $row, self::LIST)),
            'approver' => $approver,
            'partner' => $partner,
        ];
    }

    /**
     * What the store charges for one piece of a line: its own price, else the list price
     * (Commerce2QuoteService::effectiveUnitNet()).
     *
     * @param object $line A line row
     */
    public function getStoreUnitNet(object $line): float
    {
        $unitNet = Commerce2QuoteService::effectiveUnitNet($line);

        return \is_float($unitNet) ? $unitNet : 0.0;
    }

    /**
     * The tax of a net amount on a line: at the line's frozen rate, none on a line that is not taxed.
     *
     * @param object $line A line row
     */
    #[LegacyName('ConfigboxLinePrices::taxOf')]
    public function taxOf(object $line, float $net): float
    {
        return $this->taxOn(new Row(get_object_vars($line)), $net);
    }

    /**
     * @param object $line A line row
     * @param Row $row The same row, read with types
     * @return array{unitNet: float, net: float, tax: float, gross: float}|null
     */
    protected function layerOf(object $line, Row $row, string $layer): ?array
    {
        $quantity = \max(1, $row->int('quantity'));

        switch ($layer) {
            case self::LIST:
                $net = ($row->raw('list_line_net') !== null) ? $row->float('list_line_net') : \round($row->float('unit_price_net') * $quantity, 4);
                $tax = ($row->raw('list_tax_amount') !== null) ? $row->float('list_tax_amount') : $this->taxOn($row, $net);

                return ['unitNet' => $row->float('unit_price_net'), 'net' => $net, 'tax' => $tax, 'gross' => $net + $tax];

            case self::APPROVER:
                if ($row->raw('price_override_net') === null || $row->raw('price_override_net') === '') {
                    return null;
                }

                return [
                    'unitNet' => $row->float('price_override_net'),
                    'net' => $row->float('line_total_net'),
                    'tax' => $row->float('tax_amount'),
                    'gross' => $row->float('line_total_net') + $row->float('tax_amount'),
                ];

            case self::PARTNER:
                if ($row->raw('partner_unit_price_net') === null || $row->raw('partner_unit_price_net') === '' || $row->raw('partner_line_net') === null) {
                    return null;
                }

                return [
                    'unitNet' => \round($row->float('partner_line_net') / $quantity, 4),
                    'net' => $row->float('partner_line_net'),
                    'tax' => $row->float('partner_tax_amount'),
                    'gross' => $row->float('partner_line_gross'),
                ];

            default:
                return $this->storeLayerOf($line, $row);
        }
    }

    /**
     * What the store charges for a line: its own price, else the list price.
     *
     * @return array{unitNet: float, net: float, tax: float, gross: float}
     */
    protected function storeLayerOf(object $line, Row $row): array
    {
        return [
            'unitNet' => $this->getStoreUnitNet($line),
            'net' => $row->float('line_total_net'),
            'tax' => $row->float('tax_amount'),
            'gross' => $row->float('line_total_net') + $row->float('tax_amount'),
        ];
    }

    protected function taxOn(Row $line, float $net): float
    {
        if ($line->string('tax_status') === 'exempt' || $line->float('tax_rate') == 0.0) {
            return 0.0;
        }

        // A line whose calculated price carried no tax (a tax-free store) stays without.
        if ($line->raw('list_tax_amount') !== null && $line->float('list_tax_amount') == 0.0 && $line->raw('list_line_net') !== null && $line->float('list_line_net') != 0.0) {
            return 0.0;
        }

        // A rate of several taxes (GST + PST): each on its own, rounded to the cent (TaxComponents::taxOn())
        $components = $line->has('tax_components') ? $this->taxes->decode($line->string('tax_components')) : null;

        return $this->taxes->taxOn($net, $line->float('tax_rate'), $components, 4);
    }

    /**
     * @param array{unitNet: float, net: float, tax: float, gross: float}|null $figures
     * @return array<string, mixed>|null The figures as decimal strings
     */
    protected function format(?array $figures): ?array
    {
        if ($figures === null) {
            return null;
        }

        return [
            'unitNet' => $this->decimal($figures['unitNet'], 4),
            'net' => $this->decimal($figures['net']),
            'tax' => $this->decimal($figures['tax']),
            'gross' => $this->decimal($figures['gross']),
        ];
    }

    /**
     * @return string A decimal string - money never travels as a JSON number (as Commerce2QuoteService::decimal())
     */
    protected function decimal(float $value, int $decimals = 2): string
    {
        return \number_format($value, $decimals, '.', '');
    }
}
