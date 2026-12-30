<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use KText;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * Every zone a person can pick, with the text it is offered under: the city as the reader's language writes
 * it and the zone's distance from UTC today.
 *
 * The list is made once for the request, in the language of the first question, and kept in the cache for the half hour:
 * every form of a customer, a country or a state has it, and so has the empty record of a new visitor.
 */
class ZoneOptions
{
    /** @var array<string, array<string, string>>|null The zones by region, made when first asked */
    protected ?array $grouped = null;

    /** @var array<string, string> What ICU answers for a zone it has no city of, by locale */
    protected array $unknownCities = [];

    public function __construct(protected Cache $cache)
    {
    }

    /**
     * Every zone, grouped by region, for a select.
     *
     * @return array<string, array<string, string>> Region label => [zone name => "City (UTC+01:00)"]
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getZoneOptions')]
    public function getGrouped(): array
    {
        // The clocks change on a full or a half hour of UTC, wherever they do. A save clears it as well: a store's own
        // build() may offer what its records say
        $now = $this->getNow();
        $halfHour = $now->format('Y-m-d H.') . (((int) $now->format('i') < 30) ? '0' : '1');

        return $this->grouped ??= $this->cache->rememberUntilPurge(
            'timezones.' . KText::getLanguageTag(),
            $halfHour,
            fn (): array => $this->build(),
            [Cache::TAG_UNKNOWN]
        );
    }

    /**
     * Zone choices as a flat list - for KenedoProperty dropdowns, which take no option groups.
     *
     * @return array<string, string> Zone name => "Europe / Vienna (UTC+01:00)"
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getZoneChoices')]
    public function getChoices(): array
    {
        $choices = [];

        foreach ($this->getGrouped() as $group => $zones) {
            foreach ($zones as $name => $label) {
                $choices[$name] = ($name === 'UTC') ? $label : $group . ' / ' . $label;
            }
        }

        return $choices;
    }

    /**
     * The property definition of a "time zone" field of an admin form (store default, country, state, customer):
     * a searchable dropdown of every zone, empty allowed.
     *
     * @param string $name Column
     * @param string $emptyLabel What the empty choice means on this form
     * @return array<string, mixed>
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getPropertyDefinition')]
    public function getPropertyDefinition(string $name, string $label, string $tooltip, string $emptyLabel, int $positionForm, string $apiTitle, string $apiDescription): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'tooltip' => $tooltip,
            'type' => 'dropdown',
            'dataType' => 'varchar(64)',
            'nullable' => true,
            'choices' => ['' => $emptyLabel] + $this->getChoices(),
            'searchable' => true,
            'default' => '',
            'required' => 0,
            'positionForm' => $positionForm,
            'apiTitle' => $apiTitle,
            'apiDescription' => $apiDescription,
        ];
    }

    /**
     * @return array<string, array<string, string>> Region label => [zone name => label]
     */
    protected function build(): array
    {
        $regions = $this->getRegionLabels();
        $now = $this->getNow();
        $options = [];

        // The city as the reader's language writes it ("Wien", not "Vienna"): ICU's exemplar city (pattern
        // VVV). English keeps the zone's own name, which is English already.
        $locale = \str_replace('-', '_', (string) KText::getLanguageTag());
        $localCities = \class_exists('IntlDateFormatter') && \stripos($locale, 'en') !== 0;

        foreach (DateTimeZone::listIdentifiers() as $name) {
            $parts = \explode('/', $name, 2);
            $region = $parts[0];
            $place = isset($parts[1]) ? \str_replace(['_', '/'], [' ', ' / '], $parts[1]) : $name;

            if ($localCities && isset($parts[1])) {
                $city = $this->getLocalCity($name, $locale);

                if ($city !== '') {
                    $place = $city;
                }
            }

            $offset = (new DateTimeZone($name))->getOffset($now);
            $label = $place . ' (UTC' . (($offset < 0) ? '-' : '+') . \sprintf('%02d:%02d', \intdiv(\abs($offset), 3600), \intdiv(\abs($offset) % 3600, 60)) . ')';

            $options[$regions[$region] ?? $region][$name] = $label;
        }

        return $options;
    }

    /**
     * @return DateTimeInterface The moment the zones' distances from UTC are told for
     */
    protected function getNow(): DateTimeInterface
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /**
     * A zone's city in a language, '' where ICU has none of its own (it answers "Unknown City" in that language,
     * or the zone id) - the caller keeps the zone's own name then.
     *
     * @param string $zone IANA zone name
     * @param string $locale e.g. de_DE
     */
    protected function getLocalCity(string $zone, string $locale): string
    {
        try {
            if (!isset($this->unknownCities[$locale])) {
                $probe = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'Etc/Unknown', null, 'VVV');
                $this->unknownCities[$locale] = (string) $probe->format(0);
            }

            $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'VVV');
            $city = (string) $formatter->format(0);
        } catch (Throwable) {
            return '';
        }

        if ($city === '' || $city === $this->unknownCities[$locale] || \str_contains($city, '/')) {
            return '';
        }

        return $city;
    }

    /**
     * @return array<string, string> IANA region => label
     */
    protected function getRegionLabels(): array
    {
        return [
            'Africa' => (string) KText::_('TIMEZONE_REGION_AFRICA', 'Africa'),
            'America' => (string) KText::_('TIMEZONE_REGION_AMERICA', 'Americas'),
            'Antarctica' => (string) KText::_('TIMEZONE_REGION_ANTARCTICA', 'Antarctica'),
            'Arctic' => (string) KText::_('TIMEZONE_REGION_ARCTIC', 'Arctic'),
            'Asia' => (string) KText::_('TIMEZONE_REGION_ASIA', 'Asia'),
            'Atlantic' => (string) KText::_('TIMEZONE_REGION_ATLANTIC', 'Atlantic'),
            'Australia' => (string) KText::_('TIMEZONE_REGION_AUSTRALIA', 'Australia'),
            'Europe' => (string) KText::_('TIMEZONE_REGION_EUROPE', 'Europe'),
            'Indian' => (string) KText::_('TIMEZONE_REGION_INDIAN', 'Indian Ocean'),
            'Pacific' => (string) KText::_('TIMEZONE_REGION_PACIFIC', 'Pacific'),
            'UTC' => (string) KText::_('TIMEZONE_REGION_UTC', 'Universal'),
        ];
    }
}
