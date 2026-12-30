<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Commerce2FreezeService;
use Commerce2QuoteService;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\LinePrices\LinePriceTotals;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;
use stdClass;
use Throwable;

/**
 * Open quotes follow a tax rate that changes (Martin, 2026-12-20: "open quotes should get the latest tax rate").
 *
 * A quote carries its tax frozen on its lines. When the store changes the rate of a tax class, or of a country,
 * state, county or city, every quote that is not an order yet is taxed at the new rate: its lines, its totals, its
 * documents and the order made from it. The net prices and the discount stay. Orders never change.
 *
 * The models that hold rates (tax classes, countries, states, counties, cities) and the EU rate table (EuVatRates)
 * store and delete through follow(), which compares the rates before and after. Only a line that carried exactly the
 * old rate of its place gets the new one: a line without tax (export, intra-Community supply) and a line taxed some
 * other way stay as they are. A line with the rate of its state or country counts too, where its county or city has
 * another: quotes were taxed so until 4.0.2. The next change of a rate that concerns its place gives it the right one.
 *
 * An approval given for the quote stays: what was approved is the net amount (ConfigboxCommerce2Mandate::getExcess()).
 *
 * Event: onConfigboxCommerceQuoteTaxRateChanged($quoteId, $rates) - a quote was taxed anew ($rates the new rate by
 * line id). It has happened: what an observer throws is logged and changes nothing.
 *
 * A store's class changes a step by extending this one: which rates count (readRates()), the rate of a place
 * (rateFor()), where a quote is taxed (placeOf()), which quotes follow (retaxOpenQuotes(), retaxQuote()).
 */
class QuoteTaxRates
{
    /** Statuses of a quote that can still become an order - an expired one is left out by isExpired() as well */
    public const OPEN_STATUSES = ['draft', 'requested', 'sent', 'returned', 'accepted'];

    /** The places a tax class can have a rate of its own for, the most specific first */
    protected const LEVELS = ['city', 'county', 'state', 'country'];

    public function __construct(
        protected TaxComponents $components,
        protected SchemaReader $schema,
        protected Database $database,
        protected DocumentChangeTimes $changeTimes
    ) {
    }

    /**
     * Runs a change of the store's tax rates, and has the open quotes follow it.
     *
     * @param callable $change Stores or deletes the record
     * @return mixed What $change returns. What it throws goes on to the caller.
     */
    #[LegacyName('ConfigboxQuoteTaxRates::follow')]
    public function follow(callable $change): mixed
    {
        if (!$this->isActive()) {
            return $change();
        }

        $before = $this->readRates();
        $result = $change();
        $after = $this->readRates();

        if ($before != $after) {
            try {
                $this->retaxOpenQuotes($before, $after);
            } catch (Throwable $e) {
                // The rate is stored; a quote that could not follow must not undo that
                KLog::log('Taxing the open quotes at the changed tax rate failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'error');
            }
        }

        return $result;
    }

    /**
     * On every platform. On Magento too: its orders are taxed by Magento's own rules, but a ConfigBox quote is
     * taxed by the rates stored here, so it follows a change of them as on Joomla and WordPress. A store's class
     * may answer otherwise.
     */
    protected function isActive(): bool
    {
        return true;
    }

    /**
     * Every rate the store has, straight from the database (the rates of ConfigboxCacheHelper are cached).
     *
     * @return array<int, array{default: float, city: array<int, float>, county: array<int, float>, state: array<int, float>, country: array<int, float>}>
     *         By tax class: its default rate, and the rates of places by the place's id
     */
    protected function readRates(): array
    {
        $rates = [];

        // While ConfigBox is being installed neither the tables nor any quote are there
        if (!$this->schema->hasTable('#__cbx_quote') || !$this->schema->hasTable('#__cbx_tax_class_rates')) {
            return $rates;
        }

        foreach (Row::listOf($this->database->getRows('SELECT * FROM `#__cbx_tax_classes` ORDER BY `id`')) as $row) {
            $entry = $row->all();
            $entry['tax_rate'] = $row->raw('default_tax_rate');
            $rates[$row->int('id')] = ['default' => $this->combinedRate($entry), 'city' => [], 'county' => [], 'state' => [], 'country' => []];
        }

        $placeRates = $this->database->getRows('SELECT * FROM `#__cbx_tax_class_rates` WHERE `tax_rate` IS NOT NULL ORDER BY `tax_class_id`, `country_id`, `state_id`, `county_id`, `city_id`');
        foreach (Row::listOf($placeRates) as $row) {
            $taxClassId = $row->int('tax_class_id');
            foreach (self::LEVELS as $level) {
                if (!empty($row->raw($level . '_id')) && isset($rates[$taxClassId])) {
                    $rates[$taxClassId][$level][$row->int($level . '_id')] = $this->combinedRate($row->all());
                }
            }
        }

        return $rates;
    }

    /**
     * A rate with a second tax (3.8.404) is charged as both together (TaxComponents::combine()).
     *
     * @param array<array-key, mixed> $entry A tax class's or a place's row: tax_rate, tax2_rate, tax2_compound ...
     */
    protected function combinedRate(array $entry): float
    {
        return $this->components->combine($this->components->fromEntry($entry));
    }

    /**
     * The rate of a class at a place, the most specific place first (as ConfigboxPrices::findRateForPlace()).
     *
     * @param array<int, array{default: float, city: array<int, float>, county: array<int, float>, state: array<int, float>, country: array<int, float>}> $rates readRates()
     * @param array{city: int, county: int, state: int, country: int} $place Ids, 0 where not known
     * @return float|null Null when there is no such class
     */
    protected function rateFor(array $rates, int $taxClassId, array $place): ?float
    {
        if (!isset($rates[$taxClassId])) {
            return null;
        }

        foreach ($place as $level => $id) {
            if ($id !== 0 && isset($rates[$taxClassId][$level][$id])) {
                return $rates[$taxClassId][$level][$id];
            }
        }

        return $rates[$taxClassId]['default'];
    }

    /**
     * @param array<int, array{default: float, city: array<int, float>, county: array<int, float>, state: array<int, float>, country: array<int, float>}> $before readRates() before the change
     * @param array<int, array{default: float, city: array<int, float>, county: array<int, float>, state: array<int, float>, country: array<int, float>}> $after readRates() after it
     * @return list<int> The ids of the quotes that changed
     */
    protected function retaxOpenQuotes(array $before, array $after): array
    {
        $changed = [];

        $quoteIds = array_map('intval', $this->database->getColumn(
            'SELECT `id` FROM `#__cbx_quote` WHERE `converted_order_id` IS NULL AND `status` IN (:statuses) ORDER BY `id`',
            ['statuses' => self::OPEN_STATUSES]
        ));

        if ($quoteIds !== []) {
            set_time_limit(0);
        }

        foreach ($quoteIds as $quoteId) {
            try {
                if ($this->retaxQuote($quoteId, $before, $after)) {
                    $changed[] = $quoteId;
                }
            } catch (Throwable $e) {
                KLog::log('Quote ' . $quoteId . ' could not be taxed at the changed tax rate: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'error');
            }
        }

        if ($changed !== []) {
            KLog::log('A tax rate changed: ' . count($changed) . ' open quotes are taxed at the new rate (quote ids ' . implode(', ', $changed) . ').', 'debug');
        }

        return $changed;
    }

    /**
     * One open quote, taxed at the rates after the change.
     *
     * @param array<int, array{default: float, city: array<int, float>, county: array<int, float>, state: array<int, float>, country: array<int, float>}> $before
     * @param array<int, array{default: float, city: array<int, float>, county: array<int, float>, state: array<int, float>, country: array<int, float>}> $after
     * @return bool Whether a line changed
     * @throws Throwable What the database or the freezing of the lines throws, after the quote was put back
     */
    protected function retaxQuote(int $quoteId, array $before, array $after): bool
    {
        // With the database class from before the interfaces, on purpose. The transaction is ended in two ways
        // here (rolled back for a quote that does not follow, committed for one that does), which the interface's
        // transaction() cannot say; and the quote goes on as the record that class makes of a whole row (whole
        // numbers as numbers), to placeOf() and to the Commerce services that read it
        $db = KenedoPlatform::getDb();
        $db->startTransaction();

        try {
            // Locked: an acceptance going on at this moment makes its order first, and is then left alone
            $db->setPreparedQuery('SELECT * FROM `#__cbx_quote` WHERE `id` = :id FOR UPDATE', ['id' => $quoteId]);
            $quote = $db->loadObject();
            $targets = [];
            $place = ['city' => 0, 'county' => 0, 'state' => 0, 'country' => 0];

            $isOpen = is_object($quote) && empty((new Row(get_object_vars($quote)))->raw('converted_order_id'))
                && !Commerce2QuoteService::isExpired($quote);

            if ($isOpen) {
                $place = $this->placeOf($quote);
                $around = ['city' => 0, 'county' => 0, 'state' => $place['state'], 'country' => $place['country']];

                foreach ($this->linesOf($quoteId) as $line) {
                    $values = new Row(get_object_vars($line));
                    $taxClassId = (int) Commerce2FreezeService::taxClassOfLine($line);
                    $old = $this->rateFor($before, $taxClassId, $place);
                    $new = $this->rateFor($after, $taxClassId, $place);

                    if ($old === null || $new === null || $values->string('tax_status') === 'exempt') {
                        continue;
                    }

                    $oldAround = $this->rateFor($before, $taxClassId, $around) ?? 0.0;
                    $newAround = $this->rateFor($after, $taxClassId, $around) ?? 0.0;
                    $carried = $values->float('tax_rate');

                    if (
                        ($this->isSameRate($old, $new) && $this->isSameRate($oldAround, $newAround)) || $this->isSameRate($carried, $new)
                        || (!$this->isSameRate($carried, $old) && !$this->isSameRate($carried, $oldAround))
                    ) {
                        continue;
                    }

                    $targets[$values->int('id')] = $new;
                }
            }

            if ($targets === []) {
                $db->rollbackTransaction();
                return false;
            }

            Commerce2FreezeService::changeLineRates('quote', $quoteId, $targets, (string) $place['country']);
            // Asked for here and not in the constructor: every page that looks up a tax rate makes this service
            // (the resolver holds it), and only a quote that is taxed anew needs the documents' totals
            Cbx::get(LinePriceTotals::class)->refresh('quote', $quoteId);
            $this->changeTimes->touchQuoteLines(array_keys($targets));

            $db->commitTransaction();
        } catch (Throwable $e) {
            $db->rollbackTransaction();
            throw $e;
        }

        Commerce2QuoteService::tellObservers('onConfigboxCommerceQuoteTaxRateChanged', [$quoteId, $targets]);

        return true;
    }

    /**
     * @return list<object> The quote's lines as the database has them
     */
    protected function linesOf(int $quoteId): array
    {
        $lines = [];
        $found = Commerce2FreezeService::linesOf('quote', $quoteId);

        foreach (is_array($found) ? $found : [] as $line) {
            if (is_object($line)) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * Two rates that are one rate: the database keeps four decimals of a line's.
     */
    protected function isSameRate(float $rate, float $other): bool
    {
        return abs($rate - $other) < 0.0001;
    }

    /**
     * Where a quote is taxed: its own delivery address - else, for a quote that names none, the country its tax
     * rows were written for.
     *
     * @param object $quote The #__cbx_quote row
     * @return array{city: int, county: int, state: int, country: int}
     */
    protected function placeOf(object $quote): array
    {
        $place = ['city' => 0, 'county' => 0, 'state' => 0, 'country' => 0];

        if (Commerce2QuoteService::namesAddress($quote)) {
            $treatment = new Row(get_object_vars(Commerce2FreezeService::documentTreatment(new stdClass(), $quote)));

            // Northern Ireland has no country of its own here: the class's default rate (Commerce2FreezeService::placeRateFor())
            if (!empty($treatment->raw('euRules')) && $treatment->string('deliveryCountryCode') === 'XI') {
                return $place;
            }

            return [
                'city' => $treatment->int('deliveryCityId'),
                'county' => $treatment->int('deliveryCountyId'),
                'state' => $treatment->int('deliveryStateId'),
                'country' => $treatment->int('deliveryCountryId'),
            ];
        }

        $place['country'] = (int) $this->database->getValue(
            'SELECT `jurisdiction` FROM `#__cbx_quote_tax_rate` WHERE `quote_id` = :id AND `line_id` IS NOT NULL ORDER BY `id` LIMIT 1',
            ['id' => (new Row(get_object_vars($quote)))->int('id')]
        );

        return $place;
    }
}
