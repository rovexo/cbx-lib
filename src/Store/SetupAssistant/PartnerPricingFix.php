<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxCommerceEnums;
use ConfigboxEntityApiHelper;
use Exception;
use KenedoModel;
use KLog;
use KText;
use Rovexo\CbxCore\Customer\Companies\CompanyMemory;
use Rovexo\CbxCore\Customer\CustomerGroups;
use Rovexo\CbxCore\Customer\Partners\PartnerPricingModes;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * Sales partners that may order, but get their prices on request (checklist partner-order-pricing): the one-click
 * fix of the sales partners step.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\PartnerPricingFix`.
 */
class PartnerPricingFix
{
    public function __construct(
        protected CommerceMode $commerceMode,
        protected PartnerProgram $partnerProgram,
        protected PartnerPricingModes $pricingModes,
        protected CustomerGroups $customerGroups,
        protected CompanyMemory $companyMemory
    ) {
    }

    /**
     * What the fix would do: each partner the check flags, and whether the fix can change it. The fix lets the
     * partner's quotes be calculated right away (its own pricing set to Automatic) - so it orders from the cart as
     * its record says. A partner whose customer group may not see prices is left alone: its group decides, and
     * changing the group would change it for everybody in it.
     *
     * @return list<array{id: int, name: string, fixable: bool, from: string, to: string, reason: string}> from (the
     *         pricing it has, in words), to ('' when not fixable), reason (why not, '' when fixable)
     */
    #[LegacyName('ConfigboxSetupAssistant::getPartnerPricingFixPlan')]
    public function getPlan(): array
    {
        $plan = [];
        $modes = $this->getModeLabels();

        if (!$this->commerceMode->isEnabled() || !$this->partnerProgram->isEnabled()) {
            return $plan;
        }

        foreach ($this->pricingModes->getPartnersWithOrderConflict() as $partner) {
            $groupId = !empty($partner->customer_group_id) ? StepValues::number($partner->customer_group_id) : 0;
            $group = $groupId ? $this->customerGroups->get($groupId) : null;
            $own = !empty($partner->pricing_mode) ? StepValues::text($partner->pricing_mode) : 'inherit';

            $entry = [
                'id' => StepValues::number($partner->id ?? 0),
                'name' => StepValues::text($partner->company_name ?? ''),
                'fixable' => true,
                'from' => isset($modes[$own]) ? StepValues::text($modes[$own]) : $own,
                'to' => isset($modes['auto']) ? StepValues::text($modes['auto']) : 'auto',
                'reason' => '',
            ];

            if ($group && empty($group->enable_see_pricing)) {
                $entry['fixable'] = false;
                $entry['to'] = '';
                $entry['reason'] = \sprintf(StepValues::text(KText::_('SETUP_PARTNER_FIX_GROUP', 'its customer group %s may not see prices, so its prices stay on request. Change that on the customer group if it should.')), StepValues::text($group->title ?? ''));
            }

            $plan[] = $entry;
        }

        return $plan;
    }

    /**
     * Lets the quotes of the given flagged partners be calculated right away. Only partners the check flags NOW and
     * the plan can fix are changed - whatever else is asked for is left alone. Through the company model (its
     * validation, the regional sales manager's limits, its webhook).
     *
     * @param array<array-key, mixed> $ids The partners the confirm listed
     * @return array{changed: list<string>, skipped: list<array{name: string, reason: string}>} changed (names)
     */
    #[LegacyName('ConfigboxSetupAssistant::fixPartnerPricing')]
    public function fix(array $ids): array
    {
        $wanted = \array_flip(\array_map([StepValues::class, 'number'], $ids));
        $result = ['changed' => [], 'skipped' => []];

        foreach ($this->getPlan() as $entry) {
            if (!isset($wanted[$entry['id']])) {
                continue;
            }

            if (!$entry['fixable']) {
                $result['skipped'][] = ['name' => $entry['name'], 'reason' => $entry['reason']];
                continue;
            }

            try {
                $this->setAutomatic($entry['id']);
            } catch (Exception $e) {
                $result['skipped'][] = ['name' => $entry['name'], 'reason' => $e->getMessage()];
                continue;
            }

            $result['changed'][] = $entry['name'];
            KLog::log('Setup assistant: sales partner ' . $entry['id'] . ' ("' . $entry['name'] . '") pricing set to automatic (it may place orders).', 'debug');
        }

        $this->companyMemory->forget();

        return $result;
    }

    /**
     * @return array<array-key, mixed> A partner's pricing mode => what people call it
     */
    protected function getModeLabels(): array
    {
        return StepValues::map(ConfigboxCommerceEnums::salesPartnerPricingMode());
    }

    /**
     * Sets a partner's own pricing to Automatic, through the company model.
     *
     * @throws Exception What the model refuses (validation, the manager's limits)
     */
    protected function setAutomatic(int $companyId): void
    {
        ConfigboxEntityApiHelper::updateForModel(KenedoModel::getModel('ConfigboxModelCompany'), 'company', $companyId, ['pricing_mode' => 'auto']);
    }
}
