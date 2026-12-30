<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\Currency\EuroAmounts;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * The EC Sales List (recapitulative statement): the VAT-free supplies to businesses in other member states (treatment
 * intra_eu_exempt) per customer VAT ID and period, in EUR at the document's own rate (EuroAmounts::inEur()).
 *
 * Event: onConfigboxBuildEcSalesList(&$list, $year, $period) - the list's plain record before it is shown or exported.
 */
class EcSalesLists
{
    public function __construct(
        protected TaxPeriods $periods,
        protected EuroAmounts $euro,
        protected DistanceSalesThreshold $threshold,
        protected CurrencyRepository $currencies,
        protected Countries $countries,
        protected SchemaReader $schema,
        protected Database $database,
        protected StoreDays $days,
    ) {
    }

    /**
     * The EC Sales List of a period.
     *
     * ONLY CONFIRMED VAT IDS: an order whose VAT ID VIES did not confirm when it was placed (vat_id_check_status set
     * and not `valid` - accepted unverified under the store's policy) is left out and listed in `unconfirmed`; with
     * $withUnconfirmed it counts like the others and is flagged. Orders from before VAT IDs were checked (no status)
     * count as before.
     *
     * TYPE: `goods` for every row (CBX sells goods); a store that sells services changes it in the event
     * onConfigboxBuildEcSalesList. Its observers get the plain record and may change it; the list is read from the
     * record after them.
     *
     * @param string|int $period 'Q1'..'Q4' or a month 1..12
     */
    #[LegacyName('ConfigboxTaxReport::ecSalesList')]
    public function get(int $year, string|int $period, bool $withUnconfirmed = false): EcSalesList
    {
        [$from, $until] = $this->periods->getPeriodBounds($year, $period);
        // The store's days: the times are stored in UTC
        $first = $this->days->getStart($from);
        $last = $this->days->getEnd($until);
        // Each: VAT ID, country, EUR amount, customer, what VIES said (null: not asked), document type, id, number
        $sales = [];

        $statusSelect = $this->schema->hasColumn('#__cbx_order', 'vat_id_check_status') ? '`vat_id_check_status`' : 'NULL';
        $classicStatusSelect = $this->schema->hasColumn('#__cbx_classic_order_records', 'vat_id_check_status') ? 'o.`vat_id_check_status`' : 'NULL';

        // Commerce orders: the buyer's VAT ID from the billing address the order was made with
        $orders = $this->database->getRows(
            'SELECT `id`, `order_number`, `total_net`, `currency`, `eur_rate`, `created_at`, `billing_address_snapshot`, `shipping_address_snapshot`,
                ' . $statusSelect . " AS `vat_status`
            FROM `#__cbx_order`
            WHERE `tax_treatment` = :kind AND `status` <> 'cancelled' AND `awaiting_payment` = 0 AND `created_at` >= :from AND `created_at` <= :until
            ORDER BY `id`",
            ['kind' => TaxTreatment::INTRA_EU_EXEMPT, 'from' => $first, 'until' => $last]
        );

        foreach (Row::listOf($orders) as $order) {
            $billing = $this->readAddress($order->string('billing_address_snapshot'));
            $shipping = $this->readAddress($order->string('shipping_address_snapshot'));
            // The name of whoever the VAT ID is of: the billing address when it has one, else the shipping address
            $address = ($this->filled($billing, 'tax_id') !== '') ? $billing : $shipping;
            $sales[] = [
                $this->filled($billing, 'tax_id') ?: $this->filled($shipping, 'tax_id'),
                $this->filled($billing, 'country_code') ?: $this->filled($shipping, 'country_code'),
                $this->euro->inEur($order->float('total_net'), $order->string('currency'), $order->floatOrNull('eur_rate'), $this->days->getDayOf($order->string('created_at'))),
                $this->filled($address, 'organization') ?: $this->filled($address, 'recipient_name'),
                $order->stringOrNull('vat_status'),
                'order',
                $order->int('id'),
                $order->string('order_number'),
            ];
        }

        // Classic orders
        $baseCurrency = $this->currencies->getBase();
        $base = ($baseCurrency !== null) ? $baseCurrency->code : '';
        $orders = $this->database->getRows(
            "SELECT o.`id`, o.`created_on`, u.`vat_number`, u.`billing_country_id`, SUM(op.`price_net` * op.`quantity`) AS `net`,
                TRIM(IF(u.`billing_company_name` <> '', u.`billing_company_name`, CONCAT(u.`billing_first_name`, ' ', u.`billing_last_name`))) AS `customer`, " . $classicStatusSelect . ' AS `vat_status`
            FROM `#__cbx_classic_order_records` AS o
            JOIN `#__cbx_classic_order_positions` AS op ON op.`order_id` = o.`id`
            LEFT JOIN `#__cbx_classic_order_users` AS u ON u.`order_id` = o.`id`
            WHERE o.`tax_treatment` = :kind AND o.`status` IN (:placed) AND o.`created_on` >= :from AND o.`created_on` <= :until
            GROUP BY o.`id`, o.`created_on`, u.`vat_number`, u.`billing_country_id`, `customer`, `vat_status`',
            [
                'kind' => TaxTreatment::INTRA_EU_EXEMPT, 'placed' => $this->threshold->getClassicPlacedStatuses(),
                'from' => $first, 'until' => $last,
            ]
        );

        foreach (Row::listOf($orders) as $order) {
            $country = $this->countries->getCode($order->int('billing_country_id'));
            $sales[] = [
                $order->string('vat_number'),
                $country ?? '',
                $this->euro->inEur($order->float('net'), $base, null, $this->days->getDayOf($order->string('created_on'))),
                $order->string('customer'),
                $order->stringOrNull('vat_status'),
                'classic',
                $order->int('id'),
                $order->string('id'),
            ];
        }

        $byVatId = [];
        $unconfirmed = [];

        foreach ($sales as [$vatId, $country, $amount, $customer, $status, $type, $id, $number]) {
            $vatId = strtoupper((string) preg_replace('/[\s.\-]/', '', $vatId));

            if ($vatId === '') {
                $vatId = '?';
            }

            $isUnconfirmed = ($status !== null && $status !== '' && $status !== 'valid');

            if ($isUnconfirmed) {
                $unconfirmed[] = (new EcSalesListUnconfirmed($type, $id, $number, $vatId, $customer, round($amount, 2)))->toRecord();
                if (!$withUnconfirmed) {
                    continue;
                }
            }

            if (!isset($byVatId[$vatId])) {
                $byVatId[$vatId] = ['country' => $country, 'customer' => '', 'amount' => 0.0, 'documents' => 0, 'unconfirmed' => false];
            }

            if ($byVatId[$vatId]['customer'] === '' && trim($customer) !== '') {
                $byVatId[$vatId]['customer'] = trim($customer);
            }

            $byVatId[$vatId]['amount'] += $amount;
            $byVatId[$vatId]['documents']++;
            $byVatId[$vatId]['unconfirmed'] = ($byVatId[$vatId]['unconfirmed'] || $isUnconfirmed);
        }

        ksort($byVatId);

        $list = new \stdClass();
        $list->year = $year;
        $list->period = (string) $period;
        $list->from = $from;
        $list->until = $until;
        $list->rows = [];
        $list->total = 0.0;
        $list->unconfirmed = $unconfirmed;
        $list->withUnconfirmed = $withUnconfirmed;

        foreach ($byVatId as $vatId => $row) {
            $line = new EcSalesListRow((string) $vatId, $row['country'], $row['customer'], 'goods', round($row['amount'], 2), $row['documents'], $row['unconfirmed']);
            $list->rows[] = $line->toRecord();
            $list->total += $line->amount;
        }

        $list->total = round($list->total, 2);

        // An observer changes the record; one that leaves something that is no record in its place is not followed
        $observed = $this->askObservers($list, $year, $period);

        return EcSalesList::fromRecord(is_object($observed) ? $observed : $list);
    }

    /**
     * What an EC Sales List row's type reads as.
     *
     * @param string $type goods | services | triangular
     */
    #[LegacyName('ConfigboxTaxReport::ecSalesTypeLabel')]
    public function getTypeLabel(string $type): string
    {
        return match ($type) {
            'services' => KText::_('EC_SALES_LIST_TYPE_SERVICES', 'Services'),
            'triangular' => KText::_('EC_SALES_LIST_TYPE_TRIANGULAR', 'Triangular trade'),
            default => KText::_('EC_SALES_LIST_TYPE_GOODS', 'Goods'),
        };
    }

    /**
     * @param string $snapshot An address as a Commerce order keeps it (JSON)
     * @return Row The address, empty for what is none
     */
    protected function readAddress(string $snapshot): Row
    {
        $address = json_decode($snapshot, true);

        return new Row(is_array($address) ? $address : []);
    }

    /**
     * @return string A field of an address, '' for one that is empty or not there
     */
    protected function filled(Row $address, string $name): string
    {
        return $address->raw($name) ? $address->string($name) : '';
    }

    /**
     * Lets the store's observers of onConfigboxBuildEcSalesList have their say.
     *
     * @param mixed $list The list's plain record
     * @return mixed What they left in its place: the record itself (changed or not), unless one put something else there
     */
    protected function askObservers(mixed $list, int $year, string|int $period): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxBuildEcSalesList', [&$list, $year, $period]);

        return $list;
    }
}
