<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The counties of the store's states (#__cbx_counties): US sales tax is set per county. A record is the row
 * as the database gives it (every value a text) in a KenedoObject. A county read by its id is remembered for the request and handed out as the same
 * object each time.
 */
class Counties
{
    /** @var array<int, object> The counties this request has read by their id */
    protected array $counties = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * A county by its id, published or not.
     *
     * @return object|null Null for no id and for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getCounty')]
    public function get(int $countyId): ?object
    {
        if ($countyId === 0) {
            return null;
        }

        if (!isset($this->counties[$countyId])) {
            $county = $this->database->getRow('SELECT * FROM `#__cbx_counties` WHERE `id` = :id LIMIT 1', ['id' => $countyId]);

            // A county that is not there is asked for again next time
            if ($county === null) {
                return null;
            }

            $this->counties[$countyId] = new KenedoObject($county);
        }

        return $this->counties[$countyId];
    }

    /**
     * The published counties in the store's order.
     *
     * @param int|null $stateId The counties of one state; null for all of them
     * @return list<object>
     */
    #[LegacyName('ConfigboxCountryHelper::getCountyList')]
    public function getPublished(?int $stateId = null): array
    {
        $query = "
		SELECT *
		FROM `#__cbx_counties`
		WHERE `published` = '1'";

        $values = [];

        if ($stateId !== null) {
            $query .= ' AND `state_id` = :stateId';
            $values['stateId'] = $stateId;
        }

        $query .= ' ORDER BY `ordering`, `county_name`';
        $counties = [];

        foreach ($this->database->getRows($query, $values) as $county) {
            $counties[] = new KenedoObject($county);
        }

        return $counties;
    }

    /**
     * Whether the store has the county and it is published.
     */
    #[LegacyName('ConfigboxCountryHelper::countyIdExists')]
    public function exists(int $countyId): bool
    {
        $county = Row::of($this->get($countyId));

        // As it always was: only a 0 says it is not published (an empty flag does not)
        return $county !== null && $county->raw('published') != 0;
    }

    /**
     * Whether a state has published counties: its address form asks for one then.
     */
    #[LegacyName('ConfigboxCountryHelper::hasCounties')]
    public function existIn(int $stateId): bool
    {
        if ($stateId === 0) {
            return false;
        }

        return (bool) $this->database->getValue("SELECT `id` FROM `#__cbx_counties` WHERE `state_id` = :stateId AND `published` = '1' LIMIT 1", ['stateId' => $stateId]);
    }

    /**
     * @return string|null The county's name; '' for no id, null for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getCountyName')]
    public function getName(int $countyId): ?string
    {
        if ($countyId === 0) {
            return '';
        }

        return $this->database->getValue('SELECT `county_name` FROM `#__cbx_counties` WHERE `id` = :id', ['id' => $countyId]);
    }

    /**
     * Drops the counties this request has read by their id. Call it after writing a county.
     */
    public function forget(): void
    {
        $this->counties = [];
    }
}
