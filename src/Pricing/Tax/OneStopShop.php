<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use CbSettings;
use KenedoObserver;
use KenedoProperty;
use KText;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * EU distance sales of goods to consumers: whose VAT rate they pay, and the One-Stop Shop (OSS).
 *
 * A seller in an EU member state that delivers goods to a CONSUMER in another member state (treatment `standard` with
 * a delivery country in the EU that is not the seller's) charges
 *   - the rate of the DESTINATION country when it is registered for the One-Stop Shop, or when its cross-border sales
 *     to consumers in the EU exceeded EUR 10,000 (net, all member states together) in the current or the previous
 *     calendar year (Art. 33(a), Art. 59c Directive 2006/112/EC; DistanceSalesThreshold counts them);
 *   - its own country's rate otherwise.
 *
 * The store setting `oss_mode` (Settings - EU One-Stop Shop) says which applies:
 *   off         Not set up: the rate entered for the delivery country applies, as it always did (a country without
 *               a rate of its own gets the class's default rate). The threshold is still counted and the dashboard
 *               warns as it comes near. Default - nothing changes for a store until it chooses.
 *   threshold   Not registered: the store's own country's rate until the threshold is exceeded, the destination's
 *               from then on (for the rest of that year and the whole next one).
 *   registered  Registered for the One-Stop Shop: always the destination country's rate.
 *
 * Where a document is taxed is recorded with it: `taxation_country` on the document, its lines and tax rows, and
 * `oss_scheme` = 1 where that is another member state than the seller's (the sales the OSS return declares,
 * ConfigboxTaxReport). `delivery_country` and `eur_rate` (EUR per unit of the document's currency on its day,
 * EuroAmounts) let the threshold be counted.
 *
 * Gross prices kept the same (`oss_keep_gross`, default off): a consumer abroad pays the gross price a consumer at home
 * pays; the net is worked back from it with the destination rate (getGrossKeepFactor()), so the store's margin moves
 * with the destination's rate - lower where the rate is higher.
 *
 * Event: onConfigboxOssGrossKeepFactor(&$factor, $taxClassId, $treatment) - a store changes or switches off "same
 * consumer prices in every EU country" for a class or a country.
 *
 * @see docs/technical/com_configbox_tax_treatment.md §5, docs/admin-guide/commerce/set-up-taxes.md
 */
class OneStopShop
{
    public const MODE_OFF = 'off';
    public const MODE_THRESHOLD = 'threshold';
    public const MODE_REGISTERED = 'registered';

    public function __construct(
        protected DistanceSalesThreshold $threshold,
        protected TaxRateResolver $taxRates,
        protected TaxTreatmentRules $rules,
        protected TaxFigures $figures,
        protected Countries $countries,
        protected CachePurge $cachePurge,
        protected Database $database,
        protected FeatureSwitches $featureSwitches,
        protected StoreDays $days,
    ) {
    }

    /**
     * Whether this platform offers the One-Stop Shop at all - not where the host shop works out the tax of its own
     * orders (Magento: its own tax rules charge the destination's rate). One source of truth with the tax reports:
     * the event onConfigboxTaxReportIsOffered decides both.
     */
    #[LegacyName('ConfigboxOss::isOffered')]
    public function isOffered(): bool
    {
        return $this->figures->isOffered();
    }

    /**
     * @return string One of the MODE constants: off | threshold | registered
     */
    #[LegacyName('ConfigboxOss::getMode')]
    public function getMode(): string
    {
        // Switched off (Settings, Legal and tax: "EU One-Stop Shop"): the mode is kept for switching back on
        if (!$this->featureSwitches->isFeatureOn('oss')) {
            return self::MODE_OFF;
        }

        return $this->getStoredMode();
    }

    /**
     * The stored oss_mode, whether or not the One-Stop Shop switch is on: what the settings form shows and keeps.
     *
     * @return string One of the MODE constants: off | threshold | registered
     */
    #[LegacyName('ConfigboxOss::getStoredMode')]
    public function getStoredMode(): string
    {
        $mode = CbSettings::getInstance()->get('oss_mode');

        return in_array($mode, [self::MODE_THRESHOLD, self::MODE_REGISTERED], true) ? $mode : self::MODE_OFF;
    }

    /**
     * Settings property oss_registered, read: the Yes/No of the settings form (registered or not).
     *
     * @param KenedoProperty|null $property The property that asks (the callback's first parameter; not looked at)
     * @param object|null $record The settings record being loaded; without one, or without oss_mode in it, the
     *                            stored mode
     * @return int 1 for registered, 0 otherwise
     */
    #[LegacyName('ConfigboxOss::loadRegisteredSetting')]
    public function loadRegisteredSetting(?KenedoProperty $property = null, ?object $record = null): int
    {
        $row = Row::of($record);
        $mode = ($row !== null && $row->has('oss_mode')) ? $row->string('oss_mode') : $this->getStoredMode();

        return ($mode === self::MODE_REGISTERED) ? 1 : 0;
    }

    /**
     * Settings property oss_registered, written: Yes = registered, No = by the threshold. A store on MODE_OFF stays
     * there on No (it has not chosen yet; its form shows the three-way oss_mode instead).
     *
     * @param bool $registered The Yes/No that was submitted
     * @param KenedoProperty|null $property The property that stores, null when none does
     */
    #[LegacyName('ConfigboxOss::storeRegisteredSetting')]
    public function storeRegisteredSetting(bool $registered, ?KenedoProperty $property = null): void
    {
        // Hidden on the form of a store still on MODE_OFF, where the three-way oss_mode decides: only a Yes (over the
        // API) changes something there
        if ($property !== null && !$property->isVisible() && !$registered) {
            return;
        }

        if ($registered) {
            $mode = self::MODE_REGISTERED;
        } elseif ($this->getStoredMode() === self::MODE_OFF) {
            return;
        } else {
            $mode = self::MODE_THRESHOLD;
        }

        $this->database->run('UPDATE `#__cbx_config` SET `oss_mode` = :mode WHERE `id` = 1', ['mode' => $mode]);
        $this->cachePurge->purge();
    }

    /**
     * The day the store's One-Stop Shop registration took effect (setting oss_registered_since).
     *
     * @return string Y-m-d, '' when not said
     */
    #[LegacyName('ConfigboxOss::getRegisteredSince')]
    public function getRegisteredSince(): string
    {
        $stored = CbSettings::getInstance()->get('oss_registered_since');
        $since = substr(is_scalar($stored) ? (string) $stored : '', 0, 10);

        return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) && $since !== '0000-00-00') ? $since : '';
    }

    /**
     * Whether the registration takes effect only after today.
     */
    #[LegacyName('ConfigboxOss::registeredLater')]
    public function isRegisteredLater(): bool
    {
        $since = $this->getRegisteredSince();

        return ($since !== '' && $since > $this->days->today());
    }

    /**
     * @return array<string, string> The modes with their labels
     */
    #[LegacyName('ConfigboxOss::getModeChoices')]
    public function getModeChoices(): array
    {
        return [
            self::MODE_OFF => KText::_('OSS_MODE_OFF', 'Not set up – the rate entered for the delivery country applies'),
            self::MODE_THRESHOLD => sprintf(
                KText::_('OSS_MODE_THRESHOLD_AMOUNT', 'Not registered – my country\'s rate until EU sales to consumers exceed %s'),
                $this->threshold->getLabel()
            ),
            self::MODE_REGISTERED => KText::_('OSS_MODE_REGISTERED', 'Registered for the One-Stop Shop – the rate of the customer\'s country'),
        ];
    }

    /**
     * Whether a sale to a consumer in another member state is taxed at the destination country's rate.
     *
     * @return bool|null Null for mode off (the delivery country's rate as entered - no decision made here)
     */
    #[LegacyName('ConfigboxOss::chargesDestination')]
    public function chargesDestination(): ?bool
    {
        $mode = $this->getMode();

        if ($mode === self::MODE_REGISTERED && !$this->isRegisteredLater()) {
            return true;
        }

        // Not registered - or registered from a day still to come: the threshold decides until then
        if ($mode === self::MODE_REGISTERED || $mode === self::MODE_THRESHOLD) {
            return $this->threshold->isExceeded();
        }

        return null;
    }

    /**
     * The country whose rate a delivery is taxed at.
     *
     * @param string $kind ConfigboxTaxTreatment kind
     * @param string $storeCode The seller's country (ISO)
     * @param string $deliveryCode The delivery country (ISO, XI for Northern Ireland)
     * @param bool $euRules Whether the EU rules applied
     * @return string ISO code; '' where no tax is due
     */
    #[LegacyName('ConfigboxOss::taxationCountry')]
    public function getTaxationCountry(string $kind, string $storeCode, string $deliveryCode, bool $euRules): string
    {
        if (
            $kind === TaxTreatment::INTRA_EU_EXEMPT || $kind === TaxTreatment::EXPORT_EXEMPT
            || $kind === TaxTreatment::EXEMPT || $kind === TaxTreatment::CUSTOMER_EXEMPT
        ) {
            return '';
        }

        if (!$euRules) {
            return $deliveryCode;
        }

        if ($kind === TaxTreatment::DOMESTIC) {
            return $storeCode;
        }

        if ($kind === TaxTreatment::STANDARD && $this->isDistanceSale($storeCode, $deliveryCode) && $this->chargesDestination() === false) {
            return $storeCode;
        }

        return $deliveryCode;
    }

    /**
     * Goods delivered to another member state than the seller's (a distance sale when the buyer is a consumer).
     */
    #[LegacyName('ConfigboxOss::isDistanceSale')]
    public function isDistanceSale(string $storeCode, string $deliveryCode): bool
    {
        return $storeCode !== $deliveryCode && $this->rules->isEuCountry($storeCode) && $this->rules->isEuCountry($deliveryCode);
    }

    /**
     * Gross prices kept the same across the EU: the factor a consumer's net is multiplied with so that net plus the
     * destination's tax is the gross a consumer at home pays. 1 where it does not apply (setting off, not a consumer
     * abroad taxed at their country's rate, or the same rate).
     *
     * @param object|null $treatment ConfigboxTaxTreatment's answer
     */
    #[LegacyName('ConfigboxOss::grossKeepFactor')]
    public function getGrossKeepFactor(int $taxClassId, ?object $treatment): float
    {
        $answer = Row::of($treatment);

        if ($answer === null || !$answer->raw('oss') || !CbSettings::getInstance()->get('oss_keep_gross')) {
            return 1.0;
        }

        $storeCountryId = $this->countries->getIdByCode($answer->string('storeCountryCode')) ?? 0;
        $taxationCountryId = $this->countries->getIdByCode($answer->string('taxationCountryCode')) ?? 0;
        $home = $this->taxRates->resolve($taxClassId, $storeCountryId);
        $there = $this->taxRates->resolve($taxClassId, $taxationCountryId);

        if ($home === null || $there === null || abs($home->rate - $there->rate) < 0.00001) {
            return 1.0;
        }

        $factor = $this->askObservers((1 + $home->rate / 100) / (1 + $there->rate / 100), $taxClassId, $treatment);

        // Whatever an observer left is taken as a number, as it always was
        return is_scalar($factor) ? (float) $factor : 0.0;
    }

    /**
     * Lets the store's observers of onConfigboxOssGrossKeepFactor have their say.
     *
     * @param mixed $factor The factor as worked out
     * @param object|null $treatment ConfigboxTaxTreatment's answer
     * @return mixed What they left in its place
     */
    protected function askObservers(mixed $factor, int $taxClassId, ?object $treatment): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxOssGrossKeepFactor', [&$factor, $taxClassId, $treatment]);

        return $factor;
    }
}
