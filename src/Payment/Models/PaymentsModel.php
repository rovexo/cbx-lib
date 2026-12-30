<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Models;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The payments ledger's model — the admin's answer to "what was paid?".
 *
 * A regular KenedoModel over #__cbx_classic_payments, so the framework renders the filterable list.
 * Writes to STATE do not go through model->store(): manual settlement runs through
 * ConfigboxPaymentService like every other channel, so it lands on the timeline, checks legality,
 * and fires the same order side-effects and tracking events. An admin edit is a settlement channel,
 * not a row edit.
 */
#[LegacyName('ConfigboxModelPayments')]
class PaymentsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'payments';

    public function getTableName()
    {
        return '#__cbx_classic_payments';
    }

    /**
     * The base class defaults this to an empty string, and the ledger never declared it - which is
     * why the id column's link to the detail page rendered as plain text: KenedoProperty::
     * wrapWithEditLink reads the row's primary key through it, got nothing, and dropped the link
     * rather than pointing at record 0.
     *
     * @return string
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id',
            'label' => KText::_('ID'), 'positionList' => 10, 'canSortBy' => true,
            'makeEditLink' => true, 'component' => 'com_configbox', 'controller' => 'adminpayments',
            'apiTitle' => 'ID',
            'apiDescription' => 'Primary key of the payment attempt.',
        ];

        $propDefs['order_id'] = [
            'name' => 'order_id', 'type' => 'number', 'numberType' => 'integer',
            'label' => KText::_('Order'), 'positionList' => 20, 'canSortBy' => true, 'addDropdownFilter' => true,
            'apiTitle' => 'Order ID',
            'apiDescription' => 'The classic order (#__cbx_classic_order_records) this payment attempt belongs to. Several attempts per order are normal — declined and abandoned ones stay visible in the ledger.',
        ];

        $propDefs['provider'] = [
            'name' => 'provider', 'type' => 'string',
            'label' => KText::_('Provider'), 'positionList' => 30, 'canSortBy' => true, 'addDropdownFilter' => true,
            'apiTitle' => 'Provider key',
            'apiDescription' => 'Registry key of the payment provider that handled this attempt, e.g. `stripe`, `demopay`, `swissqrbill`.',
        ];

        $propDefs['flow'] = [
            'name' => 'flow', 'type' => 'string',
            'label' => KText::_('Flow'), 'positionList' => 40, 'canSortBy' => true,
            'apiTitle' => 'Flow',
            'apiDescription' => 'How the customer paid: `redirect` (provider-hosted page), `onsite` (provider JS fields in the shop), or `instructions` (bank transfer details shown).',
        ];

        $propDefs['state'] = [
            'name' => 'state', 'type' => 'dropdown',
            // Not the literal 'State' key - de-DE translates that as the geographic state (Bundesland)
            'label' => KText::_('PAYMENTS_LEDGER_STATE'), 'positionList' => 50, 'canSortBy' => true, 'addDropdownFilter' => true,
            'choices' => [
                'created' => KText::_('Created'), 'pending' => KText::_('Pending'), 'settled' => KText::_('Settled'),
                'failed' => KText::_('Failed'), 'canceled' => KText::_('Canceled'), 'expired' => KText::_('Expired'),
                'refunded' => KText::_('Refunded'),
            ],
            'apiTitle' => 'State',
            'apiDescription' => 'The payment state machine position. Only `settled` means money arrived; the order flips to Paid exactly when a payment reaches it.',
        ];

        $propDefs['amount_minor'] = [
            'name' => 'amount_minor', 'type' => 'paymentamount',
            'label' => KText::_('Amount'), 'positionList' => 60, 'canSortBy' => true,
            'apiTitle' => 'Amount (minor units)',
            'apiDescription' => 'The amount in minor units (cents/rappen). Divide by 100 for display except in zero-decimal currencies (JPY et al.).',
        ];

        $propDefs['currency'] = [
            // No list column of its own - the Amount column already prints it.
            'name' => 'currency', 'type' => 'string',
            'label' => KText::_('Currency'),
            'apiTitle' => 'Currency', 'apiDescription' => 'ISO 4217 code the amount is denominated in.',
        ];

        $propDefs['test_mode'] = [
            'name' => 'test_mode', 'type' => 'boolean',
            'label' => KText::_('Test'), 'positionList' => 80, 'canSortBy' => true, 'addDropdownFilter' => true,
            'apiTitle' => 'Test mode',
            'apiDescription' => 'Whether the attempt ran against the provider\'s test environment. Test payments never moved real money.',
        ];

        $propDefs['provider_ref'] = [
            'name' => 'provider_ref', 'type' => 'string',
            'label' => KText::_('Provider reference'), 'labelList' => KText::_('Reference'), 'positionList' => 90, 'canSortBy' => true,
            'apiTitle' => 'Provider reference',
            'apiDescription' => 'The provider\'s own object id for this payment (e.g. a Stripe session or intent id) — what you paste into the provider dashboard to find it there.',
        ];

        $propDefs['transfer_reference'] = [
            // No list column - long, empty for every non-transfer payment, and the detail page shows it.
            'name' => 'transfer_reference', 'type' => 'string',
            'label' => KText::_('Transfer reference'),
            'apiTitle' => 'Transfer reference',
            'apiDescription' => 'For bank-transfer payments: the structured reference (ISO 11649 RF…) the customer was told to include, and the key for matching incoming credits.',
        ];

        $propDefs['created'] = [
            'name' => 'created', 'type' => 'datetime',
            'label' => KText::_('Created'), 'positionList' => 110, 'canSortBy' => true,
            'apiTitle' => 'Created', 'apiDescription' => 'When the attempt was created (server time).',
        ];

        $propDefs['settled_at'] = [
            'name' => 'settled_at', 'type' => 'datetime', 'nullable' => true,
            'label' => KText::_('Settled'), 'positionList' => 120, 'canSortBy' => true,
            'apiTitle' => 'Settled at', 'apiDescription' => 'When the money was confirmed, NULL while it was not.',
        ];

        return $propDefs;

    }

    /**
     * The ledger is append-by-system: no Add, no Remove, no Copy — a payment row exists because
     * money-adjacent facts happened, and the timeline is its audit trail. The one listing task is
     * the jump to the recent-events view (docs §8).
     */
    public function getListingTasks()
    {
        return [
            ['title' => KText::_('PAYMENTS_LEDGER_RECENT_EVENTS'), 'task' => 'eventlog'],
        ];
    }

}
