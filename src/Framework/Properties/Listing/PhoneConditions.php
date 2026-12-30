<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Listing;

use ConfigboxPhoneHelper;
use KenedoPlatform;

/**
 * Finds a phone number however it is typed: "0664 123", "+43664123" and "664123" all find "+43 664 123 45 67".
 */
class PhoneConditions
{
    /** What may stand between the figures of a stored number */
    protected const SEPARATORS = [' ', '+', '-', '/', '.', '(', ')'];

    /**
     * @param string $entered What somebody typed: a number or a part of one, or the text behind a number
     */
    public function write(string $table, string $column, string $entered): string
    {
        $place = '`' . $table . '`.`' . $column . '`';
        $digits = $this->getDigits($entered);

        if ($digits === '' || \preg_match('~^[0-9 ()+\-./]+$~', $entered) !== 1) {
            return $place . " LIKE '%" . (string) KenedoPlatform::getDb()->getEscaped($entered) . "%'";
        }

        [$countryCode, $national] = $this->split($entered);

        $finds = (\preg_match('/^\s*\(?(\+|00)/', $entered) === 1)
            ? $this->findInternational($place, ($countryCode !== '') ? $countryCode . $national : \ltrim($digits, '0'), $national)
            : $this->findNational($place, $digits, $national);

        return '(' . \implode(' OR ', \array_unique($finds)) . ')';
    }

    /**
     * The numbers somebody has to look at: a number is there, but nobody knows its country.
     */
    public function writeWithoutCountryCode(string $table, string $column): string
    {
        $place = '`' . $table . '`.`' . $column . '`';

        return '(' . $place . " REGEXP '[0-9]{3}' AND " . $place . " NOT LIKE '+%')";
    }

    /**
     * From the country code on; a number stored without one is found by the rest.
     *
     * @return list<string>
     */
    protected function findInternational(string $place, string $whole, string $national): array
    {
        $finds = ['(' . $place . " LIKE '+%' AND " . $this->writeDigitsOf($place) . " LIKE '" . $whole . "%')"];

        if ($national !== '') {
            $finds[] = '(' . $place . " NOT LIKE '+%' AND " . $this->writeDigitsOf($place) . " LIKE '%" . $national . "%')";
        }

        return $finds;
    }

    /**
     * Also without the 0 (or 06, 8) dialled within a country, which no stored number has.
     *
     * @return list<string>
     */
    protected function findNational(string $place, string $digits, string $national): array
    {
        $numbers = \array_filter([$digits, \ltrim($digits, '0'), $national], static fn (string $number): bool => $number !== '');

        return \array_map(fn (string $number): string => $this->writeDigitsOf($place) . " LIKE '%" . $number . "%'", \array_values($numbers));
    }

    /**
     * The stored figures alone. REPLACE, because MySQL 5.7 has no REGEXP_REPLACE.
     */
    protected function writeDigitsOf(string $place): string
    {
        foreach (self::SEPARATORS as $separator) {
            $place = 'REPLACE(' . $place . ", '" . $separator . "', '')";
        }

        return $place;
    }

    /**
     * @return array{string, string} The country code and the number in the country, figures only; '' for what it does not say
     */
    protected function split(string $entered): array
    {
        $parts = ConfigboxPhoneHelper::parse($entered, ConfigboxPhoneHelper::getStoreCountryCode()) ?? [];

        return [$this->getDigits($parts['dial'] ?? ''), $this->getDigits($parts['national'] ?? '')];
    }

    protected function getDigits(mixed $text): string
    {
        return \is_scalar($text) ? (string) \preg_replace('/\D/', '', (string) $text) : '';
    }
}
