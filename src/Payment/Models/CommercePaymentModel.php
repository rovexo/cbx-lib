<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Models;

use Commerce2PaymentService;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxCommerceTouch;
use ConfigboxRecordPayment;
use ConfigboxWritePayment;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Models\CommercePaymentModel as ConfigboxModelCommercePayment;
use stdClass;

/**
 * ConfigboxModelCommercePayment — the Commerce 2 payment ledger (cbx_payment): one row per payment attempt
 * against a cbx_order, append-only and auditable.
 *
 * NOTE the class name: *CommercePayment*, NOT *Payment* — the legacy `ConfigboxModelPayment` (models/payment.php)
 * is the OLD PSP payment-method model; this is a distinct class/file so the two never collide.
 *
 * Writes go through Commerce2PaymentService (start + applyOutcome); this model exists for admin visibility
 * (the per-order payments panel) and read-back. `raw_response` freezes the provider payload for dispute
 * defence, mirroring the document snapshots.
 *
 * @see Commerce2PaymentService
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md §2
  * @method ConfigboxRecordPayment|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPayment[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePayment getDataFromRequest()
 */
#[LegacyName('ConfigboxModelCommercePayment')]
class CommercePaymentModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'commercepayment';

    /**
     * @return string
     */
    /**
     * Read-only as an entity: a Commerce document changes through its services - raised, priced,
     * accepted, converted, paid - never by writing its storage rows. The commerce resource
     * (/cbx-api/v1/commerce/payments) offers the writes and actions that exist.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read'];
    }

    /**
     * @return string Where the resource lives, for the refusal of a write
     */
    public function getApiResourcePath()
    {
        return 'commerce/payments';
    }

    public function getEntityName()
    {
        return 'payment';
    }

    public function getTableName()
    {
        return '#__cbx_payment';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        // The back office's list (Commerce, Payments: controller commercepayments) - date, order, provider, amount, status
        // and the provider's own id. No ID column: a payment has no page of its own, its order has.
        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'canSortBy' => true, 'positionForm' => 10000,
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'canSortBy' => true, 'positionList' => 10, 'positionForm' => 900000,
            'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
            'labelList' => KText::_('COMMERCE2_PAYMENTS_LIST_DATE', 'Date'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
        ];

        $propDefs['order_id'] = [
            'name' => 'order_id', 'dataType' => 'int unsigned', 'label' => KText::_('COMMERCE2_ORDER_LABEL_NUMBER'),
            'type' => 'number', 'numberType' => 'integer', 'required' => 1, 'canSortBy' => true,
            'positionList' => 20, 'positionForm' => 20000,
            // The order's number, linked to the order (named methods: property definitions are cached and exported)
            'listValue' => ['ConfigboxCommerceHelper', 'getPaymentOrderListValue'],
            'apiTitle' => 'Order',
            'apiDescription' => 'The order this payment settles.',
        ];

        $propDefs['provider_key'] = [
            'name' => 'provider_key', 'dataType' => 'varchar(64)', 'label' => KText::_('COMMERCE2_PAYMENT_LABEL_PROVIDER'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true, 'canSortBy' => true,
            'positionList' => 30, 'positionForm' => 30000,
            // The provider's name ("Nexi Checkout"), not its key
            'listValue' => ['ConfigboxCommerceHelper', 'getPaymentProviderListValue'],
            'apiTitle' => 'Provider key',
            'apiDescription' => 'Identifier of the payment connector that handled this payment, as registered in the store.',
        ];

        $propDefs['provider_id'] = [
            'name' => 'provider_id', 'nullable' => true, 'dataType' => 'int unsigned', 'type' => 'number', 'numberType' => 'integer', 'required' => 0,
            'invisible' => true, 'positionForm' => 31000,
            'label' => KText::_('COMMERCE2_LABEL_PROVIDER_ID', 'Payment provider'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_PROVIDER_ID', 'The provider this payment was taken through.'),
        ];

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(16)', 'label' => KText::_('Status'),
            'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::paymentStatus(), 'default' => 'initiated',
            'badges' => ConfigboxCommerceEnums::paymentStatusBadges(),
            'addDropdownFilter' => true, 'canSortBy' => true, 'positionList' => 50, 'positionForm' => 40000,
            'apiTitle' => 'Status',
            'apiDescription' => 'Where the payment stands - authorised, captured, refunded or failed.',
        ];

        $propDefs['amount'] = ConfigboxCommerceHelper::money('amount', 'COMMERCE2_PAYMENT_LABEL_AMOUNT', 40, 50000, 'Amount', 'The amount of this payment, as a decimal in `currency`.');

        $propDefs['currency'] = [
            'name' => 'currency', 'dataType' => 'char(3)', 'label' => KText::_('Currency'),
            'type' => 'string', 'default' => 'EUR', 'required' => 0, 'positionForm' => 51000,
            'apiTitle' => 'Currency',
            'apiDescription' => 'ISO 4217 code the amount is expressed in.',
        ];

        $propDefs['transaction_id'] = [
            'name' => 'transaction_id', 'nullable' => true, 'dataType' => 'varchar(191)', 'label' => KText::_('COMMERCE2_PAYMENT_LABEL_TXN'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true,
            'positionList' => 60, 'positionForm' => 60000,
            'labelList' => KText::_('COMMERCE2_PAYMENTS_LIST_PROVIDER_ID', 'Payment ID at the provider'),
            'listValue' => ['ConfigboxCommerceHelper', 'getPaymentReferenceListValue'],
            'apiTitle' => 'Provider transaction',
            'apiDescription' => 'The provider\'s own reference for this payment. What you quote when reconciling with them.',
        ];

        // raw_response: engine-owned JSON audit payload — deliberately NO property (read by hand when needed).

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900100,
            'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
        ];

        return $propDefs;
    }

    /**
     * The back office's list takes no Add, Remove or Copy: a payment exists because a customer paid (or tried to), and
     * changes through Commerce2PaymentService only.
     *
     * @return list<array<string, mixed>>
     */
    public function getListingTasks()
    {
        return [];
    }

    /** @return array{string, string}|null The newest payment first */
    public function getDefaultListSort()
    {
        return ['created_at', 'DESC'];
    }

    /**
     * The payment attempts recorded against an order, newest first (the per-order admin panel + read-back).
     *
     * @param int $orderId
     * @return stdClass[]
     */
    public function getPaymentsForOrder($orderId)
    {
        $orderId = (int) $orderId;
        if ($orderId === 0) {
            return [];
        }
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_payment` WHERE `order_id` = '.$orderId.' ORDER BY `id` DESC');
        $rows = $db->loadObjectList();
        return $rows ? $rows : [];
    }

    /**
     * What the record belongs to (its line, its quote or order) changed with it.
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {
        ConfigboxCommerceTouch::child('#__cbx_payment', $id);
        return true;
    }

    /**
     * Deleting it changes what it belonged to (its line, its quote or order).
     * @param int|int[] $ids
     * @return bool
     */
    public function delete($ids)
    {
        $touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_payment', $ids);
        $deleted = parent::delete($ids);
        if ($deleted) {
            $touch();
        }
        return $deleted;
    }

}
