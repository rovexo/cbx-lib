<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The states and provinces of the store's countries (#__cbx_states). A record is the row as the database
 * gives it (every value a text) in a KenedoObject. A state read by its id is remembered for the request and handed out as the same object each time.
 */
class States
{
    /** @var array<int, object> The states this request has read by their id */
    protected array $states = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * A state by its id, published or not.
     *
     * @return object|null Null for no id and for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getState')]
    public function get(int $stateId): ?object
    {
        if ($stateId === 0) {
            return null;
        }

        if (!isset($this->states[$stateId])) {
            $state = $this->database->getRow('SELECT * FROM `#__cbx_states` WHERE `id` = :id', ['id' => $stateId]);

            // A state that is not there is asked for again next time
            if ($state === null) {
                return null;
            }

            $this->states[$stateId] = new KenedoObject($state);
        }

        return $this->states[$stateId];
    }

    /**
     * The published states of a country, as the database lists them.
     *
     * @return list<object>
     */
    #[LegacyName('ConfigboxCountryHelper::getStateList')]
    public function getPublished(int $countryId): array
    {
        $states = [];

        foreach ($this->database->getRows("SELECT * FROM `#__cbx_states` WHERE `country_id` = :countryId AND `published` = '1'", ['countryId' => $countryId]) as $state) {
            $states[] = new KenedoObject($state);
        }

        return $states;
    }

    /**
     * Whether the store has the state, it is published and - where a country is named - it is one of that country.
     *
     * @param int $countryId 0 for any country
     */
    #[LegacyName('ConfigboxCountryHelper::stateIdExists')]
    public function exists(int $stateId, int $countryId = 0): bool
    {
        $state = Row::of($this->get($stateId));

        // As it always was: only a 0 says it is not published (an empty flag does not)
        return $state !== null && $state->raw('published') != 0 && ($countryId === 0 || $state->int('country_id') === $countryId);
    }

    /**
     * Whether a country has published states: its address form asks for one then.
     */
    #[LegacyName('ConfigboxCountryHelper::hasStates')]
    public function existIn(int $countryId): bool
    {
        if ($countryId === 0) {
            return false;
        }

        return (bool) $this->database->getValue("SELECT `id` FROM `#__cbx_states` WHERE `country_id` = :countryId AND `published` = '1' LIMIT 1", ['countryId' => $countryId]);
    }

    /**
     * @return string|null The state's name; '' for no id, null for an id the store does not have
     */
    #[LegacyName('ConfigboxCountryHelper::getStateName')]
    public function getName(int $stateId): ?string
    {
        if ($stateId === 0) {
            return '';
        }

        return $this->database->getValue('SELECT `name` FROM `#__cbx_states` WHERE `id` = :id', ['id' => $stateId]);
    }

    /**
     * The published state of a country with a FIPS number (US states and Canadian provinces are found by it, see
     * StateFipsCodes).
     *
     * @return int|null The state's id
     */
    #[LegacyName('ConfigboxCountryHelper::getStateIdByFipsNumber')]
    public function getIdByFipsNumber(int $countryId, string $fipsNumber): ?int
    {
        $id = $this->database->getValue(
            "SELECT `id` FROM `#__cbx_states` WHERE `country_id` = :countryId AND `fips_number` = :fipsNumber AND `published` = '1'",
            ['countryId' => $countryId, 'fipsNumber' => $fipsNumber]
        );

        return ($id !== null) ? (int) $id : null;
    }

    /**
     * The first published state of a country in the store's order.
     *
     * @return int|null The state's id; null for a country without states
     */
    #[LegacyName('ConfigboxCountryHelper::getFirstState')]
    public function getFirstId(int $countryId): ?int
    {
        $id = $this->database->getValue("SELECT `id` FROM `#__cbx_states` WHERE `country_id` = :countryId AND `published` = '1' ORDER BY `ordering` LIMIT 1", ['countryId' => $countryId]);

        return ($id !== null) ? (int) $id : null;
    }

    /**
     * The states or provinces a Commerce address can name, per country: the published states that carry an
     * ISO 3166-2 code - the code is what a Commerce address stores (`subdivision_code`, e.g. `US-CA`). A country
     * without such states has no entry, and its address form asks for no state.
     *
     * @return array<string, list<array{0: string, 1: string}>> country_2_code => list of [iso_code, name], in the
     *                                                           store's order
     */
    #[LegacyName('ConfigboxCountryHelper::getSubdivisionLists')]
    public function getSubdivisionLists(): array
    {
        $rows = $this->database->getRows("
			SELECT c.`country_2_code`, s.`iso_code`, s.`name`
			FROM `#__cbx_states` AS s
			INNER JOIN `#__cbx_countries` AS c ON c.`id` = s.`country_id`
			WHERE s.`published` = '1' AND s.`iso_code` <> ''
			ORDER BY c.`country_2_code`, s.`ordering`, s.`name`");

        $lists = [];

        foreach (Row::listOf($rows) as $row) {
            $lists[$row->string('country_2_code')][] = [$row->string('iso_code'), $row->string('name')];
        }

        return $lists;
    }

    /**
     * Drops the states this request has read by their id. Call it after writing a state.
     */
    public function forget(): void
    {
        $this->states = [];
    }
}
