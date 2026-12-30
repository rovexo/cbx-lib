<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A company's country: a company record keeps the two-letter code beside the id of the country in the store's
 * list, and a form or an import often has the code only.
 *
 * Unlike the storefront's country lists, a country the store has unpublished counts here: a company stays
 * where it is.
 */
class CompanyCountries
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param string $code Two-letter country code, in either case, spaces around it do not matter
     * @return int|null The id of that country in the store's list (the first, where it has two); null when it
     *                  has none, and for what is no two-letter code
     */
    #[LegacyName('ConfigboxCommerce2Company::getCountryIdForCode')]
    public function getIdOfCode(string $code): ?int
    {
        $code = strtoupper(trim($code));

        if (\strlen($code) !== 2) {
            return null;
        }

        $id = $this->database->getValue('SELECT `id` FROM `#__cbx_countries` WHERE `country_2_code` = :code ORDER BY `id` LIMIT 1', ['code' => $code]);

        return $id ? (int) $id : null;
    }

    /**
     * @return string|null The country's two-letter code in capitals; null when the store has no such country or
     *                     the country has no such code
     */
    #[LegacyName('ConfigboxCommerce2Company::getCountryCodeForId')]
    public function getCodeOfId(int $countryId): ?string
    {
        if ($countryId === 0) {
            return null;
        }

        $code = (string) $this->database->getValue('SELECT `country_2_code` FROM `#__cbx_countries` WHERE `id` = :id', ['id' => $countryId]);

        return (\strlen($code) === 2) ? strtoupper($code) : null;
    }
}
