<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use Collator;
use KText;
use Locale;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * What a country is called in the reader's language. The store's country table holds one, English, name per
 * country; pickers, addresses and documents show "Österreich" on a German page where PHP knows the name (the intl
 * extension), else the store's name. For display only - never store such a name or compare with it.
 */
class CountryNames
{
    /**
     * A country's name in the reader's language ("Österreich" on a German page) where PHP knows it, else the
     * store's name.
     *
     * @param string $country2Code ISO 3166-1 alpha-2
     * @param string $storeName The name the store keeps (the fallback)
     */
    #[LegacyName('ConfigboxCountryHelper::getLocalizedName')]
    public function localize(string $country2Code, string $storeName): string
    {
        $locale = $this->getDisplayLocale();
        $code = \strtoupper(\trim($country2Code));

        if ($locale === '' || $code === '') {
            return $storeName;
        }

        $local = (string) Locale::getDisplayRegion('-' . $code, $locale);

        // An unknown code comes back as itself - the store's name is better then
        return ($local !== '' && $local !== $code) ? $local : $storeName;
    }

    /**
     * The locale whose country names a list should show, '' to keep the store's own names. English keeps them (the
     * table's names are English already, and the store chose them - ICU would rename some, "Russian Federation" to
     * "Russia").
     *
     * @return string e.g. de_DE, '' for English or without the intl extension
     */
    public function getDisplayLocale(): string
    {
        if (!\class_exists('Locale')) {
            return '';
        }

        $locale = \str_replace('-', '_', (string) KText::getLanguageTag());

        return (\stripos($locale, 'en') === 0) ? '' : $locale;
    }

    /**
     * Puts the names of a list of country records in the reader's language and sorts it the way that language sorts
     * ("Österreich" with the O's) - the storefront's pickers listed "Austria" on a German page, so typing "Österr"
     * found nothing. The store's ordering stays first. The records themselves get the name.
     *
     * @param list<object> $countries Records with country_2_code, country_name, ordering
     * @return list<object>
     */
    public function localizeRecords(array $countries): array
    {
        $locale = $this->getDisplayLocale();

        if ($locale === '' || $countries === []) {
            return $countries;
        }

        $keys = [];

        foreach ($countries as $index => $country) {
            $row = new Row(\get_object_vars($country));
            $name = $this->localize($row->string('country_2_code'), $row->string('country_name'));
            if ($country instanceof \stdClass) {
                $country->country_name = $name;
            }
            $keys[$index] = [$row->int('ordering'), $name];
        }

        $collator = $this->getCollator($locale);
        \uksort($countries, fn (int $a, int $b): int => $this->compare($keys[$a], $keys[$b], $collator));

        return \array_values($countries);
    }

    /**
     * As localizeRecords(), for rows that are arrays.
     *
     * @param list<array<string, mixed>> $countries Rows with country_2_code, country_name, ordering
     * @return list<array<string, mixed>>
     */
    public function localizeRows(array $countries): array
    {
        $locale = $this->getDisplayLocale();

        if ($locale === '' || $countries === []) {
            return $countries;
        }

        $keys = [];

        foreach ($countries as $index => $country) {
            $row = new Row($country);
            $name = $this->localize($row->string('country_2_code'), $row->string('country_name'));
            $countries[$index]['country_name'] = $name;
            $keys[$index] = [$row->int('ordering'), $name];
        }

        $collator = $this->getCollator($locale);
        \uksort($countries, fn (int $a, int $b): int => $this->compare($keys[$a], $keys[$b], $collator));

        return \array_values($countries);
    }

    /**
     * @return Collator|null What sorts names the way a language does; null without the intl extension
     */
    protected function getCollator(string $locale): ?Collator
    {
        return \class_exists('Collator') ? new Collator($locale) : null;
    }

    /**
     * @param array{0: int, 1: string} $a A country's place in the store's order and its name
     * @param array{0: int, 1: string} $b
     */
    protected function compare(array $a, array $b, ?Collator $collator): int
    {
        if ($a[0] !== $b[0]) {
            return $a[0] <=> $b[0];
        }

        return ($collator !== null) ? (int) $collator->compare($a[1], $b[1]) : \strcmp($a[1], $b[1]);
    }
}
