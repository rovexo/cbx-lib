<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Updates\SchemaMilestones;

/**
 * The store's tax rates as entered: for each tax class its default rate, and nested below it the rates of
 * the places that have one of their own. One cache entry (`taxrates`).
 *
 *   [tax class id] => [
 *     'tax_rate' => the class's default rate, and where the columns are there: tax_name, tax2_name, tax2_rate,
 *                   tax2_compound, eu_rate_category
 *     'country_override' => [country id => [
 *        'tax_rate', (tax_name, tax2_name, tax2_rate, tax2_compound),
 *        'state_override' => [state id => [
 *           'tax_rate', ...,
 *           'county_tax_rate' => [county id => ['tax_rate', ..., 'city_tax_rate' => [city id => ['tax_rate', ...]]]],
 *        ]],
 *     ]],
 *   ]
 *
 * Every value is as the database gives it (a text, or null). A place is in here only when it has a rate of
 * its own: an empty rate (NULL) is a place without one, and the broader place's rate applies. A 0 is a rate
 * like any other.
 *
 * TaxRateResolver works a customer's rate out of this; ask it for a rate.
 */
class TaxRateTable implements Forgettable
{
    /** The columns of a second tax and of the taxes' names, where the installation has them */
    protected const EXTRAS = ['tax_name', 'tax2_name', 'tax2_rate', 'tax2_compound'];

    /** @var array<int|string, array<string, mixed>> */
    protected array $rates = [];

    public function __construct(
        protected CacheEntries $entries,
        ProcessMemory $memory,
        protected SchemaMilestones $milestones,
        protected SchemaReader $schema,
    ) {
        $memory->add($this);
    }

    /**
     * The whole table. By reference, as before: a caller that binds it by reference and changes it changes
     * what every later tax of the request is worked out from.
     *
     * A store without a single tax class is asked for again by every call.
     *
     * @return array<int|string, array<string, mixed>>
     */
    #[LegacyName('ConfigboxCacheHelper::getTaxRates')]
    public function &get(): array
    {
        if ($this->rates === []) {
            $this->rates = $this->entries->remember('taxrates', fn (): array => $this->build());
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('taxrates');
        }

        return $this->rates;
    }

    /**
     * The table as the cache keeps it. Reads the tables (five statements); get() is the way to the table.
     * Also what the cache's check mode builds to compare the entry with.
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function build(): array
    {
        $db = KenedoPlatform::getDb();

        $db->setQuery('SELECT * FROM `#__cbx_tax_classes`');
        $taxClasses = $db->loadAssocList();

        $rates = [];

        // Until migration 3.8.330 is through, an empty field and an entered 0 look the same: a 0 below the
        // country then still means "no rate", as it did when it was stored
        $zeroOnlyForCountries = $this->milestones->placeTaxRatesTellEmptyFromZero() ? '' : ' AND rates.`tax_rate` != 0';

        // The second tax of a place's rate and the taxes' names (migration 3.8.404)
        $extras = $this->schema->hasColumn('#__cbx_tax_class_rates', 'tax2_rate') ? ', rates.`tax_name`, rates.`tax2_name`, rates.`tax2_rate`, rates.`tax2_compound`' : '';

        foreach ($taxClasses as $taxClass) {
            $rates[$taxClass['id']]['tax_rate'] = $taxClass['default_tax_rate'];

            // The EU rate category came with migration 3.8.405
            foreach ([...self::EXTRAS, 'eu_rate_category'] as $key) {
                if (\array_key_exists($key, $taxClass)) {
                    $rates[$taxClass['id']][$key] = $taxClass[$key];
                }
            }
        }

        $db->setQuery('
		SELECT `tax_class_id`, `tax_rate`, `country_id`' . \str_replace('rates.', '', $extras) . '
		FROM `#__cbx_tax_class_rates` 
		WHERE `country_id` IS NOT NULL AND `tax_rate` IS NOT NULL');

        foreach ($db->loadAssocList() as $row) {
            $rates = $this->withPlaceRate($rates, $row['tax_class_id'] ?? '', $row, ['country_override' => 'country_id']);
        }

        $db->setQuery('
		SELECT rates.`tax_class_id`, rates.`tax_rate`, states.`country_id`, rates.`state_id`' . $extras . '
		FROM `#__cbx_tax_class_rates` AS rates
		LEFT JOIN `#__cbx_states` AS states ON states.id = rates.state_id
		WHERE rates.`state_id` IS NOT NULL AND rates.`tax_rate` IS NOT NULL' . $zeroOnlyForCountries);

        foreach ($db->loadAssocList() as $row) {
            $rates = $this->withPlaceRate($rates, $row['tax_class_id'] ?? '', $row, ['country_override' => 'country_id', 'state_override' => 'state_id']);
        }

        $db->setQuery('
		SELECT rates.`tax_class_id`, rates.`tax_rate`, states.`country_id`, states.id AS `state_id`, rates.`county_id`' . $extras . '
		FROM `#__cbx_tax_class_rates` AS rates
		LEFT JOIN `#__cbx_counties` AS counties ON counties.id = rates.county_id
		LEFT JOIN `#__cbx_states` AS states ON states.id = counties.state_id
		WHERE rates.`county_id` IS NOT NULL AND rates.`tax_rate` IS NOT NULL' . $zeroOnlyForCountries);

        foreach ($db->loadAssocList() as $row) {
            $rates = $this->withPlaceRate($rates, $row['tax_class_id'] ?? '', $row, ['country_override' => 'country_id', 'state_override' => 'state_id', 'county_tax_rate' => 'county_id']);
        }

        $db->setQuery('
		SELECT rates.`tax_class_id`, rates.`tax_rate`, states.`country_id`, states.id AS `state_id`, counties.id AS `county_id`, rates.`city_id`' . $extras . '
		FROM `#__cbx_tax_class_rates` AS rates
		LEFT JOIN `#__cbx_cities` AS cities ON cities.id = rates.city_id
		LEFT JOIN `#__cbx_counties` AS counties ON counties.id = cities.county_id
		LEFT JOIN `#__cbx_states` AS states ON states.id = counties.state_id
		WHERE rates.`city_id` IS NOT NULL AND rates.`tax_rate` IS NOT NULL' . $zeroOnlyForCountries);

        foreach ($db->loadAssocList() as $row) {
            // The class's id as a number here, as it always was: a rate without a class is under 0
            $rates = $this->withPlaceRate($rates, (int) $row['tax_class_id'], $row, ['country_override' => 'country_id', 'state_override' => 'state_id', 'county_tax_rate' => 'county_id', 'city_tax_rate' => 'city_id']);
        }

        // Written here as well, as the loader always did (see Framework\Texts\RecordTexts::build())
        $this->entries->set('taxrates', $rates);

        return $rates;
    }

    /**
     * Drops the table. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->rates = [];
    }

    /**
     * Puts the rate of a row's place into the table: below its tax class, and below the broader places the row
     * names. An entry that is there keeps its place and what else it holds; a broader place without a rate of
     * its own gets an entry that holds the narrower ones only.
     *
     * @param array<int|string, array<string, mixed>> $rates The table so far
     * @param array<string, string|null> $row The row of the rate
     * @param array<string, string> $path The lists to go down, each with the row's column of the place's id
     * @return array<int|string, array<string, mixed>>
     */
    protected function withPlaceRate(array $rates, int|string $taxClassId, array $row, array $path): array
    {
        $rates[$taxClassId] = $this->withRateBelow($rates[$taxClassId] ?? [], $row, $path);

        return $rates;
    }

    /**
     * @param array<string, mixed> $entry A tax class's or a place's entry so far
     * @param array<string, string|null> $row
     * @param array<string, string> $path What is left of the way down; empty at the row's own place
     * @return array<string, mixed>
     */
    protected function withRateBelow(array $entry, array $row, array $path): array
    {
        if ($path === []) {
            $entry = $this->withExtras($entry, $row);
            $entry['tax_rate'] = $row['tax_rate'] ?? null;

            return $entry;
        }

        $list = (string) \array_key_first($path);

        // Through int and back to text: NULL becomes '0', and '0' groups where 0 would append
        $id = (string) (int) ($row[$path[$list]] ?? null);

        $places = \is_array($entry[$list] ?? null) ? $entry[$list] : [];
        $place = \is_array($places[$id] ?? null) ? $places[$id] : [];

        $places[$id] = $this->withRateBelow($place, $row, \array_slice($path, 1, null, true));
        $entry[$list] = $places;

        return $entry;
    }

    /**
     * @param array<array-key, mixed> $entry A place's entry so far
     * @param array<array-key, mixed> $row The row of its rate
     * @return array<array-key, mixed> The entry with the row's second tax and names, where the row has them
     */
    protected function withExtras(array $entry, array $row): array
    {
        foreach (self::EXTRAS as $key) {
            if (\array_key_exists($key, $row)) {
                $entry[$key] = $row[$key];
            }
        }

        return $entry;
    }
}
