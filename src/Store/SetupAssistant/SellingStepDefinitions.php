<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KLink;
use KText;

/**
 * The steps of the phase "Selling" as they ship: quotes, the bill of materials, payment and shipping, purchasing
 * systems.
 *
 * A store changes a step through onConfigboxGetSetupSteps, or replaces this class with
 * `CbxCustom\Store\SetupAssistant\SellingStepDefinitions`.
 */
class SellingStepDefinitions
{
    public function __construct(protected CheckoutPayments $checkoutPayments)
    {
    }

    /**
     * @return array<string, array<string, mixed>> step key => definition (the keys are said at StepList::getAll())
     */
    public function get(): array
    {
        return [

            'quotes' => [
                'type' => 'fields',
                'phase' => 'selling', 'position' => 20,
                'features' => [SetupFeatures::QUOTES, SetupFeatures::PARTNERS],
                'title' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_TITLE', 'Quotes'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_PURPOSE', 'How requested quotes get their prices, and how long a quote holds.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_INTRO', 'Decide whether quotes show their prices at once or wait for you to price them, how long a quote is valid, and who prices the quotes that wait.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['quote_pricing_mode', 'quote_validity_days'],
                'fieldLabels' => [
                    'quote_pricing_mode' => KText::_('SETUP_QUOTES_PRICES', 'Prices of new quotes'),
                    'quote_validity_days' => KText::_('SETUP_QUOTES_VALID', 'A quote is valid for'),
                ],
                'fieldHelps' => ['quote_pricing_mode' => '', 'quote_validity_days' => ''],
                'fieldChoices' => [
                    'quote_pricing_mode' => [
                        'auto' => ['label' => KText::_('SETUP_QUOTES_AUTO', 'Automatic'), 'hint' => KText::_('SETUP_QUOTES_AUTO_HINT', 'the configurator’s price, ready to send')],
                        'on_request' => ['label' => KText::_('SETUP_QUOTES_BY_HAND', 'By hand'), 'hint' => KText::_('SETUP_QUOTES_BY_HAND_HINT', 'somebody at your store prices each quote first')],
                    ],
                ],
                // Who prices them is asked on "Who handles what" (roles); a line here says who it is.
                'part' => 'quotes_pricers',
            ],

            // Bill of materials (the bom add-on): when the materials list goes to the shop manager and the ERP.
            'bom' => [
                'type' => 'fields',
                'phase' => 'selling', 'position' => 40,
                'since' => '3.8.520',
                'features' => [SetupFeatures::BOM],
                'title' => KText::_('SETUP_STEP_BOM', 'Bill of materials'),
                'intro' => KText::_('SETUP_STEP_BOM_PURPOSE', 'A parts list per order, for your production.'),
                'introMore' => KText::_('SETUP_STEP_BOM_INTRO', 'When each order’s materials list goes to you and to your ERP.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['bom_email_status', 'bom_push_status'],
            ],

            'shop' => [
                'type' => 'links',
                'phase' => 'selling', 'position' => 10, 'required' => SetupFeatures::SHOP,
                'features' => [SetupFeatures::SHOP],
                'title' => KText::_('SETUP_ASSISTANT_STEP_SHOP', 'Payment and shipping'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_SHOP_PURPOSE', 'How customers pay at checkout, and what delivery costs.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_SHOP_INTRO', 'At checkout customers choose how to pay and how the order reaches them. Set up at least one payment method; shipping methods are needed when you send goods.'),
                'links' => [
                    KText::_('SETUP_ASSISTANT_LINK_PAYMENT_METHODS', 'Payment methods') => $this->getRoute('index.php?option=com_configbox&controller=' . $this->checkoutPayments->getController()),
                    KText::_('SETUP_ASSISTANT_LINK_SHIPPING_METHODS', 'Shipping methods') => $this->getRoute('index.php?option=com_configbox&controller=adminshippingmethods'),
                ],
            ],

            'procurement' => [
                'type' => 'links',
                'phase' => 'selling', 'position' => 30,
                'features' => [SetupFeatures::PROCUREMENT],
                'title' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT', 'Purchasing systems'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT_PURPOSE', 'Let business buyers order from their own purchasing system (PunchOut).'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT_INTRO', 'Each buying organisation gets a PunchOut account of its own, bound to its customer account – make one when a customer asks for it. Their purchase orders and the documents you send back are listed on the same screen.'),
                'links' => [
                    KText::_('SETUP_ASSISTANT_LINK_PUNCHOUT', 'PunchOut and purchase orders') => $this->getRoute('index.php?option=com_configbox&controller=punchoutadmin'),
                ],
            ],

        ];
    }

    /**
     * @return mixed The back-office address of a screen
     */
    protected function getRoute(string $url): mixed
    {
        return KLink::getRoute($url, false);
    }
}
