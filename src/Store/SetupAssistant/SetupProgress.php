<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where the whole setup stands, for the assistant's header, the end screen and the dashboard's Store setup card.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupProgress`.
 */
class SetupProgress
{
    public function __construct(
        protected StoreSteps $storeSteps,
        protected StepList $stepList,
        protected StepStates $stepStates,
        protected SetupMemory $memory,
        protected SetupCompliance $compliance
    ) {
    }

    /**
     * requiredLeft holds what selling needs: the required steps not done, and any other step that misses something
     * the checkout needs before it may sell (getSellingItems() - the legal texts). Everything that reads "needed for
     * selling" (readyToSell, the header, the end screen, the dashboard card) reads this one list.
     *
     * @return array<string, mixed> total, done, requiredLeft (keys), readyToSell, open (optional keys left), phases
     *                              (key => total, done, steps: key => state), states (key => the step's state)
     */
    #[LegacyName('ConfigboxSetupAssistant::getProgress')]
    public function get(): array
    {
        $steps = $this->storeSteps->getAll();

        $total = 0;
        $done = 0;
        $requiredLeft = [];
        $open = [];
        $phases = [];
        $states = [];

        foreach (\array_keys($this->stepList->getPhases()) as $phaseKey) {
            $phases[$phaseKey] = ['total' => 0, 'done' => 0, 'steps' => []];
        }

        foreach ($steps as $key => $step) {
            if ($step['type'] === 'summary') {
                continue;
            }

            $state = $this->stepStates->getOf((string) $key);
            $phase = StepValues::text($step['phase']);
            $phases[$phase] ??= ['total' => 0, 'done' => 0, 'steps' => []];

            $states[$key] = $state;
            $total++;
            $phases[$phase]['total']++;
            $phases[$phase]['steps'][$key] = $state['state'];

            if ($state['state'] === StepStates::DONE) {
                $done++;
                $phases[$phase]['done']++;
            } elseif ($step['required'] || $this->getSellingItems(StepValues::map($state['items']))) {
                $requiredLeft[] = $key;
            } else {
                $open[] = $key;
            }
        }

        return [
            'total' => $total,
            'done' => $done,
            'requiredLeft' => $requiredLeft,
            'open' => $open,
            'readyToSell' => ($this->memory->hasChosen() && !$requiredLeft),
            'phases' => $phases,
            'states' => $states,
        ];
    }

    /**
     * Of a step's missing things (the step's state, items), those that keep the store from selling although the
     * step itself is not required: the legal texts the checkout needs. The checklist names them only while the legal
     * checkout is on (the country rules and switches decide) and the terms, the delivery information or the
     * withdrawal policy is not written or still has places to fill in; and no privacy policy at all while the legal
     * checkout is on. Where there is no legal step (Magento: the checkout is the host's), there are no such items.
     * A store adds or removes kinds with onConfigboxSetupSellingItems.
     *
     * @param array<array-key, mixed> $items
     * @return array<array-key, mixed> The items among them that block selling
     */
    #[LegacyName('ConfigboxSetupAssistant::getSellingItems')]
    public function getSellingItems(array $items): array
    {
        $legalCheckout = null;
        $out = [];

        foreach ($items as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $blocks = false;

            if ($item['key'] === 'legal-texts') {
                $blocks = true;
            } elseif ($item['key'] === 'privacy-page' && $item['level'] === SetupChecklist::LEVEL_IMPORTANT) {
                $legalCheckout ??= $this->compliance->isFeatureOn('legal_checkout');
                $blocks = $legalCheckout;
            }

            if ($blocks) {
                $out[] = $item;
            }
        }

        return $this->askStore($items, $out);
    }

    /**
     * @param array<array-key, mixed> $items The step's missing things
     * @param array<array-key, mixed> $out   The ones that block selling
     * @return array<array-key, mixed> What the store's handlers made of them
     */
    protected function askStore(array $items, array $out): array
    {
        KenedoObserver::triggerEvent('onConfigboxSetupSellingItems', [$items, &$out]);

        return $out;
    }
}
