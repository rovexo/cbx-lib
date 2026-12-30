<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\Currency\EuroAmounts;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\StoreRecords;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * The EUR 10,000 threshold for distance sales: how much a store sold to consumers in other member states.
 *
 * A seller in an EU member state whose cross-border sales of goods to consumers in the EU exceeded EUR 10,000 (net,
 * all member states together) in the current or the previous calendar year charges the rate of the destination
 * country (Art. 59c Directive 2006/112/EC). Below it the seller's own rate applies - unless the store is registered
 * for the One-Stop Shop anyway (OneStopShop, which asks here).
 *
 * What counts: Commerce orders (#__cbx_order) and classic orders (#__cbx_classic_order_records) of treatment `standard`
 * that recorded a delivery country in another member state (3.8.406 on), not cancelled, not reversed; each in EUR at
 * the rate frozen with it (EuroAmounts::inEur()).
 *
 * The count is kept for an hour (system variable CACHE_VAR) and for the request; forget() after an order makes the
 * next price count again. The threshold is counted whatever the store's One-Stop Shop mode is: the dashboard warns as
 * it comes near.
 *
 * Event: onConfigboxOssThresholdStatus(&$status) - a store adds sales made elsewhere ($status the plain record of a
 * DistanceSalesThresholdStatus).
 *
 * @see docs/technical/com_configbox_tax_treatment.md §5, docs/admin-guide/commerce/set-up-taxes.md
 */
class DistanceSalesThreshold
{
    /** EUR, Art. 59c(1)(c) Directive 2006/112/EC */
    public const AMOUNT_EUR = 10000;

    /** The dashboard warns from this share of the threshold on */
    public const WARN_SHARE = 0.8;

    /** The system variable the count is kept in */
    public const CACHE_VAR = 'oss_threshold_status';

    /** @var object|null The status record of this request, as the observers left it; null until asked */
    protected ?object $status = null;

    public function __construct(
        protected EuroAmounts $euro,
        protected CurrencyRepository $currencies,
        protected TaxTreatmentRules $rules,
        protected SystemVariables $systemVariables,
        protected StoreRecords $storeRecords,
        protected Countries $countries,
        protected SchemaReader $schema,
        protected Database $database,
        protected StoreDays $days,
    ) {
    }

    /**
     * @return float EUR
     */
    #[LegacyName('ConfigboxOss::getThreshold')]
    public function getAmount(): float
    {
        return (float) self::AMOUNT_EUR;
    }

    /**
     * The threshold as the store writes amounts (its currency format, the euro sign): the one way texts show it.
     */
    #[LegacyName('ConfigboxOss::getThresholdLabel')]
    public function getLabel(): string
    {
        return $this->euro->format($this->getAmount());
    }

    /**
     * Where the store stands: the net cross-border sales to consumers in the EU, this calendar year and the last one.
     * Kept for an hour (system variable), counted again after an order is placed (forget()).
     *
     * @param bool $fresh Count now
     * @return DistanceSalesThresholdStatus Its record is the same one for the whole request
     */
    #[LegacyName('ConfigboxOss::thresholdStatus')]
    public function getStatus(bool $fresh = false): DistanceSalesThresholdStatus
    {
        if ($this->status === null || $fresh) {
            $this->status = $this->determineStatus($fresh);
        }

        // Read from the record each time: code from before the namespaces may have changed it since (the test
        // automation does), and what it says now is what counts
        return DistanceSalesThresholdStatus::fromRecord($this->status);
    }

    /**
     * Whether this year's or last year's sales are above the threshold: what decides the rate of a store that is not
     * registered. The same answer as getStatus()->exceeded, without making a status for it - OneStopShop asks for
     * every treatment that is worked out.
     */
    public function isExceeded(): bool
    {
        if ($this->status === null) {
            $this->status = $this->determineStatus(false);
        }

        return (new Row(get_object_vars($this->status)))->bool('exceeded');
    }

    /**
     * After an order: the next price counts the threshold again.
     */
    #[LegacyName('ConfigboxOss::forgetThreshold')]
    public function forget(): void
    {
        $this->status = null;
        // The rate a consumer abroad pays may follow the threshold: CustomerTaxes::getRate() asks again. Asked for
        // here and not in the constructor: the customer's taxes are worked out with this service
        Cbx::get(CustomerTaxes::class)->forget();

        if ($this->schema->hasTable('#__cbx_system_vars')) {
            $this->systemVariables->set(self::CACHE_VAR, '');
        }
    }

    /**
     * The net cross-border sales to consumers in other member states in a calendar year, in EUR: Commerce orders and
     * classic orders that recorded their delivery country (3.8.406 on), not cancelled, not reversed.
     */
    #[LegacyName('ConfigboxOss::countYear')]
    public function countYear(int $year): float
    {
        return $this->countYearDetailed($year)->total;
    }

    /**
     * As countYear(), with the day the running total passed the threshold.
     */
    #[LegacyName('ConfigboxOss::countYearDetailed')]
    public function countYearDetailed(int $year): DistanceSalesYear
    {
        $store = $this->storeRecords->get();
        $country = ($store !== null) ? Row::of($this->countries->get((new Row(get_object_vars($store)))->int('country_id'))) : null;
        $storeCode = ($country !== null) ? strtoupper($country->string('country_2_code')) : '';

        if (!$this->rules->isEuCountry($storeCode)) {
            return new DistanceSalesYear(0.0, '');
        }

        $countries = array_values(array_diff(TaxTreatmentRules::EU_COUNTRIES, [$storeCode]));
        // Each sale's moment and EUR amount, to find the sale that crossed the threshold
        $sales = [];
        // The store's year: the times are stored in UTC
        $from = $this->days->getStart(sprintf('%04d-01-01', $year));
        $to = $this->days->getStart(sprintf('%04d-01-01', $year + 1));
        $total = 0.0;

        if ($this->schema->hasColumn('#__cbx_order', 'delivery_country')) {
            $orders = $this->database->getRows(
                "SELECT `total_net`, `currency`, `eur_rate`, `created_at` FROM `#__cbx_order`
                WHERE `tax_treatment` = :standard AND `delivery_country` IN (:countries) AND `status` <> 'cancelled' AND `awaiting_payment` = 0
                AND `tax_reversed_at` IS NULL AND `created_at` >= :from AND `created_at` < :to",
                ['standard' => TaxTreatment::STANDARD, 'countries' => $countries, 'from' => $from, 'to' => $to]
            );

            foreach (Row::listOf($orders) as $order) {
                $moment = $order->string('created_at');
                $eur = $this->euro->inEur($order->float('total_net'), $order->string('currency'), $order->floatOrNull('eur_rate'), $this->days->getDayOf($moment));
                $total += $eur;
                $sales[] = [$moment, $eur];
            }
        }

        if ($this->schema->hasColumn('#__cbx_classic_order_records', 'delivery_country')) {
            // Before the query, as it always was: the currencies may be read from the database
            $baseCurrency = $this->currencies->getBase();
            $base = ($baseCurrency !== null) ? $baseCurrency->code : '';
            $orders = $this->database->getRows(
                'SELECT o.`id`, o.`created_on`, o.`eur_rate`, SUM(op.`price_net` * op.`quantity`) AS `net`
                FROM `#__cbx_classic_order_records` AS o
                JOIN `#__cbx_classic_order_positions` AS op ON op.`order_id` = o.`id`
                WHERE o.`tax_treatment` = :standard AND o.`delivery_country` IN (:countries) AND o.`status` IN (:statuses)
                AND o.`tax_reversed_at` IS NULL AND o.`created_on` >= :from AND o.`created_on` < :to
                GROUP BY o.`id`, o.`created_on`, o.`eur_rate`',
                [
                    'standard' => TaxTreatment::STANDARD, 'countries' => $countries, 'statuses' => $this->getClassicPlacedStatuses(),
                    'from' => $from, 'to' => $to,
                ]
            );

            foreach (Row::listOf($orders) as $order) {
                $moment = $order->string('created_on');
                $eur = $this->euro->inEur($order->float('net'), $base, $order->floatOrNull('eur_rate'), $this->days->getDayOf($moment));
                $total += $eur;
                $sales[] = [$moment, $eur];
            }
        }

        $passedOn = '';

        if ($total > $this->getAmount()) {
            usort($sales, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
            $running = 0.0;

            foreach ($sales as $sale) {
                $running += $sale[1];
                if ($running > $this->getAmount()) {
                    $passedOn = $this->days->getDayOf($sale[0]);
                    break;
                }
            }
        }

        return new DistanceSalesYear(round($total, 2), $passedOn);
    }

    /**
     * The classic order statuses of a placed order (ordered, paid, shipped, confirmed), as the store's observers name
     * them.
     *
     * @return list<int>
     */
    #[LegacyName('ConfigboxOss::classicPlacedStatuses')]
    public function getClassicPlacedStatuses(): array
    {
        $statuses = [];

        foreach (['ordered', 'paid', 'shipped', 'confirmed'] as $type) {
            $code = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', [$type], true);
            if ($code !== null) {
                $statuses[] = is_scalar($code) ? (int) $code : 0;
            }
        }

        return $statuses ?: [2, 3, 5];
    }

    /**
     * Counts (or takes the count of the last hour) and lets the store's observers have their say.
     *
     * @return object The status record
     */
    protected function determineStatus(bool $fresh): object
    {
        $year = (int) $this->days->today();
        $kept = $fresh ? null : $this->readKeptCount($year);

        if ($kept !== null) {
            $current = $kept->float('current');
            $previous = $kept->float('previous');
            $passedOn = $kept->string('passedOn');
            $previousPassedOn = $kept->string('previousPassedOn');
            $countedAt = $kept->string('countedAt');
        } else {
            $thisYear = $this->countYearDetailed($year);
            $lastYear = $this->countYearDetailed($year - 1);
            $current = $thisYear->total;
            $previous = $lastYear->total;
            $passedOn = $thisYear->passedOn;
            $previousPassedOn = $lastYear->passedOn;
            $countedAt = gmdate('Y-m-d H:i:s');

            if ($this->schema->hasTable('#__cbx_system_vars')) {
                $this->systemVariables->set(self::CACHE_VAR, (string) json_encode([
                    'year' => $year, 'current' => $current, 'previous' => $previous,
                    'passedOn' => $passedOn, 'previousPassedOn' => $previousPassedOn, 'countedAt' => $countedAt,
                ]));
            }
        }

        $threshold = $this->getAmount();
        $current = round($current, 2);
        $previous = round($previous, 2);
        $share = ($threshold > 0) ? max($current, $previous) / $threshold : 0.0;

        $status = new \stdClass();
        $status->year = $year;
        $status->current = $current;
        $status->previous = $previous;
        $status->threshold = $threshold;
        $status->exceeded = ($current > $threshold || $previous > $threshold);
        $status->share = $share;
        $status->warn = ($share >= self::WARN_SHARE);
        $status->countedAt = $countedAt;
        // The day of the sale that took this year's (or last year's) sales past the threshold, Y-m-d or ''
        $status->passedOn = $passedOn;
        $status->previousPassedOn = $previousPassedOn;

        // An observer changes the record; one that leaves something that is no record in its place is not followed
        $observed = $this->askObservers($status);

        return is_object($observed) ? $observed : $status;
    }

    /**
     * Lets the store's observers of onConfigboxOssThresholdStatus have their say.
     *
     * @param mixed $status The status record
     * @return mixed What they left in its place: the record itself (changed or not), unless one put something else there
     */
    protected function askObservers(mixed $status): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxOssThresholdStatus', [&$status]);

        return $status;
    }

    /**
     * @return Row|null What the system variable keeps, when it is this year's and not older than an hour
     */
    protected function readKeptCount(int $year): ?Row
    {
        $kept = json_decode($this->systemVariables->get(self::CACHE_VAR) ?? '');

        if (!is_object($kept)) {
            return null;
        }

        $row = new Row(get_object_vars($kept));

        if (!$row->has('year') || $row->int('year') !== $year || !is_scalar($row->raw('countedAt'))) {
            return null;
        }

        $countedAt = strtotime($row->string('countedAt') . ' UTC');

        return ($countedAt !== false && $countedAt > time() - 3600) ? $row : null;
    }
}
