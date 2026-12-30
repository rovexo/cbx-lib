<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Tax\OneStopShop;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * What a done step has set, in a few words - the upgrade welcome's line under "Already set from your shop". A step
 * that is a class says it itself (ConfigboxSetupStep::getSummary()); for the shipped steps of other types it is
 * worked out here.
 *
 * A store adds the line of a step of its own by replacing this class with
 * `CbxCustom\Store\SetupAssistant\StepSummaries` (getOfShippedStep()).
 */
class StepSummaries
{
    public function __construct(
        protected StepClasses $stepClasses,
        protected SetupFeatures $features,
        protected SetupMemory $memory,
        protected CheckoutPayments $checkoutPayments,
        protected CommerceSettings $commerceSettings,
        protected Database $database,
        protected ChatAssistantSettings $chatAssistant,
        protected AiModelCatalogue $aiModels,
        protected OneStopShop $oneStopShop,
        protected SetupRoles $roles,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected StaffStep $staff
    ) {
    }

    /**
     * @return mixed A text; '' where there is nothing short to say
     */
    #[LegacyName('ConfigboxSetupAssistant::getStepSummary')]
    public function getOf(string $key): mixed
    {
        $stepObject = $this->stepClasses->get($key);

        if ($stepObject) {
            return \implode(' · ', (array) $stepObject->getSummary());
        }

        return $this->getOfShippedStep($key);
    }

    /**
     * @return mixed The line of a shipped step that is no class of its own
     */
    protected function getOfShippedStep(string $key): mixed
    {
        switch ($key) {
            case 'features':
                return $this->getOfFeatures();
            case 'shop':
                return $this->getOfShop();
            case 'menu':
                return KText::_('SETUP_SUMMARY_MENU', 'all pages are in the menu');
            case 'quotes':
                return $this->getOfQuotes();
            case 'partners':
                return $this->getOfPartners();
            case 'assistant':
                return $this->getOfAssistant();
            case 'jobs':
                return KText::_('SETUP_SUMMARY_JOBS', 'all running');
            case 'eutax':
                return $this->getOfEuTax();
            case 'staff':
                return $this->staff->getSummary();
            case 'roles':
                return $this->getOfRoles();
        }

        return '';
    }

    protected function getOfFeatures(): string
    {
        $features = $this->features->getAll();
        $titles = [];

        foreach ($this->memory->getChosenFeatures() as $feature) {
            if (isset($features[$feature])) {
                $titles[] = StepValues::text($features[$feature]['title']);
            }
        }

        return \implode(', ', $titles);
    }

    protected function getOfShop(): string
    {
        $payment = $this->checkoutPayments->count();
        $shipping = $this->checkoutPayments->countShippingMethods();

        return \sprintf(StepValues::text(($payment === 1) ? KText::_('SETUP_SUMMARY_PAYMENT_ONE', '1 payment method') : KText::_('SETUP_SUMMARY_PAYMENT', '%d payment methods')), $payment)
            . ', ' . \sprintf(StepValues::text(($shipping === 1) ? KText::_('SETUP_SUMMARY_SHIPPING_ONE', '1 shipping method') : KText::_('SETUP_SUMMARY_SHIPPING', '%d shipping methods')), $shipping);
    }

    /**
     * "automatic prices, valid 30 days"
     */
    protected function getOfQuotes(): string
    {
        $pricing = ($this->commerceSettings->get('quote_pricing_mode', 'auto') === 'on_request')
            ? KText::_('SETUP_SUMMARY_QUOTES_BY_HAND', 'priced by hand') : KText::_('SETUP_SUMMARY_QUOTES_AUTO', 'automatic prices');
        $days = $this->commerceSettings->has('quote_validity_days') ? (int) $this->commerceSettings->get('quote_validity_days') : 30;

        return StepValues::text($pricing) . ', ' . \sprintf(StepValues::text(($days === 1) ? KText::_('SETUP_SUMMARY_QUOTES_VALID_ONE', 'valid 1 day') : KText::_('SETUP_SUMMARY_QUOTES_VALID', 'valid %d days')), $days);
    }

    /**
     * "14 partners, 10 % commission"
     */
    protected function getOfPartners(): string
    {
        $partners = (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `status` = 'approved'");
        $commission = $this->commerceSettings->has('partner_commission_percent') ? (float) $this->commerceSettings->get('partner_commission_percent') : 0.0;

        $line = \sprintf(StepValues::text(($partners === 1) ? KText::_('SETUP_SUMMARY_PARTNERS_ONE', '1 partner') : KText::_('SETUP_SUMMARY_PARTNERS', '%d partners')), $partners);

        if ($commission > 0) {
            $line .= ', ' . \sprintf(StepValues::text(KText::_('SETUP_SUMMARY_PARTNERS_COMMISSION', '%s %% commission')), \rtrim(\rtrim(\number_format($commission, 2, '.', ''), '0'), '.'));
        }

        return $line;
    }

    /**
     * "on product pages and lists · Claude Opus 5" - where it shows and the model it runs on
     *
     * @return mixed A text
     */
    protected function getOfAssistant(): mixed
    {
        $advisor = $this->chatAssistant->get();

        if (!empty($advisor['enabled']) && !empty($advisor['catalogEnabled'])) {
            $where = KText::_('SETUP_SUMMARY_ASSISTANT_BOTH', 'in the configurator and on product lists');
        } elseif (!empty($advisor['enabled'])) {
            $where = KText::_('SETUP_SUMMARY_ASSISTANT_CONFIGURATOR', 'in the configurator');
        } elseif (!empty($advisor['catalogEnabled'])) {
            $where = KText::_('SETUP_SUMMARY_ASSISTANT_LISTS', 'on product lists');
        } else {
            return KText::_('SETUP_SUMMARY_ASSISTANT_OFF', 'switched off');
        }

        $label = $this->aiModels->getLabel(StepValues::text($advisor['model'] ?? ''));

        return StepValues::text($where) . (($label !== '') ? ' · ' . $label : '');
    }

    /**
     * @return mixed A text
     */
    protected function getOfEuTax(): mixed
    {
        $ossLines = [
            OneStopShop::MODE_REGISTERED => KText::_('SETUP_SUMMARY_EUTAX_REGISTERED', 'registered for the One-Stop Shop'),
            OneStopShop::MODE_THRESHOLD => KText::_('SETUP_SUMMARY_EUTAX_THRESHOLD', 'not registered for the One-Stop Shop, under the threshold'),
            OneStopShop::MODE_OFF => KText::_('SETUP_SUMMARY_EUTAX_OFF', 'One-Stop Shop not used'),
        ];

        return $ossLines[$this->oneStopShop->getMode()] ?? '';
    }

    /**
     * Who holds each main role, by name (two at most, then "+ n")
     */
    protected function getOfRoles(): string
    {
        $shortLabels = [
            SetupRoles::ROLE_APPROVALS => KText::_('SETUP_SUMMARY_ROLES_REQUESTS', 'requests'),
            SetupRoles::ROLE_PRICERS => KText::_('SETUP_SUMMARY_ROLES_PRICES', 'quote prices'),
            SetupRoles::ROLE_RECOMMENDATIONS => KText::_('SETUP_SUMMARY_ROLES_WISHES', 'visitor wishes'),
        ];

        $parts = [];

        foreach ($this->roles->getAll() as $roleKey => $role) {
            foreach ($role['rows'] as $rowKey => $row) {
                if (empty($row['main'])) {
                    continue;
                }

                $value = $this->roles->getRowValue($roleKey, (string) $rowKey);
                if (!$value['users']) {
                    continue;
                }

                $names = [];
                foreach ($value['users'] as $userId) {
                    $account = $this->backOfficeAccounts->getAccount($userId);
                    $names[] = $account ? StepValues::text($account->name ?? '') : '#' . $userId;
                }

                $shown = \implode(', ', \array_slice($names, 0, 2)) . ((\count($names) > 2) ? ' +' . (\count($names) - 2) : '');
                $parts[] = StepValues::text($shortLabels[$roleKey] ?? $role['rowTitle']) . ': ' . $shown;
            }
        }

        return \implode(' · ', $parts);
    }
}
