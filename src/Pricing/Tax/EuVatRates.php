<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use KenedoPlatform;
use KText;
use Locale;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;
use stdClass;

/**
 * The VAT rates of the 27 EU member states, by rate category, with the date each takes effect.
 *
 * A tax class may name an EU rate category (standard, reduced ...; #__cbx_tax_classes.eu_rate_category). Where
 * the class has no rate of its own for the delivery country (a country's, state's, county's or city's rate always
 * wins), the country's rate of that category is taken from this table (ConfigboxTaxRates::resolve()). A class without
 * a category never reads it - stores that set their rates by hand keep them exactly.
 *
 * The table (#__cbx_eu_vat_rate) is seeded by migration 3.8.405 from helpers/data/eu_vat_rates.php (its sources and
 * their dates are in that file) and kept up to date by later migrations; the store edits it under Settings - EU VAT
 * rates. A row with a valid_from date in the future is a scheduled change: it applies from that day on.
 *
 * A country without a rate of the category (not every state has a super-reduced or a parking rate) gets its standard
 * rate - never less than due; the setup checklist names the gaps (gaps()) so the store enters the country's rate.
 */
class EuVatRates
{
    public const STANDARD = 'standard';
    public const REDUCED = 'reduced';
    public const REDUCED_LOW = 'reduced_low';
    public const SUPER_REDUCED = 'super_reduced';
    public const ZERO = 'zero';
    public const PARKING = 'parking';

    public const CATEGORIES = [self::STANDARD, self::REDUCED, self::REDUCED_LOW, self::SUPER_REDUCED, self::ZERO, self::PARKING];

    /** The member states (Greece as GR - the table uses ISO codes, not the VAT prefix EL) */
    public const COUNTRIES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT',
        'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
    ];

    /** @var array<string, array<string, list<EuVatRate>>>|null The table by country and category, the latest valid_from first */
    protected ?array $rows = null;

    public function __construct(
        protected QuoteTaxRates $quoteTaxRates,
        protected Countries $countries,
        protected CachePurge $cachePurge,
        protected SchemaReader $schema,
        protected Database $database,
        protected StoreDays $days,
    ) {
    }

    /**
     * The categories with their labels, for the tax class form.
     *
     * @param bool $withNone With '' first: the class does not use the table
     * @return array<string, string> Category => label
     */
    #[LegacyName('ConfigboxEuVatRates::getCategoryChoices')]
    public function getCategoryChoices(bool $withNone = true): array
    {
        $choices = [];

        if ($withNone) {
            $choices[''] = KText::_('EU_RATE_CATEGORY_NONE', 'Not used - the rates entered here and for the countries apply');
        }

        $choices[self::STANDARD] = KText::_('EU_RATE_CATEGORY_STANDARD', 'Standard rate');
        $choices[self::REDUCED] = KText::_('EU_RATE_CATEGORY_REDUCED', 'Reduced rate');
        $choices[self::REDUCED_LOW] = KText::_('EU_RATE_CATEGORY_REDUCED_LOW', 'Second reduced rate (the lower one)');
        $choices[self::SUPER_REDUCED] = KText::_('EU_RATE_CATEGORY_SUPER_REDUCED', 'Super-reduced rate');
        $choices[self::ZERO] = KText::_('EU_RATE_CATEGORY_ZERO', 'Zero rate');
        $choices[self::PARKING] = KText::_('EU_RATE_CATEGORY_PARKING', 'Parking rate');

        return $choices;
    }

    /**
     * The rate of a category in a member state on a day.
     *
     * @param string $countryCode ISO alpha-2 (GR for Greece)
     * @param string $category One of CATEGORIES
     * @param string $date Y-m-d, today if empty
     * @return float|null Null for a country that is not a member state (or a table without rows for it); a missing
     *                    category falls back to the standard rate
     */
    #[LegacyName('ConfigboxEuVatRates::rateFor')]
    public function rateFor(string $countryCode, string $category, string $date = ''): ?float
    {
        $countryCode = strtoupper($countryCode);
        $date = ($date !== '') ? substr($date, 0, 10) : $this->days->today();

        $rate = $this->findRate($countryCode, $category, $date) ?? $this->findRate($countryCode, self::STANDARD, $date);

        return $rate?->rate;
    }

    /**
     * The member states that have no rate of a category on a day (they are charged their standard rate).
     *
     * @param string $date Y-m-d, today if empty
     * @return list<string> ISO codes
     */
    #[LegacyName('ConfigboxEuVatRates::gaps')]
    public function gaps(string $category, string $date = ''): array
    {
        $date = ($date !== '') ? $date : $this->days->today();
        $gaps = [];

        foreach (self::COUNTRIES as $code) {
            if ($this->findRate($code, $category, $date) === null) {
                $gaps[] = $code;
            }
        }

        return $gaps;
    }

    /**
     * Rate changes that take effect after today, for the dashboard and the setup checklist.
     *
     * @return list<EuVatRate>
     */
    #[LegacyName('ConfigboxEuVatRates::scheduledChanges')]
    public function scheduledChanges(): array
    {
        $today = $this->days->today();
        $changes = [];

        foreach ($this->getRows() as $categories) {
            foreach ($categories as $rates) {
                foreach ($rates as $rate) {
                    if ($rate->validFrom > $today) {
                        $changes[] = $rate;
                    }
                }
            }
        }

        return $changes;
    }

    /**
     * Forgets the rows read in this request (after the table changed).
     */
    #[LegacyName('ConfigboxEuVatRates::forget')]
    public function forget(): void
    {
        $this->rows = null;
        // Asked for here and not in the constructor: the resolver holds this service
        Cbx::get(TaxRateResolver::class)->forget();
    }

    /**
     * Writes the shipped rates (helpers/data/eu_vat_rates.php) into the table: a row the store has not changed is
     * brought up to date, one it changed (is_seed = 0) is kept. Used by the migrations that ship rates.
     *
     * @param array<array-key, array<array-key, mixed>|object> $rates Rows: country_code, category, rate, valid_from, note
     * @param string $source What the rows were taken from, with its date
     * @return int Rows written
     */
    #[LegacyName('ConfigboxEuVatRates::seed')]
    public function seed(array $rates, string $source): int
    {
        $written = 0;

        foreach (Row::listOf($rates) as $rate) {
            $existing = Row::of($this->database->getRow(
                'SELECT `id`, `rate`, `is_seed` FROM `#__cbx_eu_vat_rate` WHERE `country_code` = :country AND `category` = :category AND `valid_from` = :from',
                ['country' => $rate->string('country_code'), 'category' => $rate->string('category'), 'from' => $rate->string('valid_from')]
            ));

            if ($existing !== null && $existing->int('is_seed') === 0) {
                continue;
            }

            $row = new stdClass();
            $row->country_code = strtoupper($rate->string('country_code'));
            $row->category = $rate->string('category');
            $row->rate = $rate->float('rate');
            $row->valid_from = $rate->string('valid_from');
            $row->note = $rate->stringOrNull('note');
            $row->source = $source;
            $row->is_seed = 1;

            if ($existing !== null) {
                $row->id = $existing->int('id');
            }

            $this->writeSeedRow($row, $existing !== null);
            $written++;
        }

        $this->forget();

        return $written;
    }

    /**
     * A member state's name for the EU rate screens: its short name in the reader's language as PHP's intl knows it
     * ("Czechia", "Slovakia" - the names the EU uses), in English too. The store's country list may hold older long
     * forms ("Czech Republic", "Slovakia (Slovak Republic)"); those stay the store's for addresses and documents.
     * Without intl, the store's name; without that, the code.
     *
     * @param string $code ISO 3166-1 alpha-2
     */
    #[LegacyName('ConfigboxEuVatRates::memberStateName')]
    public function memberStateName(string $code): string
    {
        $code = strtoupper($code);
        $name = $this->getIntlName($code);

        if ($name !== '' && $name !== $code) {
            return $name;
        }

        $countryId = $this->countries->getIdByCode($code) ?? 0;
        $name = ($countryId !== 0) ? $this->countries->getName($countryId) : '';

        return ($name !== '') ? $name : $code;
    }

    /**
     * The EU rates as one tax class sees them (Settings - Tax classes - EU rates, view admintaxclasseurates): per member
     * state the current standard and reduced rates, the shipped rate of the class's category, the class's own rate for
     * the country (an override - #__cbx_tax_class_rates with only the country set, which ConfigboxTaxRates::
     * resolve() prefers to the table) and the next scheduled change of the category's rate.
     *
     * Observers of onConfigboxBuildTaxClassEuRates get the plain record and may change it; the table is read from
     * the record after them.
     */
    #[LegacyName('ConfigboxEuVatRates::getClassTable')]
    public function getClassTable(int $classId): EuVatClassTable
    {
        $category = $this->getClassCategory($classId);
        $usedCategory = ($category !== '') ? $category : self::STANDARD;
        $rows = $this->getRows();
        $today = $this->days->today();

        // Names and ids first: they query, and a query between preparing and loading would replace the prepared one
        $countries = [];
        foreach (self::COUNTRIES as $code) {
            $countries[$code] = [
                'id' => $this->countries->getIdByCode($code) ?? 0,
                'name' => $this->memberStateName($code),
            ];
        }

        $overrides = $this->getClassOverrides($classId);

        uasort($countries, static fn (array $a, array $b): int => strcoll($a['name'], $b['name']));

        $records = [];
        foreach ($countries as $code => $country) {
            $used = $this->findRate($code, $usedCategory, $today) ?? $this->findRate($code, self::STANDARD, $today);
            $standard = $this->findRate($code, self::STANDARD, $today);

            $reduced = [];
            foreach ([self::REDUCED_LOW, self::REDUCED] as $reducedCategory) {
                $rate = $this->findRate($code, $reducedCategory, $today);
                if ($rate !== null) {
                    $reduced[] = $rate->rate;
                }
            }
            sort($reduced);

            // The next change: the earliest row that is not valid yet
            $change = null;
            foreach ($rows[$code][$usedCategory] ?? [] as $rate) {
                if ($rate->validFrom > $today && ($change === null || $rate->validFrom < $change->validFrom)) {
                    $change = $rate;
                }
            }

            $countryId = $country['id'];
            $records[] = (object) [
                'code' => $code,
                'name' => $country['name'],
                'countryId' => $countryId,
                'standard' => $standard?->rate,
                'reduced' => $reduced,
                'categoryRate' => $used?->rate,
                'validFrom' => ($used !== null) ? $used->validFrom : '',
                'override' => ($countryId !== 0 && isset($overrides[$countryId])) ? $overrides[$countryId] : null,
                'change' => ($change !== null) ? (object) ['rate' => $change->rate, 'validFrom' => $change->validFrom] : null,
            ];
        }

        $table = (object) ['classId' => $classId, 'category' => $category, 'rows' => $records];
        KenedoObserver::triggerEvent('onConfigboxBuildTaxClassEuRates', [&$table]);

        return EuVatClassTable::fromRecord($table);
    }

    /**
     * @return string The class's EU rate category, '' for none
     */
    #[LegacyName('ConfigboxEuVatRates::getClassCategory')]
    public function getClassCategory(int $classId): string
    {
        if (!$this->schema->hasColumn('#__cbx_tax_classes', 'eu_rate_category')) {
            return '';
        }

        return (string) $this->database->getValue('SELECT `eu_rate_category` FROM `#__cbx_tax_classes` WHERE `id` = :id', ['id' => $classId]);
    }

    /**
     * The class's own rates for whole countries.
     *
     * @return array<int, float> Country id => rate
     */
    #[LegacyName('ConfigboxEuVatRates::getClassOverrides')]
    public function getClassOverrides(int $classId): array
    {
        $rows = $this->database->getRows(
            'SELECT `country_id`, `tax_rate` FROM `#__cbx_tax_class_rates`
            WHERE `tax_class_id` = :id AND `country_id` IS NOT NULL AND `state_id` IS NULL AND `county_id` IS NULL AND `city_id` IS NULL AND `tax_rate` IS NOT NULL',
            ['id' => $classId]
        );
        $overrides = [];

        foreach (Row::listOf($rows) as $row) {
            $overrides[$row->int('country_id')] = $row->float('tax_rate');
        }

        return $overrides;
    }

    /**
     * Sets the EU rate category a class uses ('' for none). Open quotes follow (ConfigboxQuoteTaxRates).
     *
     * @param string $category One of CATEGORIES or ''
     * @return bool False for an unknown category
     */
    #[LegacyName('ConfigboxEuVatRates::setClassCategory')]
    public function setClassCategory(int $classId, string $category): bool
    {
        if ($category !== '' && !in_array($category, self::CATEGORIES, true)) {
            return false;
        }

        $this->quoteTaxRates->follow(function () use ($classId, $category): void {
            $this->database->run(
                'UPDATE `#__cbx_tax_classes` SET `eu_rate_category` = :category WHERE `id` = :id',
                ['category' => ($category === '') ? null : $category, 'id' => $classId]
            );
            $this->afterClassChange();
        });

        KenedoObserver::triggerEvent('onConfigboxAfterSetTaxClassEuCategory', [$classId, $category]);

        return true;
    }

    /**
     * Sets or clears a class's own rate for a member state (null: back to the shipped rate). Keeps the rest of the
     * class's row for the country (tax code, names, a second tax). Open quotes follow (ConfigboxQuoteTaxRates).
     *
     * @param string $countryCode One of COUNTRIES
     * @param float|null $rate Percent, 0-99.99
     * @return bool False for a country that is not a member state or not in the country list, or a rate out of range
     */
    #[LegacyName('ConfigboxEuVatRates::setClassOverride')]
    public function setClassOverride(int $classId, string $countryCode, ?float $rate): bool
    {
        $countryCode = strtoupper($countryCode);
        $countryId = in_array($countryCode, self::COUNTRIES, true) ? ($this->countries->getIdByCode($countryCode) ?? 0) : 0;

        if ($countryId === 0 || ($rate !== null && ($rate < 0 || $rate >= 100))) {
            return false;
        }

        // An observer may change the rate; the class and the country stay what was asked for
        $request = ['classId' => $classId, 'countryCode' => $countryCode, 'rate' => ($rate === null) ? null : round($rate, 2)];
        KenedoObserver::triggerEvent('onConfigboxBeforeSetTaxClassEuOverride', [&$request]);
        $rate = $request['rate'];

        $this->quoteTaxRates->follow(function () use ($classId, $countryId, $rate): void {
            $where = 'WHERE `tax_class_id` = :class AND `country_id` = :country AND `state_id` IS NULL AND `county_id` IS NULL AND `city_id` IS NULL';
            $place = ['class' => $classId, 'country' => $countryId];

            // The unique key does not see rows with NULL places as equal, so look first
            $existing = Row::of($this->database->getRow('SELECT `tax_code`, `tax_name`, `tax2_name`, `tax2_rate` FROM `#__cbx_tax_class_rates` ' . $where, $place));

            if ($existing !== null) {
                $keepsMore = $existing->string('tax_code') !== '' || $existing->string('tax_name') !== ''
                    || $existing->string('tax2_name') !== '' || $existing->has('tax2_rate');

                if ($rate === null && !$keepsMore) {
                    $this->database->run('DELETE FROM `#__cbx_tax_class_rates` ' . $where, $place);
                } else {
                    $this->database->run('UPDATE `#__cbx_tax_class_rates` SET `tax_rate` = :rate ' . $where, ['rate' => $rate] + $place);
                }
            } elseif ($rate !== null) {
                $this->database->run(
                    'INSERT INTO `#__cbx_tax_class_rates` (`tax_class_id`, `country_id`, `tax_rate`) VALUES (:class, :country, :rate)',
                    $place + ['rate' => $rate]
                );
            }

            $this->afterClassChange();
        });

        KenedoObserver::triggerEvent('onConfigboxAfterSetTaxClassEuOverride', [$classId, $countryCode, $rate]);

        return true;
    }

    /**
     * Where the shipped rates came from, for the line under the table: the source of the newest shipped row.
     *
     * @return string '' when none is known
     */
    #[LegacyName('ConfigboxEuVatRates::getShippedSource')]
    public function getShippedSource(): string
    {
        if (!$this->schema->hasTable('#__cbx_eu_vat_rate')) {
            return '';
        }

        return (string) $this->database->getValue("SELECT `source` FROM `#__cbx_eu_vat_rate` WHERE `is_seed` = 1 AND `source` IS NOT NULL AND `source` <> '' ORDER BY `id` DESC LIMIT 1");
    }

    /**
     * The rate of a category that applies in a country on a day: the latest one that is valid by then.
     *
     * @param string $countryCode ISO alpha-2 in upper case
     * @param string $date Y-m-d
     */
    protected function findRate(string $countryCode, string $category, string $date): ?EuVatRate
    {
        foreach ($this->getRows()[$countryCode][$category] ?? [] as $rate) {
            if ($rate->validFrom <= $date) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * Every row of the table, read once per request.
     *
     * @return array<string, array<string, list<EuVatRate>>> By country and category, the latest valid_from first
     */
    protected function getRows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $this->rows = [];

        if (!$this->schema->hasTable('#__cbx_eu_vat_rate')) {
            return $this->rows;
        }

        $rows = $this->database->getRows('SELECT `country_code`, `category`, `rate`, `valid_from` FROM `#__cbx_eu_vat_rate` ORDER BY `country_code`, `category`, `valid_from` DESC');

        foreach (Row::listOf($rows) as $row) {
            $rate = new EuVatRate(strtoupper($row->string('country_code')), $row->string('category'), $row->float('rate'), $row->string('valid_from'));
            $this->rows[$rate->countryCode][$rate->category][] = $rate;
        }

        return $this->rows;
    }

    /**
     * Writes a shipped rate with the database class from before the interfaces: its updateObject() and
     * insertObject() make the statement from the row's fields, which the database interface has no method for.
     *
     * @param stdClass $row The columns of #__cbx_eu_vat_rate; with its id when the row is there already
     * @param bool $exists Whether the table has the row already
     */
    protected function writeSeedRow(stdClass $row, bool $exists): void
    {
        $db = KenedoPlatform::getDb();

        if ($exists) {
            $db->updateObject('#__cbx_eu_vat_rate', $row, 'id');
        } else {
            $db->insertObject('#__cbx_eu_vat_rate', $row, 'id');
        }
    }

    /**
     * @return string The country's name as PHP's intl knows it in the reader's language; '' without intl
     */
    protected function getIntlName(string $code): string
    {
        if (!class_exists(Locale::class)) {
            return '';
        }

        $locale = str_replace('-', '_', KText::getLanguageTag());
        $name = Locale::getDisplayRegion('-' . $code, ($locale !== '') ? $locale : 'en');

        return ($name !== false) ? $name : '';
    }

    /**
     * The tax rates are cached: drop them after a class's rates changed.
     */
    protected function afterClassChange(): void
    {
        $this->cachePurge->purge();
        $this->forget();
    }
}
