<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use CbSettings;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatmentRules;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\CountryNames;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * What the country rules are read with: the store's country, and its answers to "Who buys from you?" (setting
 * buyer_types) and "Where do you deliver?" (delivery_areas).
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\StoreAnswers`.
 */
class StoreAnswers
{
    public const BUYERS_CONSUMERS = 'consumers';
    public const BUYERS_BUSINESSES = 'businesses';
    public const BUYERS_BOTH = 'both';

    public const AREA_HOME = 'home';
    public const AREA_REGION = 'region';
    public const AREA_WORLD = 'world';

    public function __construct(
        protected Database $database,
        protected StoreRecords $storeRecords,
        protected Countries $countries,
        protected CountryNames $countryNames
    ) {
    }

    /**
     * The store's country reads its one column, not the whole store record: the settings' property definitions ask
     * for it (the withdrawal period's help), and those are read while migrating too (update 3.8.29, KLog's limits) -
     * before later updates add columns the store record's model names (shopcompanyname, 3.8.521), which failed
     * every fresh install's log with "Unknown column".
     *
     * @return string The store's country as ISO 3166 alpha-2 ('' while Store information has none)
     */
    #[LegacyName('ConfigboxComplianceRules::getStoreCountryIso')]
    public function getCountryCode(): string
    {
        $countryId = (int) $this->database->getValue('SELECT `country_id` FROM `#__cbx_shopdata` WHERE `id` = :id', ['id' => $this->storeRecords->getStoreId()]);

        if (!$countryId) {
            return '';
        }

        return \strtoupper(\trim((string) $this->countries->getCode($countryId)));
    }

    /**
     * @param string $iso ISO 3166 alpha-2, in either case
     * @return string The country's name in the reader's language ('' for none); the code itself for a country the
     *                store does not list
     */
    #[LegacyName('ConfigboxComplianceRules::getCountryName')]
    public function getCountryName(string $iso): string
    {
        $iso = \strtoupper(\trim($iso));

        if ($iso === '') {
            return '';
        }

        $id = (int) $this->countries->getIdByCode($iso);
        $name = $id ? $this->countries->getName($id) : $iso;

        return $this->countryNames->localize($iso, $name);
    }

    /**
     * @param string $iso ISO 3166 alpha-2, in either case; spaces around it make it no country
     */
    #[LegacyName('ConfigboxComplianceRules::isEuCountry')]
    public function isEuCountry(string $iso): bool
    {
        return \in_array(\strtoupper($iso), TaxTreatmentRules::EU_COUNTRIES, true);
    }

    /**
     * @return string consumers | businesses | both ("Who buys from you?"); both while never answered
     */
    #[LegacyName('ConfigboxComplianceRules::getBuyerTypes')]
    public function getBuyerTypes(): string
    {
        $value = LooseValues::text($this->getSetting('buyer_types', self::BUYERS_BOTH));

        return \in_array($value, [self::BUYERS_CONSUMERS, self::BUYERS_BUSINESSES, self::BUYERS_BOTH], true) ? $value : self::BUYERS_BOTH;
    }

    /**
     * @return list<string> home, region, world - those ticked ("Where do you deliver?"); [] while never answered
     */
    #[LegacyName('ConfigboxComplianceRules::getDeliveryAreas')]
    public function getDeliveryAreas(): array
    {
        return $this->cleanDeliveryAreas(LooseValues::text($this->getSetting('delivery_areas', '')));
    }

    /**
     * @param string|array<array-key, mixed> $areas The areas as a list or as one text with commas
     * @return list<string> Those of home, region and world that are among them, in that order
     */
    #[LegacyName('ConfigboxComplianceRules::cleanDeliveryAreas')]
    public function cleanDeliveryAreas(string|array $areas): array
    {
        if (!\is_array($areas)) {
            $areas = \explode(',', $areas);
        }

        $areas = \array_map(static fn (mixed $area): string => \trim(LooseValues::text($area)), $areas);

        return \array_values(\array_intersect([self::AREA_HOME, self::AREA_REGION, self::AREA_WORLD], $areas));
    }

    /**
     * "Germany · consumers and businesses · delivering in the EU" - the line on top of the switches.
     *
     * @return string '' while the store has no country
     */
    #[LegacyName('ConfigboxComplianceRules::getSummaryLine')]
    public function getSummaryLine(): string
    {
        $iso = $this->getCountryCode();

        if ($iso === '') {
            return '';
        }

        $parts = [$this->getCountryName($iso)];

        $parts[] = match ($this->getBuyerTypes()) {
            self::BUYERS_CONSUMERS => KText::_('COMPLIANCE_SUMMARY_CONSUMERS', 'consumers'),
            self::BUYERS_BUSINESSES => KText::_('COMPLIANCE_SUMMARY_BUSINESSES', 'businesses only'),
            default => KText::_('COMPLIANCE_SUMMARY_BOTH', 'consumers and businesses'),
        };

        $areas = $this->getDeliveryAreas();

        if (\in_array(self::AREA_WORLD, $areas, true)) {
            $parts[] = KText::_('COMPLIANCE_SUMMARY_WORLD', 'delivering abroad');
        } elseif (\in_array(self::AREA_REGION, $areas, true)) {
            $parts[] = $this->isEuCountry($iso) ? KText::_('COMPLIANCE_SUMMARY_EU', 'delivering in the EU') : KText::_('COMPLIANCE_SUMMARY_REGION', 'delivering in your country');
        } elseif ($areas) {
            $parts[] = KText::_('COMPLIANCE_SUMMARY_HOME', 'delivering at home');
        }

        return \implode(' · ', $parts);
    }

    /**
     * @return mixed The stored setting, the default for one the settings do not have
     */
    protected function getSetting(string $name, string $default): mixed
    {
        return CbSettings::getInstance()->get($name, $default);
    }
}
