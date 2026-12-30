<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The FIPS numbers of US states and Canadian provinces: the store's states of these two countries are found by them
 * (States::getIdByFipsNumber()), while a geolocation provider names a state by its ISO code or its name.
 */
class StateFipsCodes
{
    /** @var array<string, string> ISO 3166-2 code without the country => FIPS number; Canada's provinces first */
    protected const BY_ISO_CODE = [
        'AB' => '01', 'BC' => '02', 'MB' => '03', 'NB' => '04', 'NL' => '05', 'NT' => '13', 'NS' => '07', 'NU' => '14', 'ON' => '08', 'PE' => '09',
        'QC' => '10', 'SK' => '11', 'YT' => '12',
        'AK' => '02', 'AL' => '01', 'AZ' => '04', 'AR' => '05', 'CA' => '06', 'CO' => '08', 'CT' => '09', 'DE' => '10', 'DC' => '11', 'FL' => '12',
        'GA' => '13', 'HI' => '15', 'ID' => '16', 'IL' => '17', 'IN' => '18', 'IA' => '19', 'KS' => '20', 'KY' => '21', 'LA' => '22', 'ME' => '23',
        'MD' => '24', 'MA' => '25', 'MI' => '26', 'MN' => '27', 'MS' => '28', 'MO' => '29', 'MT' => '30', 'NE' => '31', 'NV' => '32', 'NH' => '33',
        'NJ' => '34', 'NM' => '35', 'NY' => '36', 'NC' => '37', 'ND' => '38', 'OH' => '39', 'OK' => '40', 'OR' => '41', 'PA' => '42', 'PR' => '43',
        'RI' => '44', 'SC' => '45', 'SD' => '46', 'TN' => '47', 'TX' => '48', 'UT' => '49', 'VT' => '50', 'VA' => '51', 'WA' => '53', 'WV' => '54',
        'WI' => '55', 'WY' => '56',
    ];

    public function __construct(protected Database $database)
    {
    }

    /**
     * The FIPS number of a US state or Canadian province, as the store's state records carry it.
     *
     * @param string $countryCode US or CA
     * @param string $stateCode The state's ISO 3166-2 code without the country (CA, QC), or ''
     * @param string $stateName The state's name, used where there is no code
     * @return string|null Two digits; null for a state nobody knows
     */
    #[LegacyName('ConfigboxLocationHelper::getStateFips')]
    public function get(string $countryCode, string $stateCode, string $stateName = ''): ?string
    {
        if ($stateCode !== '') {
            return $this->getByIsoCode($stateCode);
        }

        if ($stateName === '') {
            return null;
        }

        // By name: the store's records know it. Providers say "Quebec" where the record says "Quebec (Québec)"
        $fips = $this->database->getValue("SELECT s.`fips_number` FROM `#__cbx_states` AS s
			INNER JOIN `#__cbx_countries` AS c ON c.`id` = s.`country_id`
			WHERE c.`country_2_code` = :country AND s.`fips_number` != '' AND (s.`name` = :name OR s.`name` LIKE :start)
			ORDER BY s.`name` = :exact DESC LIMIT 1", ['country' => $countryCode, 'name' => $stateName, 'start' => \addcslashes($stateName, '%_\\') . ' %', 'exact' => $stateName]);

        return ($fips !== null && (bool) $fips) ? $fips : null;
    }

    /**
     * @param string $isoCode ISO 3166-2 without the country, upper case
     * @return string|null The FIPS number; null for a code that is no US state and no Canadian province
     */
    protected function getByIsoCode(string $isoCode): ?string
    {
        return self::BY_ISO_CODE[$isoCode] ?? null;
    }
}
