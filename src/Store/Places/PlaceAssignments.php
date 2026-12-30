<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Where a place is: the county, state and country of a city, the state and country of a county.
 *
 * Each answer walks up from the place (city, county, state, country). A place whose parent is not there has no
 * answer beyond it: a city without its county has no state and no country. Published or not plays no part.
 *
 * The country of a county is a question of its own, apart from the country of a city: the two kinds of id overlap.
 *
 * What was read is kept for the request, "nothing" included; AssignmentMemory::forget() drops it.
 */
class PlaceAssignments
{
    /** @var array<string, array<int, int|null>> Per question asked (see the methods), place id => the id found; null for none */
    protected array $ids = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return int|null The county of a city; null for a city that is not there
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getCountyIdForCity')]
    public function getCountyIdOfCity(int $cityId): ?int
    {
        return $this->ids['countyOfCity'][$cityId] ?? $this->find(
            'countyOfCity',
            $cityId,
            'SELECT ci.`county_id` FROM `#__cbx_cities` AS ci WHERE ci.`id` = :id'
        );
    }

    /**
     * @return int|null The state of a city; null for a city that is not there or whose county is not
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getStateIdForCity')]
    public function getStateIdOfCity(int $cityId): ?int
    {
        return $this->ids['stateOfCity'][$cityId] ?? $this->find(
            'stateOfCity',
            $cityId,
            'SELECT co.`state_id` FROM `#__cbx_cities` AS ci'
            . ' INNER JOIN `#__cbx_counties` AS co ON co.`id` = ci.`county_id`'
            . ' WHERE ci.`id` = :id'
        );
    }

    /**
     * @return int|null The country of a city; null for a city that is not there or whose county or state is not
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getCountryIdForCity')]
    public function getCountryIdOfCity(int $cityId): ?int
    {
        return $this->ids['countryOfCity'][$cityId] ?? $this->find(
            'countryOfCity',
            $cityId,
            'SELECT st.`country_id` FROM `#__cbx_cities` AS ci'
            . ' INNER JOIN `#__cbx_counties` AS co ON co.`id` = ci.`county_id`'
            . ' INNER JOIN `#__cbx_states` AS st ON st.`id` = co.`state_id`'
            . ' WHERE ci.`id` = :id'
        );
    }

    /**
     * @return int|null The state of a county; null for a county that is not there
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getStateIdForCounty')]
    public function getStateIdOfCounty(int $countyId): ?int
    {
        return $this->ids['stateOfCounty'][$countyId] ?? $this->find(
            'stateOfCounty',
            $countyId,
            'SELECT co.`state_id` FROM `#__cbx_counties` AS co WHERE co.`id` = :id'
        );
    }

    /**
     * @return int|null The country of a county; null for a county that is not there or whose state is not
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getCountryIdForCounty')]
    public function getCountryIdOfCounty(int $countyId): ?int
    {
        return $this->ids['countryOfCounty'][$countyId] ?? $this->find(
            'countryOfCounty',
            $countyId,
            'SELECT st.`country_id` FROM `#__cbx_counties` AS co'
            . ' INNER JOIN `#__cbx_states` AS st ON st.`id` = co.`state_id`'
            . ' WHERE co.`id` = :id'
        );
    }

    /**
     * Drops what was read. AssignmentMemory::forget() calls this together with the other assignment services.
     */
    public function forget(): void
    {
        $this->ids = [];
    }

    /**
     * @return list<string> The tables these answers are read from. A change of one of them makes
     *                      AssignmentMemory::forgetForTable() drop what all assignment services remember
     */
    public function getSourceTables(): array
    {
        return ['#__cbx_states', '#__cbx_counties', '#__cbx_cities'];
    }

    /**
     * Asks once per question and place, and keeps the answer - also when it is "none".
     *
     * @param string $question The name the answers are kept under
     * @param string $sql A statement that gives one id for the place `:id`
     */
    protected function find(string $question, int $id, string $sql): ?int
    {
        if (isset($this->ids[$question]) && \array_key_exists($id, $this->ids[$question])) {
            return null;
        }

        $found = $this->database->getValue($sql, ['id' => $id]);

        return $this->ids[$question][$id] = ($found === null || $found === '') ? null : (int) $found;
    }
}
