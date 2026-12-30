<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use DateTimeZone;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * The zone of a place - a customer's billing country and state.
 */
class PlaceZones
{
    public function __construct(protected Database $database, protected ZoneNames $names, protected BuiltInStateZones $builtIn)
    {
    }

    /**
     * The state's own zone, else the built-in one for the state, else the country's own zone, else the country's
     * only zone (a country with one zone maps itself). The own zones are edited under Countries and States.
     *
     * @return string '' when nothing decides it - a country with several zones and no (known) state
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getZoneForPlace')]
    public function getZone(int $countryId, int $stateId = 0): string
    {
        if ($countryId === 0) {
            return '';
        }

        $countryCode = '';
        $countryZone = '';
        $country = Row::of($this->database->getRow('SELECT `country_2_code`, `timezone` FROM `#__cbx_countries` WHERE `id` = :id', ['id' => $countryId]));

        if ($country !== null) {
            $countryCode = \strtoupper($country->string('country_2_code'));
            $countryZone = $country->string('timezone');
        }

        if ($stateId !== 0) {
            // A state of another country is no state of this one
            $state = Row::of($this->database->getRow(
                'SELECT `iso_code`, `name`, `timezone` FROM `#__cbx_states` WHERE `id` = :id AND `country_id` = :country',
                ['id' => $stateId, 'country' => $countryId]
            ));

            if ($state !== null) {
                if ($this->names->isValid($state->string('timezone'))) {
                    return $state->string('timezone');
                }

                $builtIn = $this->builtIn->getZone($countryCode, $state->string('iso_code'), $state->string('name'));

                if ($builtIn !== '') {
                    return $builtIn;
                }
            }
        }

        if ($this->names->isValid($countryZone)) {
            return $countryZone;
        }

        return $this->getSingleZoneOfCountry($countryCode);
    }

    /**
     * @param string $countryCode ISO 3166-1 alpha-2
     * @return string The country's zone if it has exactly one, else ''
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getSingleZoneOfCountry')]
    public function getSingleZoneOfCountry(string $countryCode): string
    {
        if (\strlen($countryCode) !== 2) {
            return '';
        }

        try {
            $zones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, \strtoupper($countryCode));
        } catch (Throwable) {
            return '';
        }

        return (\count($zones) === 1) ? $zones[0] : '';
    }
}
