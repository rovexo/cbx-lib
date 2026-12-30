<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoObject;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * The store's countries (#__cbx_countries): the published ones for a picker, one by its id, and the lookups
 * between id, ISO code and name.
 *
 * A record is the row as the database gives it (ids and flags as text) in a KenedoObject, with the store's two own
 * translatable fields. A country read by its id is remembered for the request and handed out as the same object
 * each time.
 */
class Countries
{
    /** @var array<int, object> The countries this request has read by their id */
    protected array $countries = [];

    public function __construct(protected Database $database, protected CountryNames $countryNames, protected RecordTexts $texts)
    {
    }

    /**
     * The published countries in the store's order, as records. Their names are in the reader's language - for
     * the pickers that list them.
     *
     * @return list<object>
     */
    #[LegacyName('ConfigboxCountryHelper::getCountries')]
    public function getPublished(): array
    {
        $countries = [];

        foreach ($this->database->getRows($this->getPublishedQuery()) as $row) {
            $id = (int) ($row['id'] ?? 0);
            $country = new KenedoObject($row);
            $country->custom_translatable_1 = $this->texts->get(42, $id);
            $country->custom_translatable_2 = $this->texts->get(43, $id);
            $countries[] = $country;
        }

        return $this->countryNames->localizeRecords($countries);
    }

    /**
     * As getPublished(), each country as an array.
     *
     * @return list<array<string, mixed>>
     */
    #[LegacyName('ConfigboxCountryHelper::getCountryList')]
    public function getPublishedRows(): array
    {
        $countries = [];

        foreach ($this->database->getRows($this->getPublishedQuery()) as $country) {
            $id = (int) ($country['id'] ?? 0);
            $country['custom_translatable_1'] = $this->texts->get(42, $id);
            $country['custom_translatable_2'] = $this->texts->get(43, $id);
            $countries[] = $country;
        }

        return $this->countryNames->localizeRows($countries);
    }

    /**
     * A country by its id, published or not. The same object for the whole request: what a caller changes on it,
     * the next caller reads. Its name is the store's own (CountryNames::localize() for display).
     *
     * custom_translatable_1 and custom_translatable_2 are the texts of the store's two translatable fields, as in
     * getPublished(). (Until 4.1 the first held the second's text and the second was not set.) The texts are the
     * ones of the language the country was first read in.
     *
     * @return object|null Null for no id and for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getCountry')]
    public function get(int $countryId): ?object
    {
        if ($countryId === 0) {
            return null;
        }

        if (!isset($this->countries[$countryId])) {
            $row = $this->database->getRow('SELECT * FROM `#__cbx_countries` WHERE `id` = :id', ['id' => $countryId]);

            // A country that is not there is asked for again next time
            if ($row === null) {
                return null;
            }

            $country = new KenedoObject($row);
            $country->custom_translatable_1 = $this->texts->get(42, $countryId);
            $country->custom_translatable_2 = $this->texts->get(43, $countryId);
            $this->countries[$countryId] = $country;
        }

        return $this->countries[$countryId];
    }

    /**
     * Whether the store has the country and it is published.
     */
    #[LegacyName('ConfigboxCountryHelper::countryIdExists')]
    public function exists(int $countryId): bool
    {
        $country = Row::of($this->get($countryId));

        // As it always was: only a 0 says it is not published (an empty flag does not)
        return $country !== null && $country->raw('published') != 0;
    }

    /**
     * A country's name in the language of the page, mail or document it is printed on (CountryNames::localize()).
     * For display only - never store it or compare with it.
     *
     * @return string '' for no or an unknown country
     */
    #[LegacyName('ConfigboxCountryHelper::getCountryName')]
    public function getName(int $countryId): string
    {
        if ($countryId === 0) {
            return '';
        }

        $country = Row::of($this->database->getRow('SELECT `country_name`, `country_2_code` FROM `#__cbx_countries` WHERE `id` = :id', ['id' => $countryId]));

        return ($country !== null) ? $this->countryNames->localize($country->string('country_2_code'), $country->string('country_name')) : '';
    }

    /**
     * @return string|null The ISO 3166-1 alpha-2 code; '' for no id, null for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getCountry2Code')]
    public function getCode(int $countryId): ?string
    {
        if ($countryId === 0) {
            return '';
        }

        return $this->database->getValue('SELECT `country_2_code` FROM `#__cbx_countries` WHERE `id` = :id', ['id' => $countryId]);
    }

    /**
     * The id of the published country with an ISO code.
     *
     * @param string $country2Code ISO 3166-1 alpha-2, in either case
     * @return int|null Null when the store has no published country of the code
     */
    #[LegacyName('ConfigboxCountryHelper::getCountryIdByCountry2Code')]
    public function getIdByCode(string $country2Code): ?int
    {
        $id = $this->database->getValue("SELECT `id` FROM `#__cbx_countries` WHERE `country_2_code` = :code AND `published` = '1'", ['code' => $country2Code]);

        return ($id !== null) ? (int) $id : null;
    }

    /**
     * The published countries of a zone. (Until 4.1 this asked for a column the countries do not have and failed.)
     *
     * @return list<string> Their ids, as the database gives them (text)
     */
    #[LegacyName('ConfigboxCountryHelper::getZoneCountries')]
    public function getIdsOfZone(int $zoneId): array
    {
        if ($zoneId === 0) {
            KLog::log(__METHOD__ . ': No zone ID passed', 'debug');
            return [];
        }

        $ids = $this->database->getColumn(
            'SELECT c.`id` FROM `#__cbx_countries` AS c'
            . ' INNER JOIN `#__cbx_xref_country_zone` AS x ON x.`country_id` = c.`id`'
            . " WHERE x.`zone_id` = :zoneId AND c.`published` = '1' ORDER BY c.`id`",
            ['zoneId' => $zoneId]
        );

        // As it always was: an id the database gives as nothing is left out
        return \array_values(\array_filter($ids, static fn (?string $id): bool => $id !== null));
    }

    /**
     * Drops the countries this request has read by their id. Call it after writing a country.
     */
    public function forget(): void
    {
        $this->countries = [];
    }

    protected function getPublishedQuery(): string
    {
        return "
				SELECT c.*
				FROM `#__cbx_countries` AS c
				WHERE c.published = '1' 
				ORDER BY c.ordering, c.country_name";
    }
}
