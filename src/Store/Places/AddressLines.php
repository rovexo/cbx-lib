<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Lines of a printed address that take some thought: who it is for, and the state and country by name.
 */
class AddressLines
{
    public function __construct(protected Database $database, protected CountryNames $countryNames)
    {
    }

    /**
     * The first lines of a printed address: the recipient, then the company - each once. A company address often
     * names the company as its recipient too (nobody in particular), and printing both would show the company
     * twice.
     *
     * @return list<string> One or two lines, none empty; no line when both are empty
     */
    #[LegacyName('ConfigboxCountryHelper::getAddressNameLines')]
    public function getNameLines(string $recipientName, string $organization): array
    {
        $recipientName = \trim($recipientName);
        $organization = \trim($organization);
        $lines = [];

        if ($recipientName !== '') {
            $lines[] = $recipientName;
        }

        if ($organization !== '' && \mb_strtolower($organization) !== \mb_strtolower($recipientName)) {
            $lines[] = $organization;
        }

        return $lines;
    }

    /**
     * The last line of a printed address: the state or province and the country by name. Commerce addresses carry
     * ISO codes (`DE-BY`, `DE`). A state the store's geography names is printed by its name; a subdivision code it
     * does not know (`FR-33`) is left out - a code means nothing on an envelope. An unknown country code is still
     * printed as it is. The country is named in the reader's language.
     *
     * @param string $countryCode ISO 3166-1 alpha-2
     * @param string $subdivisionCode ISO 3166-2, or empty
     * @return string e.g. "Bayern, Germany" - empty when both codes are
     */
    #[LegacyName('ConfigboxCountryHelper::getRegionLine')]
    public function getRegionLine(string $countryCode, string $subdivisionCode = ''): string
    {
        $countryCode = \trim($countryCode);
        $subdivisionCode = \trim($subdivisionCode);
        $parts = [];

        if ($subdivisionCode !== '') {
            $name = \trim($this->database->getValue('SELECT `name` FROM `#__cbx_states` WHERE `iso_code` = :code LIMIT 1', ['code' => $subdivisionCode]) ?? '');
            if ($name !== '') {
                $parts[] = $name;
            }
        }

        if ($countryCode !== '') {
            $name = $this->database->getValue('SELECT `country_name` FROM `#__cbx_countries` WHERE `country_2_code` = :code LIMIT 1', ['code' => $countryCode]) ?? '';
            $parts[] = $this->countryNames->localize($countryCode, ($name !== '' && $name !== '0') ? $name : $countryCode);
        }

        return \implode(', ', $parts);
    }
}
