<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The cities of the store's counties (#__cbx_cities): a store that taxes by city lists them, and its address
 * forms then offer a choice instead of a text field. A record is the row as the database gives it (every value a
 * text) in a KenedoObject.
 */
class Cities
{
    /** Whether the store lists any city; null until asked */
    protected ?bool $used = null;

    public function __construct(protected Database $database)
    {
    }

    /**
     * A city by its id, published or not. Read from the table each time.
     *
     * @return object|null Null for no id and for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getCity')]
    public function get(int $cityId): ?object
    {
        if ($cityId === 0) {
            return null;
        }

        $city = $this->database->getRow('SELECT * FROM `#__cbx_cities` WHERE `id` = :id', ['id' => $cityId]);

        return ($city !== null) ? new KenedoObject($city) : null;
    }

    /**
     * The published cities in the store's order, each as an array.
     *
     * @param int|null $countyId The cities of one county; null for all of them
     * @return list<array<string, mixed>>
     */
    #[LegacyName('ConfigboxCountryHelper::getCityList')]
    public function getPublishedRows(?int $countyId = null): array
    {
        $query = "SELECT * FROM `#__cbx_cities` WHERE `published` = '1'";
        $values = [];

        if ($countyId !== null) {
            $query .= ' AND `county_id` = :countyId';
            $values['countyId'] = $countyId;
        }

        $query .= ' ORDER BY `ordering`, `city_name`';

        return $this->database->getRows($query, $values);
    }

    /**
     * Whether the store has the city, it is published and - where a county is named - it is one of that county.
     *
     * @param int $countyId 0 for any county
     */
    #[LegacyName('ConfigboxCountryHelper::cityIdExists')]
    public function exists(int $cityId, int $countyId = 0): bool
    {
        $city = Row::of($this->get($cityId));

        // As it always was: only a 0 says it is not published (an empty flag does not)
        return $city !== null && $city->raw('published') != 0 && ($countyId === 0 || $city->int('county_id') === $countyId);
    }

    /**
     * Whether a county has published cities: its address form offers a choice then.
     */
    #[LegacyName('ConfigboxCountryHelper::hasCities')]
    public function existIn(int $countyId): bool
    {
        if ($countyId === 0) {
            return false;
        }

        return (bool) $this->database->getValue("SELECT `id` FROM `#__cbx_cities` WHERE `county_id` = :countyId AND `published` = '1' LIMIT 1", ['countyId' => $countyId]);
    }

    /**
     * Whether the store lists any published city at all. Asked once per request.
     */
    #[LegacyName('ConfigboxCountryHelper::systemUsesCities')]
    public function areUsed(): bool
    {
        if ($this->used === null) {
            $this->used = ($this->database->getValue("SELECT `id` FROM `#__cbx_cities` WHERE `published` = '1' LIMIT 1") !== null);
        }

        return $this->used;
    }

    /**
     * @return string|null The city's name; '' for no id, null for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getCityName')]
    public function getName(int $cityId): ?string
    {
        if ($cityId === 0) {
            return '';
        }

        return $this->database->getValue('SELECT `city_name` FROM `#__cbx_cities` WHERE `id` = :id', ['id' => $cityId]);
    }

    /**
     * Makes areUsed() ask again. Call it after writing a city.
     */
    public function forget(): void
    {
        $this->used = null;
    }
}
