<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The zones of the states of countries that span several zones, as far as ConfigBox knows them itself: the
 * United States, Canada, Australia, Brazil, Mexico and Russia. A state that has a zone of its own in the store's
 * state list (States, Time zone) does not ask here.
 *
 * A store that sells into another country with several zones replaces build() and adds the country.
 */
class BuiltInStateZones
{
    /** @var array<string, array<string, string>>|null The table, built when first asked */
    protected ?array $table = null;

    /**
     * The built-in zone of a state. Matched by ISO 3166-2 code where the store's state list has one, else by
     * name; else the zone most of the country shares, where the table names one.
     *
     * @param string $countryCode ISO 3166-1 alpha-2, in any case
     * @param string $isoCode The state's ISO 3166-2 code (US-NY), may be empty
     * @param string $name The state's name
     * @return string '' when the table does not know the state
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getBuiltInZoneForState')]
    public function getZone(string $countryCode, string $isoCode, string $name): string
    {
        $table = $this->getTable();
        $countryCode = \strtoupper($countryCode);

        if (!isset($table[$countryCode])) {
            return '';
        }

        $isoCode = \strtoupper(\trim($isoCode));

        if ($isoCode !== '' && isset($table[$countryCode][$isoCode])) {
            return $table[$countryCode][$isoCode];
        }

        $key = $this->normaliseName($name);

        if ($key !== '' && isset($table[$countryCode][$key])) {
            return $table[$countryCode][$key];
        }

        return $table[$countryCode]['*'] ?? '';
    }

    /**
     * @return string Lower case, ASCII letters only - "Moscow City" and "moscow-city" match
     */
    #[LegacyName('ConfigboxTimeZoneHelper::normaliseStateName')]
    public function normaliseName(string $name): string
    {
        $name = \strtolower(\trim($name));

        if (\function_exists('iconv')) {
            $ascii = @\iconv('UTF-8', 'ASCII//TRANSLIT', $name);

            if ($ascii !== false) {
                $name = $ascii;
            }
        }

        return (string) \preg_replace('/[^a-z]/', '', $name);
    }

    /**
     * Zones of the states of countries with several zones. Keys: ISO 3166-2 codes (as the US and Canadian state
     * lists carry them) and normalised names (the other lists have no codes). '*' is the zone for a state the
     * table does not name - only where most of the country shares one zone.
     *
     * @return array<string, array<string, string>> country code => [state key => zone]
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getBuiltInStateZones')]
    public function getTable(): array
    {
        return $this->table ??= $this->build();
    }

    /**
     * Where a state itself spans zones (Florida's panhandle, Texas' far west, ...) it gets the zone where most of
     * its people live. Stores fix their own cases in the state's form.
     *
     * @return array<string, array<string, string>> country code => [state key => zone]
     */
    protected function build(): array
    {
        $us = [
            'America/New_York' => ['CT', 'DC', 'DE', 'FL', 'GA', 'IN', 'KY', 'MA', 'MD', 'ME', 'MI', 'NC', 'NH', 'NJ', 'NY', 'OH', 'PA', 'RI', 'SC', 'VA', 'VT', 'WV'],
            'America/Chicago' => ['AL', 'AR', 'IA', 'IL', 'KS', 'LA', 'MN', 'MO', 'MS', 'ND', 'NE', 'OK', 'SD', 'TN', 'TX', 'WI'],
            'America/Denver' => ['CO', 'ID', 'MT', 'NM', 'UT', 'WY'],
            'America/Phoenix' => ['AZ'],
            'America/Los_Angeles' => ['CA', 'NV', 'OR', 'WA'],
            'America/Anchorage' => ['AK'],
            'Pacific/Honolulu' => ['HI'],
            'America/Puerto_Rico' => ['PR', 'VI'],
            'Pacific/Guam' => ['GU', 'MP'],
            'Pacific/Pago_Pago' => ['AS'],
        ];
        $usNames = [
            'connecticut' => 'CT', 'districtofcolumbia' => 'DC', 'delaware' => 'DE', 'florida' => 'FL', 'georgia' => 'GA',
            'indiana' => 'IN', 'kentucky' => 'KY', 'massachusetts' => 'MA', 'maryland' => 'MD', 'maine' => 'ME',
            'michigan' => 'MI', 'northcarolina' => 'NC', 'newhampshire' => 'NH', 'newjersey' => 'NJ', 'newyork' => 'NY',
            'ohio' => 'OH', 'pennsylvania' => 'PA', 'rhodeisland' => 'RI', 'southcarolina' => 'SC', 'virginia' => 'VA',
            'vermont' => 'VT', 'westvirginia' => 'WV', 'alabama' => 'AL', 'arkansas' => 'AR', 'iowa' => 'IA',
            'illinois' => 'IL', 'kansas' => 'KS', 'louisiana' => 'LA', 'minnesota' => 'MN', 'missouri' => 'MO',
            'mississippi' => 'MS', 'northdakota' => 'ND', 'nebraska' => 'NE', 'oklahoma' => 'OK', 'southdakota' => 'SD',
            'tennessee' => 'TN', 'texas' => 'TX', 'wisconsin' => 'WI', 'colorado' => 'CO', 'idaho' => 'ID',
            'montana' => 'MT', 'newmexico' => 'NM', 'utah' => 'UT', 'wyoming' => 'WY', 'arizona' => 'AZ',
            'california' => 'CA', 'nevada' => 'NV', 'oregon' => 'OR', 'washington' => 'WA', 'alaska' => 'AK',
            'hawaii' => 'HI', 'puertorico' => 'PR',
        ];

        $ca = [
            'America/St_Johns' => ['NL'],
            'America/Halifax' => ['NB', 'NS', 'PE'],
            'America/Toronto' => ['ON', 'QC'],
            'America/Winnipeg' => ['MB'],
            'America/Regina' => ['SK'],
            'America/Edmonton' => ['AB', 'NT'],
            'America/Vancouver' => ['BC'],
            'America/Whitehorse' => ['YT'],
            'America/Iqaluit' => ['NU'],
        ];
        $caNames = [
            'newfoundlandandlabrador' => 'NL', 'newfoundland' => 'NL', 'newbrunswick' => 'NB', 'novascotia' => 'NS',
            'princeedwardisland' => 'PE', 'ontario' => 'ON', 'quebec' => 'QC', 'manitoba' => 'MB', 'saskatchewan' => 'SK',
            'alberta' => 'AB', 'northwestterritories' => 'NT', 'britishcolumbia' => 'BC', 'yukon' => 'YT',
            'yukonterritory' => 'YT', 'nunavut' => 'NU',
        ];

        $table = [];

        foreach (['US' => [$us, $usNames], 'CA' => [$ca, $caNames]] as $country => [$codesByZone, $codesByName]) {
            $byCode = $this->getZonesByCode($codesByZone);

            foreach ($byCode as $code => $zone) {
                $table[$country][$country . '-' . $code] = $zone;
            }

            foreach ($codesByName as $nameKey => $code) {
                $table[$country][$nameKey] = $byCode[$code];
            }
        }

        $table['AU'] = [
            'AU-NSW' => 'Australia/Sydney', 'AU-VIC' => 'Australia/Melbourne', 'AU-ACT' => 'Australia/Sydney',
            'AU-TAS' => 'Australia/Hobart', 'AU-QLD' => 'Australia/Brisbane', 'AU-SA' => 'Australia/Adelaide',
            'AU-NT' => 'Australia/Darwin', 'AU-WA' => 'Australia/Perth',
            'newsouthwales' => 'Australia/Sydney', 'victoria' => 'Australia/Melbourne', 'australiancapitalterritory' => 'Australia/Sydney',
            'tasmania' => 'Australia/Hobart', 'queensland' => 'Australia/Brisbane', 'southaustralia' => 'Australia/Adelaide',
            'northernterritory' => 'Australia/Darwin', 'westernaustralia' => 'Australia/Perth',
        ];

        $table['BR'] = [
            'acre' => 'America/Rio_Branco', 'amazonas' => 'America/Manaus', 'rondonia' => 'America/Porto_Velho',
            'roraima' => 'America/Boa_Vista', 'matogrosso' => 'America/Cuiaba', 'matogrossodosul' => 'America/Campo_Grande',
            'para' => 'America/Belem', 'amapa' => 'America/Belem', 'tocantins' => 'America/Araguaina',
            'maranhao' => 'America/Fortaleza', 'piaui' => 'America/Fortaleza', 'ceara' => 'America/Fortaleza',
            'riograndedonorte' => 'America/Fortaleza', 'paraiba' => 'America/Fortaleza', 'pernambuco' => 'America/Recife',
            'alagoas' => 'America/Maceio', 'sergipe' => 'America/Maceio', 'bahia' => 'America/Bahia',
            '*' => 'America/Sao_Paulo',
        ];

        $table['MX'] = [
            'bajacalifornia' => 'America/Tijuana', 'bajacaliforniasur' => 'America/Mazatlan', 'sinaloa' => 'America/Mazatlan',
            'nayarit' => 'America/Mazatlan', 'sonora' => 'America/Hermosillo', 'chihuahua' => 'America/Chihuahua',
            'quintanaroo' => 'America/Cancun',
            '*' => 'America/Mexico_City',
        ];

        $table['RU'] = [
            'kaliningrad' => 'Europe/Kaliningrad',
            'samara' => 'Europe/Samara', 'udmurt' => 'Europe/Samara', 'astrakhan' => 'Europe/Astrakhan',
            'saratov' => 'Europe/Saratov', 'ulyanovsk' => 'Europe/Ulyanovsk',
            'bashkortostan' => 'Asia/Yekaterinburg', 'chelyabinsk' => 'Asia/Yekaterinburg', 'kurgan' => 'Asia/Yekaterinburg',
            'orenburg' => 'Asia/Yekaterinburg', 'perm' => 'Asia/Yekaterinburg', 'permskiykray' => 'Asia/Yekaterinburg',
            'komipermyak' => 'Asia/Yekaterinburg', 'sverdlovsk' => 'Asia/Yekaterinburg', 'tyumen' => 'Asia/Yekaterinburg',
            'khantymansiy' => 'Asia/Yekaterinburg', 'yamalnenets' => 'Asia/Yekaterinburg',
            'omsk' => 'Asia/Omsk',
            'novosibirsk' => 'Asia/Novosibirsk', 'tomsk' => 'Asia/Tomsk', 'altaiskykrai' => 'Asia/Barnaul', 'gornoaltay' => 'Asia/Barnaul',
            'kemerovo' => 'Asia/Novokuznetsk', 'krasnoyarsk' => 'Asia/Krasnoyarsk', 'krasnoyarskiykray' => 'Asia/Krasnoyarsk',
            'khakass' => 'Asia/Krasnoyarsk', 'tuva' => 'Asia/Krasnoyarsk', 'evenk' => 'Asia/Krasnoyarsk', 'taymyr' => 'Asia/Krasnoyarsk',
            'irkutsk' => 'Asia/Irkutsk', 'buryat' => 'Asia/Irkutsk', 'ustordaburyat' => 'Asia/Irkutsk',
            'chita' => 'Asia/Chita', 'zabaykalskiykray' => 'Asia/Chita', 'aginskyburyatskyao' => 'Asia/Chita',
            'amur' => 'Asia/Yakutsk', 'sakha' => 'Asia/Yakutsk',
            'khabarovsk' => 'Asia/Vladivostok', 'primorye' => 'Asia/Vladivostok', 'yevrey' => 'Asia/Vladivostok',
            'sakhalin' => 'Asia/Sakhalin', 'magadan' => 'Asia/Magadan',
            'kamchatka' => 'Asia/Kamchatka', 'kamchatskiykray' => 'Asia/Kamchatka', 'koryak' => 'Asia/Kamchatka', 'chukot' => 'Asia/Anadyr',
            '*' => 'Europe/Moscow',
        ];

        return $table;
    }

    /**
     * @param array<string, list<string>> $codesByZone Zone => the codes of its states
     * @return array<string, string> State code => zone
     */
    protected function getZonesByCode(array $codesByZone): array
    {
        $byCode = [];

        foreach ($codesByZone as $zone => $codes) {
            foreach ($codes as $code) {
                $byCode[$code] = $zone;
            }
        }

        return $byCode;
    }
}
