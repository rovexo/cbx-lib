<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Store\Compliance\ComplianceFeatures;
use Rovexo\CbxCore\Store\Compliance\ComplianceLog;
use Rovexo\CbxCore\Store\Compliance\ComplianceMemory;
use Rovexo\CbxCore\Store\Compliance\ComplianceTexts;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;
use Rovexo\CbxCore\Store\Compliance\SettingsFields;
use Rovexo\CbxCore\Store\Compliance\StoreAnswers;
use Rovexo\CbxCore\Store\Compliance\SwitchAvailability;
use Rovexo\CbxCore\Store\Compliance\WithdrawalHelpTexts;

/**
 * What the setup assistant asks of the legal and tax rules: the help texts of the withdrawal fields, whether a
 * group of features is on, the country step's answers and its log.
 *
 * It asks the services of the rules under `Store\Compliance` and gives the setup assistant one place to ask them,
 * with the answers in the shapes its steps take.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupCompliance`.
 */
class SetupCompliance
{
    public function __construct(
        protected WithdrawalHelpTexts $withdrawalHelp,
        protected StoreAnswers $storeAnswers,
        protected ComplianceFeatures $features,
        protected SwitchAvailability $switchAvailability,
        protected FeatureSwitches $featureSwitches,
        protected SettingsFields $settingsFields,
        protected ComplianceLog $log,
        protected ComplianceTexts $texts,
        protected ComplianceMemory $memory
    ) {
    }

    /**
     * @return mixed The least withdrawal period by the country rules of the store's country, '' where they have
     *               no figure
     */
    public function getWithdrawalPeriodHelp(): mixed
    {
        return $this->withdrawalHelp->getPeriodHelp();
    }

    /**
     * @return mixed When the law starts the withdrawal period for goods, and what CBX counts from
     */
    public function getWithdrawalStartHelp(): mixed
    {
        return $this->withdrawalHelp->getStartHelp();
    }

    /**
     * @return mixed What the store's own estimate of the way to the customer is for
     */
    public function getWithdrawalDeliveryDaysHelp(): mixed
    {
        return $this->withdrawalHelp->getDeliveryDaysHelp();
    }

    /**
     * @return bool Whether the store's country is in the EU
     */
    public function isStoreInEu(): bool
    {
        return $this->storeAnswers->isEuCountry($this->storeAnswers->getCountryCode());
    }

    /**
     * @param string|null $iso The country's ISO 3166-1 alpha-2 code
     */
    public function isEuCountry(?string $iso): bool
    {
        return $this->storeAnswers->isEuCountry($iso ?? '');
    }

    /**
     * @return array<array-key, mixed>|null The legal or tax feature's definition; null for one there is none of
     */
    public function getFeature(string $feature): ?array
    {
        $definition = $this->features->get($feature);

        return ($definition !== null && $definition !== []) ? $definition : null;
    }

    /**
     * @return array<array-key, array<array-key, mixed>> Every legal and tax feature
     */
    public function getFeatures(): array
    {
        $out = [];

        foreach ($this->features->getAll() as $key => $feature) {
            if (\is_array($feature)) {
                $out[$key] = $feature;
            }
        }

        return $out;
    }

    public function isSwitchable(string $feature): bool
    {
        return $this->switchAvailability->isSwitchable($feature);
    }

    public function isFeatureOn(string $feature): bool
    {
        return $this->featureSwitches->isFeatureOn($feature);
    }

    /**
     * @return list<string> The switches this store can set (its platform, its licence)
     */
    public function getAvailableSettings(): array
    {
        return $this->settingsFields->getOnThisPlatform();
    }

    /**
     * @return bool Whether somebody ticked the disclaimer of the country step before
     */
    public function isDisclaimerConfirmed(): bool
    {
        return $this->log->getDisclaimerConfirmation() !== null;
    }

    /**
     * @return string consumers | businesses | both: what was posted when it is one of the first two, else both
     */
    public function cleanBuyers(mixed $buyers): string
    {
        return \in_array($buyers, [StoreAnswers::BUYERS_CONSUMERS, StoreAnswers::BUYERS_BUSINESSES], true)
            ? StepValues::text($buyers)
            : StoreAnswers::BUYERS_BOTH;
    }

    /**
     * @param array<array-key, mixed> $areas As posted
     * @return list<string> home, region, world: the ones among them, in that order
     */
    public function cleanDeliveryAreas(array $areas): array
    {
        return $this->storeAnswers->cleanDeliveryAreas(StepValues::texts($areas));
    }

    /**
     * Notes who ticked the disclaimer, and when.
     */
    public function logDisclaimer(): void
    {
        $this->log->log(ComplianceLog::ACTION_DISCLAIMER, '', $this->texts->getDisclaimer('tick'));
    }

    /**
     * Notes the answers of the country step.
     *
     * @param string $note The answers as JSON
     */
    public function logProfile(string $note): void
    {
        $this->log->log(ComplianceLog::ACTION_PROFILE, '', $note);
    }

    /**
     * Drops what the rules read of the store (its country, its answers).
     */
    public function forget(): void
    {
        $this->memory->forget();
    }
}
