<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoSystemException;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Compliance\ComplianceTexts;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * The country step: stores the country (Store information), "Who buys from you?", "Where do you deliver?" and the
 * legal and tax switches.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\ComplianceStep`.
 */
class ComplianceStep
{
    public function __construct(
        protected SetupCompliance $compliance,
        protected StepFieldStore $fieldStore,
        protected StoreSteps $storeSteps,
        protected Countries $countries,
        protected ComplianceTexts $texts
    ) {
    }

    /**
     * The disclaimer must be ticked once per store (who and when is logged); "Set up later" needs no tick.
     *
     * @param string                  $buyers   consumers | businesses | both
     * @param array<array-key, mixed> $areas    home, region, world
     * @param array<array-key, mixed> $switches setting => 0|1, only the legal and tax switches are taken
     * @param bool                    $ticked   the disclaimer's tick
     * @throws KenedoValidationException|KenedoSystemException
     */
    #[LegacyName('ConfigboxSetupAssistant::storeCompliance')]
    public function store(int $countryId, mixed $buyers, array $areas, array $switches, bool $ticked): void
    {
        $confirmedBefore = $this->compliance->isDisclaimerConfirmed();

        if (!$confirmedBefore && !$ticked) {
            throw new KenedoValidationException(KText::_('SETUP_ASSISTANT_COUNTRY_TICK_NEEDED_SAVE', 'Please tick this to save the step – or choose “Set up later”.'), [[
                'field' => 'compliance_disclaimer',
                'label' => $this->texts->getDisclaimer('tick'),
                'message' => KText::_('SETUP_ASSISTANT_COUNTRY_TICK_NEEDED_SAVE', 'Please tick this to save the step – or choose “Set up later”.'),
            ]]);
        }

        if ($countryId === 0) {
            // Said with the field's name (not its form name) and where the country is set: "Your business", or Store
            // information where the platform has no such step (Magento)
            $place = isset($this->storeSteps->getAll()['business']) ? KText::_('SETUP_STEP_BUSINESS', 'Your business') : KText::_('Store Information');
            $message = \sprintf(StepValues::text(KText::_('SETUP_ASSISTANT_COUNTRY_NEEDED_IN', 'Set the country of your business in “%s” first.')), StepValues::text($place));

            throw new KenedoValidationException($message, [[
                'field' => 'country_id',
                'label' => KText::_('SETUP_ASSISTANT_COUNTRY_LABEL', 'Country of your business'),
                'message' => $message,
            ]]);
        }

        $this->fieldStore->setPosted('country_id', $countryId);
        $this->fieldStore->store('ConfigboxModelShopData', 1, ['country_id']);
        $this->compliance->forget();

        $buyers = $this->compliance->cleanBuyers($buyers);
        $areas = $this->compliance->cleanDeliveryAreas($areas);

        $fields = ['buyer_types', 'delivery_areas'];
        $this->fieldStore->setPosted('buyer_types', $buyers);
        $this->fieldStore->setPosted('delivery_areas', \implode(',', $areas));

        $allowed = [];
        $euOnly = [];

        foreach ($this->compliance->getFeatures() as $feature) {
            $setting = StepValues::text($feature['setting'] ?? '');
            if ($setting !== '') {
                $allowed[$setting] = true;
                if (!empty($feature['euOnly'])) {
                    $euOnly[$setting] = true;
                }
            }
        }

        $available = \array_flip($this->compliance->getAvailableSettings());
        $iso = $this->countries->getCode($countryId);
        $outsideEu = !$this->compliance->isEuCountry($iso);

        // buyer_types and delivery_areas are 'invisible' on the Settings form - this step draws them
        $drawnHere = ['buyer_types', 'delivery_areas'];

        foreach ($switches as $setting => $value) {
            $setting = (string) $setting;
            if (isset($allowed[$setting]) && isset($available[$setting])) {
                $on = (StepValues::text($value) === '1');
                $this->fieldStore->setPosted($setting, $on ? 1 : 0);
                $fields[] = $setting;
                // An EU-only feature of a store outside the EU is not switchable there, so the Settings form makes it
                // invisible and the field store would keep its stored value. The step said saving switches it off:
                // switching off is the one change taken for it.
                if (!$on && $outsideEu && isset($euOnly[$setting])) {
                    $drawnHere[] = $setting;
                }
            }
        }

        $this->fieldStore->store('ConfigboxModelConfig', 1, $fields, $drawnHere);

        if (!$confirmedBefore) {
            $this->compliance->logDisclaimer();
        }

        $this->compliance->logProfile((string) \json_encode(['country' => $this->countries->getCode($countryId), 'buyers' => $buyers, 'areas' => $areas]));
    }
}
