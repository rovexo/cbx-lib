<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoModel;
use KenedoObserver;
use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\Currency\EcbRates;
use Rovexo\CbxCore\Pricing\Currency\ExchangeRate;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * The One-Stop Shop (OSS) return, quarterly: the figures for the store's VAT return of its sales to consumers in
 * other member states.
 *
 * THE RETURN (get()): the sales taxed at another member state's rate (documents with oss_scheme = 1, OneStopShop),
 * per member state of consumption and per rate - the taxable amount and the VAT, in EUR. Amounts in another currency
 * are converted at the ECB's rate published on the last day of the quarter (the rule of Art. 366 of the VAT
 * Directive), else the next publication; EcbRates fetches it, the store can enter one by hand.
 *
 * CORRECTIONS: an order cancelled or refunded after its quarter was reported reduces the return of the quarter in
 * which that happened, as a correction for its original quarter (Art. 61 of Regulation 282/2011 as amended). The
 * moment is the order's tax_reversed_at; a refund of some lines is a partial reversal with its own amounts per rate
 * and its own date (TaxReversals keeps both).
 *
 * Classic orders count from the moment they recorded a delivery country (migration 3.8.406); Commerce documents made
 * earlier were given theirs by that migration.
 *
 * Events:
 *   onConfigboxBuildOssReport(&$report, $year, $quarter)            the return's plain record before it is shown or exported
 *   onConfigboxOssProvisionalRate(&$rate, $currency, $periodEnd)   the rate while the period's own is not published
 */
class OssReturns
{
    public function __construct(
        protected TaxPeriods $periods,
        protected TaxReversals $reversals,
        protected EcbRates $ecbRates,
        protected DistanceSalesThreshold $threshold,
        protected CurrencyRepository $currencies,
        protected SchemaReader $schema,
        protected Database $database,
        protected StoreDays $days,
    ) {
    }

    /**
     * The One-Stop Shop return of a quarter.
     *
     * A return is PROVISIONAL while a currency of the period is converted at the latest published rate because the
     * ECB has not published the rate of the period's last day yet (or the period has not ended): the figures are
     * provisional and the return must not be filed. Nothing is stored - every read converts again, so the return
     * turns final by itself once the rate is there (fetched or entered by hand).
     *
     * Observers of onConfigboxBuildOssReport get the plain record and may change it; the return is read from the
     * record after them.
     *
     * @param int $quarter 1-4
     */
    #[LegacyName('ConfigboxTaxReport::ossReport')]
    public function get(int $year, int $quarter): OssReturn
    {
        [$from, $until] = $this->periods->getQuarterBounds($year, $quarter);
        // The store's days: the times are stored in UTC
        $first = $this->days->getStart($from);
        $last = $this->days->getEnd($until);

        $rows = [];
        $corrections = [];
        $refunds = [];
        $conversions = [];
        $documents = 0;

        foreach ($this->getDocuments($first, $last) as $doc) {
            $inPeriod = ($doc->placed >= $first && $doc->placed <= $last);
            $reversedInPeriod = ($doc->reversed !== null && $doc->reversed >= $first && $doc->reversed <= $last);

            // Placed and reversed in the same quarter: nothing to declare (refunds of some lines in between included -
            // they and the reversal of the rest add up to the whole order)
            if ($inPeriod && $reversedInPeriod) {
                continue;
            }

            $currency = strtoupper($doc->currency);
            $isForeign = ($currency !== '' && $currency !== 'EUR');

            foreach ($this->getContributions($doc, $first, $last, $inPeriod, $reversedInPeriod) as $contribution) {
                $taxable = $this->toEur($contribution['taxable'], $currency, $until, $conversions);
                $vat = $this->toEur($contribution['tax'], $currency, $until, $conversions);

                // No rate at all for the currency: left out until one is entered
                if ($taxable === null || $vat === null) {
                    continue;
                }

                $rateKey = $contribution['rate'];
                $provisional = ($isForeign && isset($conversions[$currency]) && $conversions[$currency]['provisional']);

                if ($inPeriod) {
                    $key = $doc->country . '|' . $rateKey;

                    if (!isset($rows[$key])) {
                        $rows[$key] = [
                            'country' => $doc->country, 'rate' => (float) $rateKey, 'taxable' => $taxable, 'vat' => $vat,
                            'converted' => $isForeign ? [$currency => $contribution['taxable']] : [], 'provisional' => $provisional,
                        ];
                        continue;
                    }

                    $rows[$key]['taxable'] += $taxable;
                    $rows[$key]['vat'] += $vat;
                    $rows[$key]['provisional'] = ($rows[$key]['provisional'] || $provisional);

                    if ($isForeign) {
                        $rows[$key]['converted'][$currency] = ($rows[$key]['converted'][$currency] ?? 0.0) + $contribution['taxable'];
                    }

                    continue;
                }

                // Of an earlier quarter: a correction for that quarter, and a line of its own on the screen
                $period = $this->periods->getQuarterOf($this->days->getDayOf($doc->placed));
                $day = $this->days->getDayOf($contribution['at']);
                $key = $doc->country . '|' . $rateKey . '|' . $period;

                if (!isset($corrections[$key])) {
                    $corrections[$key] = [
                        'country' => $doc->country, 'rate' => (float) $rateKey, 'period' => $period, 'taxable' => $taxable, 'vat' => $vat,
                        'provisional' => $provisional,
                    ];
                } else {
                    $corrections[$key]['taxable'] += $taxable;
                    $corrections[$key]['vat'] += $vat;
                    $corrections[$key]['provisional'] = ($corrections[$key]['provisional'] || $provisional);
                }

                $key = $doc->type . '|' . $doc->id . '|' . $rateKey . '|' . $day;

                if (!isset($refunds[$key])) {
                    $refunds[$key] = [
                        'country' => $doc->country, 'rate' => (float) $rateKey, 'period' => $period, 'taxable' => $taxable, 'vat' => $vat,
                        'type' => $doc->type, 'id' => $doc->id, 'number' => $doc->number, 'at' => $day, 'provisional' => $provisional,
                    ];
                } else {
                    $refunds[$key]['taxable'] += $taxable;
                    $refunds[$key]['vat'] += $vat;
                    $refunds[$key]['provisional'] = ($refunds[$key]['provisional'] || $provisional);
                }
            }

            $documents++;
        }

        ksort($rows);
        ksort($corrections);
        uasort($refunds, static fn (array $a, array $b): int => strcmp($a['at'] . $a['country'], $b['at'] . $b['country']));

        $report = new \stdClass();
        $report->year = $year;
        $report->quarter = $quarter;
        $report->from = $from;
        $report->until = $until;
        $report->rows = [];
        $report->corrections = [];
        $report->refunds = [];
        $report->totals = new \stdClass();
        $report->rates = [];
        $report->missingRates = [];
        $report->provisional = false;
        $report->provisionalRates = [];
        $report->documents = $documents;

        $totalTaxable = 0.0;
        $totalVat = 0.0;

        foreach ($rows as $row) {
            $sources = [];

            foreach ($row['converted'] as $code => $amount) {
                $conversion = $conversions[$code] ?? null;
                $sources[] = new OssConvertedAmount(
                    (string) $code,
                    round($amount, 2),
                    ($conversion !== null) ? $conversion['rate']->rate : null,
                    ($conversion !== null) && $conversion['provisional']
                );
            }

            $line = new OssReturnRow($row['country'], $row['rate'], round($row['taxable'], 2), round($row['vat'], 2), $sources, $row['provisional']);
            $report->rows[] = $line->toRecord();
            $totalTaxable += $line->taxable;
            $totalVat += $line->vat;
        }

        foreach ($corrections as $row) {
            $line = new OssReturnCorrection($row['country'], $row['rate'], $row['period'], round($row['taxable'], 2), round($row['vat'], 2), $row['provisional']);
            $report->corrections[] = $line->toRecord();
            $totalTaxable += $line->taxable;
            $totalVat += $line->vat;
        }

        foreach ($refunds as $row) {
            $report->refunds[] = (new OssReturnRefund(
                $row['country'],
                $row['rate'],
                $row['period'],
                round($row['taxable'], 2),
                round($row['vat'], 2),
                $row['type'],
                $row['id'],
                $row['number'],
                $row['at'],
                $row['provisional']
            ))->toRecord();
        }

        $report->totals->taxable = round($totalTaxable, 2);
        $report->totals->vat = round($totalVat, 2);

        // The rates in the order the currencies came up
        foreach ($conversions as $code => $conversion) {
            if ($conversion === null) {
                $report->missingRates[] = (string) $code;
                continue;
            }

            if ($conversion['provisional']) {
                $report->provisional = true;
                $report->provisionalRates[] = (new OssProvisionalRate((string) $code, $conversion['rate']->rate, $conversion['rate']->date, $until))->toRecord();
            }

            $report->rates[] = (new OssConversionRate(
                (string) $code,
                $conversion['rate']->rate,
                $conversion['rate']->date,
                $conversion['rate']->source,
                $conversion['provisional']
            ))->toRecord();
        }

        // An observer changes the record; one that leaves something that is no record in its place is not followed
        $observed = $this->askObservers($report, $year, $quarter);

        return OssReturn::fromRecord(is_object($observed) ? $observed : $report);
    }

    /**
     * What a provisional return says about itself (screen, files for people): the currencies converted at a rate that
     * is not the period's own yet, with the rate used and its day in the admin's date format - "USD at 1.0812 of Dec
     * 18, 2026". Not for a machine format: those write the rate's day as the format requires.
     *
     * @return string '' for a final return
     */
    #[LegacyName('ConfigboxTaxReport::provisionalCurrencies')]
    public function describeProvisionalRates(OssReturn $return): string
    {
        $parts = [];

        foreach ($return->provisionalRates as $rate) {
            $parts[] = sprintf(
                KText::_('OSS_PROVISIONAL_CURRENCY', '%1$s at %2$s of %3$s'),
                $rate->currency,
                rtrim(rtrim(number_format($rate->rate, 6, '.', ''), '0'), '.'),
                KenedoTimeHelper::getFormattedOnly($rate->date, 'date')
            );
        }

        return implode(', ', $parts);
    }

    /**
     * What a document adds to the return of a period, per rate and in its own currency: its taxes when it was placed
     * in the period, and what a reversal or a refund of some lines in the period takes back (negative).
     *
     * @param string $first datetime, the period's first second
     * @param string $last datetime, its last
     * @return list<array{rate: string, taxable: float, tax: float, at: string}> rate: with two decimals; at: the
     *                                                                           moment of a reversal, '' for a sale
     */
    protected function getContributions(OssDocument $doc, string $first, string $last, bool $inPeriod, bool $reversedInPeriod): array
    {
        // A reversal in this quarter takes back what the order still had: its taxes less the refunds of some lines
        // before it (ConfigboxOrderRefund), which are taken back on their own dates
        $taken = [];
        $contributions = [];

        foreach ($doc->partial as $part) {
            $rateKey = number_format($part['rate'], 2, '.', '');

            if ($doc->reversed !== null && $part['at'] > $doc->reversed) {
                continue;
            }

            if (!isset($taken[$rateKey])) {
                $taken[$rateKey] = ['taxable' => 0.0, 'tax' => 0.0];
            }

            $taken[$rateKey]['taxable'] += $part['taxable'];
            $taken[$rateKey]['tax'] += $part['tax'];

            if ($part['at'] >= $first && $part['at'] <= $last) {
                $contributions[] = ['rate' => $rateKey, 'taxable' => -$part['taxable'], 'tax' => -$part['tax'], 'at' => $part['at']];
            }
        }

        foreach ($doc->taxes as $tax) {
            $rateKey = number_format($tax['rate'], 2, '.', '');

            if ($inPeriod) {
                $contributions[] = ['rate' => $rateKey, 'taxable' => $tax['taxable'], 'tax' => $tax['tax'], 'at' => ''];
            }

            if ($reversedInPeriod) {
                $left = $taken[$rateKey] ?? ['taxable' => 0.0, 'tax' => 0.0];
                $contributions[] = [
                    'rate' => $rateKey, 'taxable' => -($tax['taxable'] - $left['taxable']), 'tax' => -($tax['tax'] - $left['tax']),
                    'at' => (string) $doc->reversed,
                ];
            }
        }

        return $contributions;
    }

    /**
     * An amount of a document in EUR, at the rate the return of a period converts its currency with: the ECB's of
     * the period's last day, else - not published yet - the latest one, marked provisional.
     *
     * @param string $currency ISO 4217, upper case; '' is the euro
     * @param string $until Y-m-d, the period's last day
     * @param array<array-key, array{rate: ExchangeRate, provisional: bool}|null> $conversions What the return converts
     *        with so far, by currency in the order they came up (null: no rate at all); a new currency is added
     * @return float|null Null for a currency without any rate
     */
    protected function toEur(float $amount, string $currency, string $until, array &$conversions): ?float
    {
        if ($currency === '' || $currency === 'EUR') {
            return round($amount, 2);
        }

        if (!array_key_exists($currency, $conversions)) {
            $rate = $this->ecbRates->rateForPeriodEnd($currency, $until);

            if ($rate !== null) {
                $conversions[$currency] = ['rate' => $rate, 'provisional' => false];
            } else {
                // Not published yet: the latest rate for now, marked provisional
                $rate = $this->getProvisionalRate($currency, $until);
                $conversions[$currency] = ($rate !== null) ? ['rate' => $rate, 'provisional' => true] : null;
            }
        }

        $conversion = $conversions[$currency];

        return ($conversion !== null) ? $this->ecbRates->toEur($amount, $currency, $conversion['rate']->rate) : null;
    }

    /**
     * The rate a return converts a currency with while the rate of its period's last day is not published: the latest
     * one stored (EcbRates::latestRate()). A store with a better source answers the event
     * onConfigboxOssProvisionalRate (&$rate {rate, date, source} or NULL, $currency, $periodEnd) or overrides this.
     * The figures stay marked provisional either way.
     *
     * @param string $periodEnd Y-m-d
     */
    protected function getProvisionalRate(string $currency, string $periodEnd): ?ExchangeRate
    {
        $rate = $this->askObserversForRate($this->ecbRates->latestRate($currency)?->toRecord(), $currency, $periodEnd);

        if (!$rate || !(is_object($rate) || is_array($rate))) {
            return null;
        }

        $row = new Row(is_array($rate) ? $rate : get_object_vars($rate));

        return new ExchangeRate($row->float('rate'), $row->string('date'), $row->string('source'));
    }

    /**
     * The documents of the One-Stop Shop placed or reversed in a period, each with its tax per rate in its own
     * currency.
     *
     * @param string $from datetime
     * @param string $until datetime
     * @return list<OssDocument>
     */
    protected function getDocuments(string $from, string $until): array
    {
        $docs = [];

        // Commerce orders: their tax rows (lines and the discount's), with the rows of the fees
        if ($this->schema->hasColumn('#__cbx_order', 'oss_scheme')) {
            $found = $this->database->getRows(
                'SELECT `id`, `order_number`, `taxation_country`, `currency`, `created_at`, `tax_reversed_at`, `status`
                FROM `#__cbx_order`
                WHERE `oss_scheme` = 1 AND `awaiting_payment` = 0
                AND ((`created_at` >= :from1 AND `created_at` <= :until1) OR (`tax_reversed_at` >= :from2 AND `tax_reversed_at` <= :until2)
                    OR `id` IN (' . $this->reversals->getPartialReversalSubquery('order') . ')
                )
                ORDER BY `id`',
                ['from1' => $from, 'until1' => $until, 'from2' => $from, 'until2' => $until, 'from3' => $from, 'until3' => $until]
            );

            $orders = [];
            $taxes = [];

            foreach (Row::listOf($found) as $order) {
                // Cancelled without a recorded moment (before this was tracked): never declared
                if ($order->string('status') === 'cancelled' && $order->stringOrNull('tax_reversed_at') === null) {
                    continue;
                }

                $id = $order->int('id');
                $taxRows = $this->database->getRows(
                    'SELECT `rate`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `tax` FROM `#__cbx_order_tax_rate`
                    WHERE `order_id` = :id GROUP BY `rate`',
                    ['id' => $id]
                );
                $taxes[$id] = [];

                foreach (Row::listOf($taxRows) as $row) {
                    $taxes[$id][] = ['rate' => $row->float('rate'), 'taxable' => $row->float('taxable'), 'tax' => $row->float('tax')];
                }

                $orders[$id] = $order;
            }

            // Refunds of some lines (ConfigboxOrderRefund): their own amounts, each in its own quarter
            $partials = $this->reversals->getPartialReversals('order', array_keys($orders));

            foreach ($orders as $id => $order) {
                $docs[] = new OssDocument(
                    'order',
                    $id,
                    $order->string('order_number'),
                    $order->string('taxation_country'),
                    $order->string('currency'),
                    $order->string('created_at'),
                    $order->stringOrNull('tax_reversed_at'),
                    $taxes[$id],
                    $partials[$id] ?? []
                );
            }
        }

        // Classic orders: worked out from their frozen rates, in the base currency
        if ($this->schema->hasColumn('#__cbx_classic_order_records', 'oss_scheme')) {
            // Before the query, as it always was: both may query themselves
            $model = KenedoModel::getModel('ConfigboxModelOrderrecord');
            $baseCurrency = $this->currencies->getBase();
            $base = ($baseCurrency !== null) ? $baseCurrency->code : '';

            $found = $this->database->getRows(
                'SELECT `id`, `taxation_country`, `created_on`, `tax_reversed_at`, `status` FROM `#__cbx_classic_order_records`
                WHERE `oss_scheme` = 1
                AND ((`created_on` >= :from1 AND `created_on` <= :until1 AND `status` IN (:placed)) OR (`tax_reversed_at` >= :from2 AND `tax_reversed_at` <= :until2))
                ORDER BY `id`',
                [
                    'from1' => $from, 'until1' => $until, 'from2' => $from, 'until2' => $until,
                    'placed' => array_merge($this->threshold->getClassicPlacedStatuses(), $this->reversals->getClassicStatuses()),
                ]
            );

            foreach (Row::listOf($found) as $row) {
                $id = $row->int('id');
                $order = method_exists($model, 'getOrderRecord') ? $model->getOrderRecord($id) : null;

                if (!is_object($order)) {
                    continue;
                }

                $docs[] = new OssDocument(
                    'classic',
                    $id,
                    (string) $id,
                    $row->string('taxation_country'),
                    $base,
                    $row->string('created_on'),
                    $row->stringOrNull('tax_reversed_at'),
                    $this->getClassicTaxes($order),
                    []
                );
            }
        }

        return $docs;
    }

    /**
     * A classic order's taxable amount and tax per rate, in the base currency: positions after discounts, delivery and
     * payment.
     *
     * @param object $order ConfigboxModelOrderrecord::getOrderRecord()
     * @return list<array{rate: float, taxable: float, tax: float}>
     */
    protected function getClassicTaxes(object $order): array
    {
        $record = new Row(get_object_vars($order));
        $positions = $record->raw('positions');
        // Each: rate, net, tax
        $amounts = [];

        foreach ((is_array($positions) || is_object($positions)) ? (array) $positions : [] as $position) {
            $position = Row::of((is_object($position) || is_array($position)) ? $position : null) ?? new Row([]);
            $amounts[] = [$position->float('taxRate'), $position->float('baseTotalReducedNet'), $position->float('baseTotalReducedTax')];
        }

        foreach (['delivery', 'payment'] as $name) {
            $fee = $record->raw($name);
            $fee = is_object($fee) ? new Row(get_object_vars($fee)) : null;

            if ($fee !== null && $fee->has('basePriceNet')) {
                $amounts[] = [$fee->float('taxRate'), $fee->float('basePriceNet'), $fee->float('basePriceTax')];
            }
        }

        $byRate = [];

        foreach ($amounts as [$rate, $net, $tax]) {
            if ($tax == 0.0 && $rate == 0.0) {
                continue;
            }

            $key = number_format($rate, 4, '.', '');

            if (!isset($byRate[$key])) {
                $byRate[$key] = ['rate' => $rate, 'taxable' => 0.0, 'tax' => 0.0];
            }

            $byRate[$key]['taxable'] += $net;
            $byRate[$key]['tax'] += $tax;
        }

        return array_values($byRate);
    }

    /**
     * Lets the store's observers of onConfigboxBuildOssReport have their say.
     *
     * @param mixed $report The return's plain record
     * @return mixed What they left in its place: the record itself (changed or not), unless one put something else there
     */
    protected function askObservers(mixed $report, int $year, int $quarter): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxBuildOssReport', [&$report, $year, $quarter]);

        return $report;
    }

    /**
     * Lets the store's observers of onConfigboxOssProvisionalRate have their say.
     *
     * @param mixed $rate The latest rate stored, as the record {rate, date, source}; null for none
     * @return mixed What they left in its place
     */
    protected function askObserversForRate(mixed $rate, string $currency, string $periodEnd): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxOssProvisionalRate', [&$rate, $currency, $periodEnd]);

        return $rate;
    }
}
