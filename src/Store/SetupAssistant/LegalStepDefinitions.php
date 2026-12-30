<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Pricing\Tax\DistanceSalesThreshold;
use Rovexo\CbxCore\Pricing\Tax\OneStopShop;
use Rovexo\CbxCore\Pricing\Tax\VatIdCheckPolicy;

/**
 * The steps of the phase "Legal and tax" as they ship: the country step for every store, then one step per group
 * of legal and tax features (`compliance`: shown while one of those features is on, StoreSteps).
 *
 * A store changes a step through onConfigboxGetSetupSteps, or replaces this class with
 * `CbxCustom\Store\SetupAssistant\LegalStepDefinitions`.
 */
class LegalStepDefinitions
{
    public function __construct(protected SetupCompliance $compliance, protected DistanceSalesThreshold $threshold)
    {
    }

    /**
     * @return array<string, array<string, mixed>> step key => definition (the keys are said at StepList::getAll())
     */
    public function get(): array
    {
        return [

            // Legal and tax (package S): the country step for every store, then one step per group of features that is
            // on (`compliance`: shown while one of those features is on, StoreSteps).
            'country' => [
                'type' => 'compliance',
                'phase' => 'legal', 'position' => 10,
                'since' => '3.8.460',
                'features' => [SetupFeatures::EVERY_STORE],
                'title' => KText::_('SETUP_ASSISTANT_STEP_COUNTRY', 'Your country and the law'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_COUNTRY_PURPOSE', 'Who buys from you and where you deliver decide which legal and tax features your store needs.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_COUNTRY_INTRO', 'Selling online has different rules in each country. Tell us where your business is and who buys from you – the assistant then shows which legal and tax features your store needs and which can stay off.'),
                'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
            ],

            'legal' => [
                'type' => 'fields',
                'phase' => 'legal', 'position' => 20,
                'since' => '3.8.460',
                'features' => [SetupFeatures::EVERY_STORE],
                'compliance' => ['legal_checkout', 'withdrawal'],
                'title' => KText::_('SETUP_ASSISTANT_STEP_LEGAL', 'Legal texts and withdrawal'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_LEGAL_INTRO', 'What consumers must read and accept before they order, and how they withdraw.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['made_to_spec_default', 'checkout_delivery_costs', 'withdrawal_period_days', 'withdrawal_period_start', 'withdrawal_delivery_days'],
                'columns' => 2,
                'fieldLabels' => [
                    'made_to_spec_default' => KText::_('SETUP_LEGAL_MADE_TO_SPEC', 'Are your products made to the customer’s specification?'),
                    'checkout_delivery_costs' => KText::_('SETUP_LEGAL_DELIVERY_COSTS', 'Delivery costs'),
                ],
                'fieldHelps' => [
                    // A new store starts with Yes (3.8.425): say what that does to the withdrawal button, and where a product says otherwise
                    'made_to_spec_default' => KText::_('SETUP_LEGAL_MADE_TO_SPEC_HELP_DEFAULT', 'A new store starts with Yes: every product counts as made to the customer’s specification, so consumers cannot withdraw from its orders and get no withdrawal button for them. If customers may send some products back, choose No – or open the product and set “Made to customer specification” to No there.'),
                    'checkout_delivery_costs' => '',
                    // The least period by the country rules of the store's country, '' where they have no figure
                    'withdrawal_period_days' => $this->compliance->getWithdrawalPeriodHelp(),
                    // When the law starts it for goods (country rules), and what CBX counts from
                    'withdrawal_period_start' => $this->compliance->getWithdrawalStartHelp(),
                    // The store's own estimate of the way to the customer - no law sets a number (shown for goods only, view's prepareLegalTexts())
                    'withdrawal_delivery_days' => $this->compliance->getWithdrawalDeliveryDaysHelp(),
                ],
                'fieldChoices' => [
                    'checkout_delivery_costs' => [
                        'included' => ['label' => KText::_('SETUP_LEGAL_COSTS_INCLUDED', 'Included in the prices'), 'hint' => ''],
                        'extra' => ['label' => KText::_('SETUP_LEGAL_COSTS_EXTRA', 'Come on top'), 'hint' => KText::_('SETUP_LEGAL_COSTS_EXTRA_HINT', 'explained in the delivery information')],
                    ],
                    'withdrawal_period_start' => [
                        'delivery' => ['label' => KText::_('WITHDRAWAL_PERIOD_START_RECEIPT', 'When the customer receives the goods'), 'hint' => KText::_('WITHDRAWAL_PERIOD_START_RECEIPT_HINT', 'for goods')],
                        'order' => ['label' => KText::_('WITHDRAWAL_PERIOD_START_PLACED', 'When the order is placed (services, digital content)'), 'hint' => ''],
                    ],
                ],
                'part' => 'legaltexts',
                'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
            ],

            'eutax' => [
                'type' => 'fields',
                'phase' => 'legal', 'position' => 30,
                'since' => '3.8.406',
                'features' => [SetupFeatures::EVERY_STORE],
                'compliance' => ['eu_b2b_exemption', 'oss'],
                'title' => KText::_('SETUP_ASSISTANT_STEP_EUTAX', 'Taxes in the EU'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_EUTAX_PURPOSE', 'Whose VAT applies to consumers in other EU countries, and when businesses buy without VAT.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_EUTAX_INTRO', 'For stores in the EU. Only the parts that are switched on are asked.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['oss_mode', 'oss_registered', 'oss_registered_since', 'oss_keep_gross', 'vat_id_unverified_policy'],
                'fieldLabels' => [
                    'oss_mode' => KText::_('SETUP_EUTAX_OSS_QUESTION', 'Are you registered for the One-Stop Shop (OSS)?'),
                    'oss_registered' => KText::_('SETUP_EUTAX_OSS_QUESTION', 'Are you registered for the One-Stop Shop (OSS)?'),
                ],
                'fieldHelps' => ['oss_mode' => '', 'oss_registered' => '', 'vat_id_unverified_policy' => ''],
                'fieldSwitches' => [
                    'oss_keep_gross' => ['hint' => KText::_('SETUP_EUTAX_KEEP_GROSS_HINT', 'A consumer in another EU country pays the same price with VAT as one in your country; you earn a little more or less.')],
                ],
                'fieldChoices' => [
                    'oss_mode' => [
                        OneStopShop::MODE_REGISTERED => ['label' => KText::_('SETUP_EUTAX_OSS_YES', 'Yes'), 'hint' => KText::_('SETUP_EUTAX_OSS_YES_HINT', 'the VAT of the customer’s country applies')],
                        OneStopShop::MODE_THRESHOLD => ['label' => KText::_('SETUP_EUTAX_OSS_NOT_YET', 'Not yet'), 'hint' => sprintf(KText::_('SETUP_EUTAX_OSS_NOT_YET_HINT', 'your own VAT until sales to consumers in other EU countries pass %s a year'), $this->threshold->getLabel())],
                        OneStopShop::MODE_OFF => ['label' => KText::_('SETUP_EUTAX_OSS_OFF', 'Not set up'), 'hint' => KText::_('SETUP_EUTAX_OSS_OFF_HINT', 'the rate entered for each delivery country applies')],
                    ],
                    'oss_registered' => [
                        '1' => ['label' => KText::_('SETUP_EUTAX_OSS_YES', 'Yes'), 'hint' => KText::_('SETUP_EUTAX_OSS_YES_HINT', 'the VAT of the customer’s country applies')],
                        '0' => ['label' => KText::_('SETUP_EUTAX_OSS_NOT_YET', 'Not yet'), 'hint' => sprintf(KText::_('SETUP_EUTAX_OSS_NOT_YET_HINT', 'your own VAT until sales to consumers in other EU countries pass %s a year'), $this->threshold->getLabel())],
                    ],
                    'vat_id_unverified_policy' => [
                        VatIdCheckPolicy::CHARGE => ['label' => KText::_('SETUP_EUTAX_VIES_CHARGE', 'Charge VAT and mark the order'), 'hint' => KText::_('SETUP_EUTAX_VIES_CHARGE_HINT', 'Recommended. Refund the VAT once the number is confirmed.')],
                        VatIdCheckPolicy::ACCEPT => ['label' => KText::_('SETUP_EUTAX_VIES_ACCEPT', 'Leave VAT out and mark the order'), 'hint' => KText::_('SETUP_EUTAX_VIES_ACCEPT_HINT', 'You carry the risk if the number turns out invalid.')],
                    ],
                ],
                // Parts drawn next to a field, only where that field is shown: the threshold under the OSS question,
                // the store's own VAT ID above what happens when VIES cannot be reached
                'partsAfter' => ['oss_registered' => 'eutax_threshold', 'oss_mode' => 'eutax_threshold'],
                'partsBefore' => ['vat_id_unverified_policy' => 'eutax_vatid'],
                'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
            ],

            'invoices' => [
                'type' => 'fields',
                'phase' => 'legal', 'position' => 40,
                'since' => '3.8.410',
                'features' => [SetupFeatures::EVERY_STORE],
                'compliance' => ['invoices', 'einvoices'],
                'title' => KText::_('SETUP_ASSISTANT_STEP_INVOICES', 'Invoices and e-invoices'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_INVOICES_INTRO', 'When an order gets its invoice, and in which electronic format.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['commerce_invoice_mode', 'einvoice_format', 'peppol_participant_id', 'einvoice_customer_download'],
                'fieldLabels' => [
                    'commerce_invoice_mode' => KText::_('SETUP_INVOICES_WHEN', 'When does an order get its invoice?'),
                    'einvoice_format' => KText::_('SETUP_INVOICES_EINVOICE', 'E-invoice'),
                    'einvoice_customer_download' => KText::_('SETUP_INVOICES_DOWNLOAD', 'Customers can download the e-invoice'),
                ],
                'fieldHelps' => ['commerce_invoice_mode' => ''],
                'fieldSwitches' => [
                    'einvoice_customer_download' => ['hint' => KText::_('SETUP_INVOICES_DOWNLOAD_HINT', 'Next to the invoice PDF on their order page.')],
                ],
                'fieldChoices' => [
                    'commerce_invoice_mode' => [
                        'paid' => ['label' => KText::_('SETUP_INVOICES_WHEN_PAID', 'When it is paid'), 'hint' => ''],
                        'manual' => ['label' => KText::_('SETUP_INVOICES_WHEN_MANUAL', 'When I make it on the order'), 'hint' => ''],
                        'off' => ['label' => KText::_('SETUP_INVOICES_WHEN_NEVER', 'Never – my accounting software makes the invoices'), 'hint' => ''],
                    ],
                ],
                // What the chosen e-invoice format needs: the Leitweg-ID note, and what is missing in Store information
                'partsAfter' => ['einvoice_format' => 'invoices_notes'],
                'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
            ],

            'privacy' => [
                'type' => 'fields',
                'phase' => 'legal', 'position' => 50,
                'since' => '3.8.460',
                'features' => [SetupFeatures::EVERY_STORE],
                'compliance' => ['privacy_tools'],
                'title' => KText::_('SETUP_ASSISTANT_STEP_PRIVACY', 'Data protection'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_PRIVACY_PURPOSE', 'Your privacy policy, and what your store records about customers.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_PRIVACY_INTRO', 'Your privacy policy, and how long the record of who opened customer data is kept.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['privacy_policy_source', 'privacy_policy_url', 'consent_required', 'staff_audit_enabled', 'staff_audit_retention_days', 'ai_ask_consent', 'order_retention_years'],
                'fieldLabels' => [
                    'privacy_policy_source' => KText::_('SETUP_PRIVACY_POLICY', 'Your privacy policy'),
                    'ai_ask_consent' => KText::_('SETUP_PRIVACY_AI_CONSENT', 'Ask before the AI chat'),
                ],
                'fieldHelps' => [
                    'privacy_policy_source' => '',
                    'staff_audit_retention_days' => KText::_('SETUP_PRIVACY_AUDIT_DAYS_HELP', '0 keeps it for good.'),
                ],
                'fieldChoices' => [
                    'privacy_policy_source' => [
                        'site' => ['label' => KText::_('PRIVACY_POLICY_SOURCE_SITE', 'The site’s own privacy page'), 'hint' => ''],
                        'store' => ['label' => KText::_('PRIVACY_POLICY_SOURCE_STORE_WRITTEN', 'The privacy text you write in CBX'), 'hint' => KText::_('SETUP_PRIVACY_SOURCE_STORE_HINT', 'written under Legal texts and withdrawal')],
                        'url' => ['label' => KText::_('PRIVACY_POLICY_SOURCE_URL', 'An address of my own'), 'hint' => ''],
                    ],
                ],
                // Yes/No settings as switches, each with its line under it
                'fieldSwitches' => [
                    'consent_required' => ['hint' => KText::_('SETUP_PRIVACY_CONSENT_HINT', 'Your cookie banner tells CBX when the visitor agreed.')],
                    'staff_audit_enabled' => ['hint' => KText::_('SETUP_PRIVACY_AUDIT_HINT', 'Shows who in your team looked at a customer’s data.')],
                    'ai_ask_consent' => ['hint' => KText::_('SETUP_PRIVACY_AI_CONSENT_HINT', 'An extra “I agree” click before the first message. Visitors always see it is an AI.')],
                ],
                // Whether the private folders can be opened from the web, under the fields
                'partsAfter' => ['order_retention_years' => 'privacy_folders'],
                'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
            ],

        ];
    }
}
