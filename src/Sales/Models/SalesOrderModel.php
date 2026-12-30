<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use Commerce2PaymentService;
use Commerce2QuoteService;
use ConfigboxApiRepresentation;
use ConfigboxBuyerType;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxDocumentCurrency;
use ConfigboxPunchoutDocuments;
use ConfigboxRecordSalesOrder;
use ConfigboxTaxReport;
use ConfigboxTaxTreatment;
use ConfigboxVatIdValidation;
use ConfigboxWebhookEvents;
use ConfigboxWriteSalesOrder;
use KenedoPlatform;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Delivery\DeliverySettings;
use Rovexo\CbxCore\Sales\Delivery\OrderDeliveryList;
use Rovexo\CbxCore\Sales\Models\SalesOrderModel as ConfigboxModelSalesOrder;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchFeatures;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\OrderShippingList;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments;
use stdClass;

use function array_merge;
use function implode;
use function sprintf;
use function time;

/**
 * ConfigboxModelSalesOrder — an order document (cbx_order).
 *
 * NOTE the class name: it is *SalesOrder*, NOT *Order* — `ConfigboxModelOrder` is a hijacked legacy
 * getModel() alias (KenedoModel.php:139) that redirects to ConfigboxModelCartposition.
 *
 * Mirrors ConfigboxModelQuote (same author/customer + billing/shipping pseudo-joins, same money + JSON
 * conventions) but with a payment lifecycle (paid/paid_on), an order status, and an origin_quote_id link
 * back to the quote it was converted from. Lines live in cbx_order_line (ConfigboxModelOrderLine).
  * @method ConfigboxRecordSalesOrder|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordSalesOrder[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteSalesOrder getDataFromRequest()
 */
#[LegacyName('ConfigboxModelSalesOrder')]
class SalesOrderModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'salesorder';

    /**
     * @return string
     */
    /**
     * Read-only as an entity: a Commerce document changes through its services - raised, priced,
     * accepted, converted, paid - never by writing its storage rows. The commerce resource
     * (/cbx-api/v1/commerce/orders) offers the writes and actions that exist.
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
        return 'commerce/orders';
    }

    public function getEntityName()
    {
        return 'sales-order';
    }

    public function getTableName()
    {
        return '#__cbx_order';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
        ];

        $propDefs['order_number'] = [
            'name' => 'order_number', 'copySuffix' => true, 'unique' => true, 'dataType' => 'varchar(40)',
            'label' => KText::_('COMMERCE2_ORDER_LABEL_NUMBER'),
            'type' => 'string', 'required' => 0, 'canSortBy' => true, 'addSearchBox' => true,
            'makeEditLink' => true, 'component' => 'com_configbox', 'controller' => 'salesorders',
            'positionList' => 20, 'positionForm' => 20000,
            'apiTitle' => 'Order number',
            'apiDescription' => 'Human-readable reference shown to the customer. Assigned on creation and unique per store.',
        ];

        $propDefs['author_party_id'] = ConfigboxCommerceHelper::partyJoin('author_party_id', 'COMMERCE2_DOC_LABEL_AUTHOR', 1, 30, 30000, 'Raised by', 'The party that authored the order.');
        $propDefs['customer_party_id'] = ConfigboxCommerceHelper::partyJoin('customer_party_id', 'COMMERCE2_DOC_LABEL_CUSTOMER', 1, 40, 31000, 'Customer', 'The party this order is for.');

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(16)', 'label' => KText::_('Status'),
            'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::orderStatus(), 'default' => 'pending',
            'badges' => ConfigboxCommerceEnums::orderStatusBadges(),
            'addDropdownFilter' => true, 'canSortBy' => true, 'positionList' => 50, 'positionForm' => 40000,
            'apiTitle' => 'Status',
            'apiDescription' => 'Where the document stands in its lifecycle.',
        ];

        $propDefs['customer_reference'] = [
            'name' => 'customer_reference', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_CUSTOMER_REFERENCE', 'Customer reference'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CUSTOMER_REFERENCE', 'The buyer\'s own reference for this document, typically their purchase order number. Printed on the document.'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true, 'positionForm' => 40100,
            'apiTitle' => 'Customer reference',
            'apiDescription' => 'The buyer\'s own reference for the document - typically a purchase order number. Free text, printed on the document; the store does not interpret it.',
        ];
        $propDefs['cost_center'] = [
            'name' => 'cost_center', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_COST_CENTER', 'Cost centre'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_COST_CENTER', 'The cost centre the buyer books this purchase to. Printed on the document.'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true, 'positionForm' => 40150,
            'apiTitle' => 'Cost centre',
            'apiDescription' => 'The cost centre the buyer books the purchase to. Free text (64 characters), printed on the document; the store does not interpret it.',
        ];
        $propDefs['buyer_reference'] = [
            'name' => 'buyer_reference', 'nullable' => true, 'dataType' => 'varchar(255)',
            'label' => KText::_('BUYER_REFERENCE_LABEL', 'Buyer reference (Leitweg-ID)'),
            'tooltip' => KText::_('BUYER_REFERENCE_ORDER_TOOLTIP', 'The reference the buyer wants on its e-invoice - for German public authorities the Leitweg-ID. Leave it empty to use the one of the customer\'s company.'),
            'type' => 'string', 'required' => 0, 'default' => null, 'positionForm' => 40160,
            'apiTitle' => 'Buyer reference',
            'apiDescription' => 'EN 16931 BT-10: the reference the buyer wants on its e-invoice; for German public-sector buyers the Leitweg-ID that XRechnung requires. Empty: the customer\'s company\'s buyer reference is used.',
        ];
        $propDefs['buyer_note'] = [
            'name' => 'buyer_note', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_BUYER_NOTE', 'Note from the buyer'),
            'type' => 'string', 'options' => 'USE_TEXTAREA', 'rows' => 3, 'required' => 0, 'positionForm' => 40200,
            'apiTitle' => 'Note from the buyer',
            'apiDescription' => 'What the buyer wrote when raising the document: a delivery wish, a question about the configuration, context for whoever prices a request.',
        ];

        $propDefs['customer_undisclosed'] = [
            'name' => 'customer_undisclosed', 'dataType' => 'tinyint(1)',
            'label' => KText::_('COMMERCE2_LABEL_CUSTOMER_UNDISCLOSED', 'Customer not disclosed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CUSTOMER_UNDISCLOSED', 'A sales partner raised this for a customer of its own without naming them. Set by the system when the document is raised.'),
            'type' => 'boolean', 'default' => 0, 'required' => 0, 'positionForm' => 40300,
            'apiTitle' => 'Customer not disclosed',
            'apiDescription' => 'True when a sales partner raised the document for a customer of its own without naming them. `customer_party_id` then names the partner\'s own person, not the end customer. Set when the document is raised.',
        ];

        $propDefs['paid'] = [
            'name' => 'paid', 'label' => KText::_('COMMERCE2_ORDER_LABEL_PAID'),
            'type' => 'boolean', 'default' => 0, 'addDropdownFilter' => true, 'positionList' => 60, 'positionForm' => 41000,
            'apiTitle' => 'Paid',
            'apiDescription' => 'Whether payment has been settled in full. Setting it to true marks the order paid by hand exactly as the order screen\'s "Mark paid" does: a settled payment record, a pending order moved on to confirmed, order.paid sent.',
        ];
        $propDefs['paid_on'] = [
            'name' => 'paid_on', 'label' => KText::_('COMMERCE2_ORDER_LABEL_PAID_ON'),
            'type' => 'datetime', 'required' => 0, 'invisible' => true, 'positionForm' => 41100,
            'apiTitle' => 'Paid on',
            'apiDescription' => 'When the order was settled.',
        ];

        $propDefs['carrier'] = [
            'name' => 'carrier', 'nullable' => true, 'dataType' => 'varchar(64)',
            'label' => KText::_('COMMERCE2_ORDER_LABEL_CARRIER', 'Carrier'),
            'tooltip' => KText::_('COMMERCE2_ORDER_TOOLTIP_CARRIER', 'Who delivers the order, for example DHL or UPS. Sent with the ship notice to the buyer\'s purchasing system, when the order came from one.'),
            'type' => 'string', 'required' => 0, 'positionForm' => 41200,
            'apiTitle' => 'Carrier',
            'apiDescription' => 'Who delivers the order (free text, 64 characters). Goes into the cXML ShipNoticeRequest for an order that came from a purchasing system.',
        ];
        $propDefs['tracking_number'] = [
            'name' => 'tracking_number', 'nullable' => true, 'dataType' => 'varchar(128)',
            'label' => KText::_('COMMERCE2_ORDER_LABEL_TRACKING', 'Tracking number'),
            'tooltip' => KText::_('COMMERCE2_ORDER_TOOLTIP_TRACKING', 'The carrier\'s tracking number. Sent with the ship notice.'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true, 'positionForm' => 41300,
            'apiTitle' => 'Tracking number',
            'apiDescription' => 'The carrier\'s tracking number (128 characters). Goes into the ship notice as ShipmentIdentifier.',
        ];
        $propDefs['shipped_at'] = [
            'name' => 'shipped_at', 'nullable' => true,
            'label' => KText::_('COMMERCE2_ORDER_LABEL_SHIPPED_AT', 'Shipped on'),
            'type' => 'datetime', 'required' => 0, 'positionForm' => 41400,
            'apiTitle' => 'Shipped on',
            'apiDescription' => 'When the order left the store (UTC). The ship notice\'s shipment date; empty means "when the status became shipped".',
        ];

        // How the order goes to its customer - written with the order's delivery line (Rovexo\CbxCore\Sales\Delivery\
        // DeliveryLines), never by the form. Always a field of a list row, so that what the API's list gives (and the
        // generated schema of it) does not depend on a setting. The back office shows the column and its filter only
        // while the store offers delivery methods in the checkout (Settings, Shipping): the filter here, the column
        // in the list's view (SalesOrdersView::withoutColumnsOfSwitchedOffFeatures()).
        $deliveryList = Cbx::get(OrderDeliveryList::class);
        $deliveryOn = Cbx::get(DeliverySettings::class)->isEnabled();
        $propDefs['delivery_key'] = [
            'name' => 'delivery_key', 'nullable' => true, 'dataType' => 'varchar(64)',
            'label' => KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'),
            'type' => 'dropdown', 'choices' => $deliveryList->getChoices(), 'choicesAreSiteData' => true,
            'listValue' => function ($record) use ($deliveryList) {
                return hsc($deliveryList->getCellText($record));
            },
            'default' => null, 'required' => 0, 'invisible' => true,
            'addDropdownFilter' => $deliveryOn, 'positionList' => 65, 'positionForm' => 41500,
            'apiTitle' => 'Delivery method key',
            'apiDescription' => 'How the order goes to its customer, as the checkout decided it: `method-<id>` for one of the store\'s shipping methods, the key of an option from a store\'s own source, `custom` for a delivery staff wrote in their own words on the quote, or `later` for an order taken without a method, whose delivery cost the store tells the buyer before it ships (setting `checkout_delivery_none`). Null for an order without a delivery. Written with the order\'s delivery line (`lineKind` `delivery`), which holds the amounts; read-only in practice.',
        ];
        // Where the order's parcels stand, with the filter, while the store ships with CBX. Without delivery methods in the
        // checkout it is the only column about the delivery and has its name
        $shippingList = Cbx::get(OrderShippingList::class);
        $propDefs['shipping_state'] = [
            'name' => 'shipping_state', 'type' => 'liststate',
            'label' => $deliveryOn ? KText::_('CBX_SHIPMENTS', 'Shipments') : KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'),
            'state' => function ($record) use ($shippingList) {
                return $shippingList->getState($record);
            },
            'addDropdownFilter' => Cbx::get(DispatchFeatures::class)->isForCurrentUser(),
            'filterLabel' => KText::_('CBX_SHIPMENTS', 'Shipments'),
            'filterChoices' => function () use ($shippingList) {
                return $shippingList->getChoices();
            },
            'filterWhere' => function ($value, $table) use ($shippingList) {
                return $shippingList->getWhere((string) $value, (string) $table);
            },
            'positionList' => 66, 'positionForm' => 41505,
        ];
        $propDefs['delivery_title'] = [
            'name' => 'delivery_title', 'nullable' => true, 'dataType' => 'varchar(255)',
            'label' => KText::_('CBX_DELIVERY_FACT_METHOD', 'Method'),
            'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 41510,
            'apiTitle' => 'Delivery method title',
            'apiDescription' => 'The title of the delivery method as the buyer saw it when the order was placed, in the order\'s language. It stays when the method is renamed or deleted later. Null for an order without a delivery line.',
        ];

        $propDefs['billing_address_id'] = ConfigboxCommerceHelper::addressJoin('billing_address_id', 'COMMERCE2_DOC_LABEL_BILLING_ADDRESS', 50000, 'Billing address', 'Address used for invoicing. A frozen reference - editing the address record does not rewrite an order that already used it.');
        $propDefs['shipping_address_id'] = ConfigboxCommerceHelper::addressJoin('shipping_address_id', 'COMMERCE2_DOC_LABEL_SHIPPING_ADDRESS', 51000, 'Delivery address', 'Address used for delivery. A frozen reference.');

        // The currency by id, with the frozen ISO code and rate - fixed when the order is placed.
        $propDefs['currency_id'] = [
            'name' => 'currency_id', 'label' => KText::_('Currency'),
            'type' => 'currencyselect', 'required' => 0, 'positionForm' => 60000,
            'lockedReason' => ['ConfigboxDocumentCurrency', 'getOrderFrozenReason'],
            'apiTitle' => 'Currency',
            'apiDescription' => 'ID of the currency (see /currencies) every amount of the order is in. Fixed when the order is placed.',
        ];
        $propDefs['currency'] = [
            'name' => 'currency', 'dataType' => 'char(3)', 'label' => KText::_('CURRENCY_ISO_CODE', 'Currency code'),
            'type' => 'string', 'default' => 'EUR', 'required' => 0, 'invisible' => true, 'positionForm' => 60010,
            'apiTitle' => 'Currency code',
            'apiDescription' => 'ISO 4217 code the document\'s amounts are expressed in, frozen with the document - never relabelled when the store\'s currency is edited later.',
        ];
        $propDefs['currency_rate'] = [
            'name' => 'currency_rate', 'nullable' => true, 'dataType' => 'decimal(10,5)', 'label' => KText::_('CURRENCY_RATE', 'Exchange rate'),
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 60020,
            'apiTitle' => 'Exchange rate',
            'apiDescription' => 'The currency\'s rate against the base currency when the order was made (amount = base amount x rate). Empty for an old order in another currency than the base one, whose rate was not recorded.',
        ];

        $propDefs['total_net'] = ConfigboxCommerceHelper::money('total_net', 'COMMERCE2_LABEL_TOTAL_NET', 70, 61000, 'Net total', 'Sum of the line totals before tax. Stored as a decimal, in the document\'s currency.');
        $propDefs['total_tax'] = ConfigboxCommerceHelper::money('total_tax', 'COMMERCE2_LABEL_TOTAL_TAX', 0, 61100, 'Tax total', 'Sum of the tax amounts across the lines. Stored as a decimal, in the document\'s currency.');
        $propDefs['total_gross'] = ConfigboxCommerceHelper::money('total_gross', 'COMMERCE2_LABEL_TOTAL_GROSS', 80, 61200, 'Gross total', 'Net total plus tax total - what the customer pays. Stored as a decimal, in the document\'s currency.');
        $propDefs['total_discount'] = ConfigboxCommerceHelper::money('total_discount', 'COMMERCE2_LABEL_TOTAL_DISCOUNT', 0, 61300, 'Discount total', 'Total reduction applied across the order. Stored as a decimal, in the document\'s currency.');

        // How the document is taxed - decided by ConfigboxTaxTreatment when it is frozen, never by the form.
        // Who bought: "I'm buying as" (ConfigboxBuyerType), frozen when the order was made - never by the form. Staff can correct an order's value with a reason (ConfigboxBuyerType::correctOrder()).
        $propDefs['buyer_type'] = [
            'name' => 'buyer_type', 'nullable' => true, 'dataType' => 'varchar(16)',
            'label' => KText::_('BUYER_TYPE_ADMIN_BOUGHT_AS', 'Bought as'),
            'type' => 'dropdown', 'choices' => ConfigboxBuyerType::getLabels(),
            'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61345,
            'apiTitle' => 'Buyer type',
            'apiDescription' => 'Whether the buyer said they buy as a private person (`private`: a consumer - prices with VAT, the consumer texts and the right of withdrawal) or for a company (`company`), frozen when the order was made; it never changes with the customer afterwards. Staff can correct it with a required reason; the prices stay. Null for orders made before this was recorded: then the old guess applies (a company name or VAT ID on the billing address, an intra-EU VAT-free delivery, PunchOut, a company account or sales partner make a business).',
        ];
        $propDefs['buyer_type_source'] = [
            'name' => 'buyer_type_source', 'nullable' => true, 'dataType' => 'varchar(24)',
            'label' => KText::_('BUYER_TYPE_ADMIN_SOURCE', 'Buyer type set by'),
            'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61346,
            'apiTitle' => 'Buyer type source',
            'apiDescription' => 'Where `buyerType` came from: `checkout`, `quote_request`, `quote` (taken from the accepted quote), `company_account`, `partner`, `punchout`, `store_fixed` (the store sells to one side only), `staff`, `store` (a store\'s own code), `correction` (staff corrected it, see `buyerTypeNote`).',
        ];

        $propDefs['buyer_type_note'] = [
            'name' => 'buyer_type_note', 'nullable' => true, 'dataType' => 'varchar(500)',
            'label' => KText::_('BUYER_TYPE_ADMIN_NOTE', 'Reason for the correction'),
            'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61347,
            'apiTitle' => 'Buyer type correction reason',
            'apiDescription' => 'Why staff corrected `buyerType` (required with a correction, also in the staff activity). Null when it was never corrected.',
        ];

        $propDefs['tax_treatment'] = [
            'name' => 'tax_treatment', 'nullable' => true, 'dataType' => 'varchar(32)',
            'label' => KText::_('TAX_TREATMENT_LABEL', 'VAT'),
            'type' => 'dropdown', 'choices' => ConfigboxTaxTreatment::kindLabels(),
            'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61350,
            'apiTitle' => 'VAT treatment',
            'apiDescription' => 'How the order is taxed, decided when it was made. `domestic`: delivered in the store\'s own country, VAT charged. `intra_eu_exempt`: delivered to another EU member state, to a buyer with a VAT ID of that state - VAT-free intra-Community supply. `export_exempt`: delivered outside the EU - VAT-free export. `standard`: VAT charged (a consumer in another member state, or a VAT ID that does not match the buyer\'s country). `exempt`: VAT-free by the country settings of a store outside the EU. `customer_exempt`: the customer holds a valid tax exemption certificate (no tax; the certificate is named in the document\'s `taxPlace`). Empty for documents made before the rules were recorded.',
        ];

        // The VIES check of the buyer's VAT ID the order was taxed with (ConfigboxVatIdValidation) - never by the form
        $propDefs += ConfigboxVatIdValidation::getDocumentPropertyDefinitions('order', 61360);

        // What the sales partner that raised the order earns on it. Written by
        // Commerce2CommissionService, never by the form - hence invisible.
        $propDefs['sales_partner_id'] = [
            'name' => 'sales_partner_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61400,
            'label' => KText::_('COMMERCE2_LABEL_SALES_PARTNER', 'Sales partner'),
            // The list can be narrowed to one sales partner's documents - a company's record links
            // here with this filter set (ConfigboxModelCompany::getFilteredListLink()).
            'type' => 'join', 'isPseudoJoin' => true,
            'propNameKey' => 'id', 'propNameDisplay' => 'company_name',
            'modelClass' => 'ConfigboxModelCompany', 'modelMethod' => 'getRecords',
            'addDropdownFilter' => true,
            'filterChoices' => ['ConfigboxModelCompany', 'getSalesPartnerFilterChoices'],
            'apiTitle' => 'Sales partner',
            'apiDescription' => 'ID of the sales partner (the company) that raised the order for a customer of its own. Empty when the buyer raised it for themselves.',
        ];
        $propDefs['commission_total'] = [
            'name' => 'commission_total', 'nullable' => true, 'dataType' => 'decimal(20,4)', 'numberType' => 'money',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61500,
            'label' => KText::_('COMMERCE2_LABEL_COMMISSION_TOTAL', 'Commission'),
            'apiTitle' => 'Commission',
            'apiDescription' => 'What the sales partner earns as commission: each line\'s net value at the store\'s price times the percentage frozen onto the line. Empty without a sales partner.',
        ];
        $propDefs['overage_total'] = [
            'name' => 'overage_total', 'nullable' => true, 'dataType' => 'decimal(20,4)', 'numberType' => 'money',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61600,
            'label' => KText::_('COMMERCE2_LABEL_OVERAGE_TOTAL', 'Partner\'s share of the overage'),
            'apiTitle' => 'Overage share',
            'apiDescription' => 'The sales partner\'s share of what it charges its customer above the store\'s price. Zero while the partner has entered no customer prices.',
        ];
        $propDefs['partner_total_net'] = [
            'name' => 'partner_total_net', 'nullable' => true, 'dataType' => 'decimal(20,4)', 'numberType' => 'money',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61700,
            'label' => KText::_('COMMERCE2_LABEL_PARTNER_TOTAL_NET', 'Partner\'s price to its customer, net'),
            'apiTitle' => 'Partner\'s net total to its customer',
            'apiDescription' => 'Net total at the prices the sales partner charges its own customer. Empty while the partner has entered none; the store\'s totals are never changed by it.',
        ];

        // The prices in layers (ConfigboxLinePrices, 3.8.205) and the cart's part of the discount - written by
        // the services, never on the form.
        foreach ([
            'list_total_net'      => [61710, 'List total, net', 'The lines at their list prices - what the products calculated - before any discount. The %s\'s totals are at the store\'s prices, which are the approver prices where one was set.'],
            'list_total_tax'      => [61720, 'List total, tax', 'The tax on the list total, at the lines\' rates.'],
            'list_total_gross'    => [61730, 'List total, gross', 'The list total with tax.'],
            'partner_total_tax'   => [61740, 'Partner\'s total to its customer, tax', 'The tax on what the sales partner charges its customer, at the lines\' rates. Empty while the partner has entered no prices.'],
            'partner_total_gross' => [61750, 'Partner\'s total to its customer, gross', 'What the sales partner charges its customer, with tax. Empty while the partner has entered no prices.'],
            'cart_discount'       => [61760, 'Discount from the cart', 'The customer-group discount the cart carried, a fixed amount. The %s\'s discount is this plus discount_pct of the lines\' net.'],
        ] as $layerColumn => $layerSpec) {
            $propDefs[$layerColumn] = [
                'name' => $layerColumn, 'nullable' => true, 'dataType' => 'decimal(20,4)', 'numberType' => 'money',
                'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $layerSpec[0],
                'label' => $layerSpec[1],
                'apiTitle' => $layerSpec[1],
                'apiDescription' => sprintf($layerSpec[2], 'order'),
            ];
        }

        $propDefs['discount_pct'] = [
            'name' => 'discount_pct', 'nullable' => true, 'dataType' => 'decimal(5,2)', 'type' => 'number', 'required' => 0, 'invisible' => true, 'positionForm' => 61770,
            'label' => KText::_('COMMERCE2_LABEL_DISCOUNT_PCT'),
            'apiTitle' => 'Discount',
            'apiDescription' => 'The quote\'s own discount in percent, copied from the quote the order was made from; total_discount already includes it.',
        ];

        $propDefs['commission_pct'] = [
            'name' => 'commission_pct', 'nullable' => true, 'dataType' => 'decimal(5,2)', 'type' => 'number', 'required' => 0, 'invisible' => true, 'positionForm' => 70000,
            'label' => KText::_('COMMERCE2_LABEL_COMMISSION_PCT', 'Commission %'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_COMMISSION_PCT', 'Agent commission on this order, as a percentage of its value.'),
        ];
        $propDefs['origin_quote_id'] = [
            'name' => 'origin_quote_id', 'nullable' => true, 'signed' => false, 'numberType' => 'integer', 'dataType' => 'int unsigned', 'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80000,
            'label' => KText::_('COMMERCE2_LABEL_ORIGIN_QUOTE_ID', 'Originating quote'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_ORIGIN_QUOTE_ID', 'The quote this order was created from, when it came from one.'),
        ];
        $propDefs['created_by_party_id'] = [
            'name' => 'created_by_party_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer', 'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80100,
            'label' => KText::_('COMMERCE2_LABEL_CREATED_BY_PARTY_ID', 'Created by'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_BY_PARTY_ID', 'The party that raised this record - an agent, or the customer themselves.'),
        ];
        $propDefs['handed_over_from_party_id'] = [
            'name' => 'handed_over_from_party_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer', 'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80110,
            'label' => KText::_('COMMERCE2_LABEL_HANDED_OVER_FROM', 'Handed over from'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_HANDED_OVER_FROM', 'The colleague who made this document. An administrator of the buying company took them out of the company account, and their quotes and orders went to that administrator.'),
            'apiTitle' => 'Handed over from',
            'apiDescription' => 'The party (a member of a buying company) whose order this was before a company administrator took them out of the company account. The order then went to that administrator (`authorPartyId`, and `customerPartyId` where it was the member); this keeps who made it. Null for a order that was never handed over.',
        ];
        $propDefs['handed_over_at'] = [
            'name' => 'handed_over_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80120,
            'label' => KText::_('COMMERCE2_LABEL_HANDED_OVER_AT', 'Handed over'),
            'apiTitle' => 'Handed over at',
            'apiDescription' => 'When the order was handed over to a company administrator (see `handedOverFromPartyId`), UTC. Null when it never was.',
        ];
        $propDefs['source'] = [
            'name' => 'source', 'dataType' => 'varchar(16)', 'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::documentSource(),
            'default' => 'native', 'invisible' => true, 'positionForm' => 80200,
            'label' => KText::_('COMMERCE2_LABEL_SOURCE', 'Source'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_SOURCE', 'Where this record came from: the storefront, an import, or someone creating it by hand.'),
        ];
        $propDefs['import_batch_id'] = [
            'name' => 'import_batch_id', 'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80300,
            'label' => KText::_('COMMERCE2_LABEL_IMPORT_BATCH_ID', 'Import batch'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_IMPORT_BATCH_ID', 'Groups records that arrived in the same import run, so one run can be traced or reversed.'),
        ];

        // Engine-owned JSON (no property): billing_address_snapshot, shipping_address_snapshot, tax_breakdown.

        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'canSortBy' => true, 'positionList' => 90, 'listHideBelow' => 'md', 'positionForm' => 900000,
            'listValue' => ['ConfigboxCommerceHelper', 'getCreatedListValue'],
            'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
        ];
        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900100,
            'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
        ];

        // Every field sits in a group (the back office's form rule): headings, labels and controls
        // then share one left edge, and a look that boxes its fields has a heading to hang them on.
        $propDefs['document_start'] = [
            'name' => 'document_start', 'type' => 'groupstart', 'title' => KText::_('COMMERCE2_DOC_GROUP_ORDER', 'The order'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 9000,
        ];
        $propDefs['document_end'] = ['name' => 'document_end', 'type' => 'groupend', 'positionForm' => 49000];

        $propDefs['addresses_start'] = [
            'name' => 'addresses_start', 'type' => 'groupstart', 'title' => KText::_('COMMERCE2_DOC_GROUP_ADDRESSES', 'Addresses'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 49500,
        ];
        $propDefs['addresses_end'] = ['name' => 'addresses_end', 'type' => 'groupend', 'positionForm' => 59000];

        $propDefs['amounts_start'] = [
            'name' => 'amounts_start', 'type' => 'groupstart', 'title' => KText::_('COMMERCE2_DOC_GROUP_AMOUNTS', 'Amounts'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 59500,
        ];
        $propDefs['amounts_end'] = ['name' => 'amounts_end', 'type' => 'groupend', 'positionForm' => 899000];

        return $propDefs;
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {
        // Enum membership is validated by the `enum` property type's check(); we only stamp timestamps here.
        ConfigboxCommerceHelper::stampTimestamps($data);
        return parent::prepareForStorage($data);
    }

    /**
     * Stores a change the back office or the API makes (orders are made by
     * Commerce2ConvertService, never here), and tells the webhooks what changed: order.status_changed
     * for a new status.
     *
     * Marking an order paid is not a column write: an unpaid order sent with `paid` set is stored
     * without it and then marked paid through Commerce2PaymentService::markPaidByHand(), the same
     * door as the screen's "Mark paid" and every provider - ledger row, pending to confirmed,
     * order.paid. That way the form, the API and the assistants cannot drift from the screen.
     *
     * @param stdClass $data
     * @return bool
     */
    public function store($data)
    {

        $id = !empty($data->id) ? (int) $data->id : 0;
        $before = $id ? ConfigboxApiRepresentation::get('order', $id) : null;

        // An order's currency is fixed: a change is refused, the stored one kept.
        ConfigboxDocumentCurrency::guardStore('order', $data);

        // Whether an order is paid belongs to Payments, whichever way the change comes in
        if ($before && isset($data->paid) && !empty($data->paid) !== !empty($before['paid']) && !Cbx::get(AccessCheck::class)->may('payments:manage')) {
            throw new KenedoValidationException(KText::_('COMMERCE2_ORDER_PAID_NEEDS_PAYMENTS', 'Marking an order as paid needs the permission Payments: Manage.'));
        }

        $markPaid = false;
        if ($before && !$before['paid'] && !empty($data->paid)) {
            $markPaid = true;
            $data->paid = 0;
            $data->paid_on = null;
        }

        if (parent::store($data) == false) {
            return false;
        }

        if ($id) {
            // The parcel under the order's own tracking number is one of its shipments
            Cbx::get(Shipments::class)->followOrder($id);
        }

        if ($before) {
            $after = ConfigboxApiRepresentation::get('order', $id);
            if ($after['status'] !== $before['status']) {
                ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ORDER_STATUS_CHANGED, $id, ['status' => [$before['status'], $after['status']]], [], $after['status'].':'.time());
                // Shipped and cancelled tell the customer (ConfigboxCommerce2OrderMail)
                ConfigboxCommerce2OrderMail::statusChanged($id, (string) $before['status'], (string) $after['status']);
                // Cancelled: the tax returns correct it from now on (ConfigboxTaxReport)
                if ((string) $after['status'] === 'cancelled') {
                    ConfigboxTaxReport::markReversed('order', (int) $id);
                }
            }
            // An order from a purchasing system: confirmation, ship notice and invoice go back to it.
            ConfigboxPunchoutDocuments::onOrderChanged($id, (string) $before['status'], (string) $after['status'], !empty($before['paid']), !empty($after['paid']));
        }

        if ($markPaid && !Commerce2PaymentService::markPaidByHand($id)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PAYMENT_MARK_PAID_FAILED', 'The order could not be marked paid. The payment log says why.'));
        }

        return true;
    }

    /**
     * The orders visible to a storefront party — ones it raised (author) or ones raised for it (customer).
     * Newest first. Ownership-scoped (mirrors ConfigboxModelQuote::getQuotesForParty).
     *
     * @param int $partyId
     * @return stdClass[]
     */
    public function getOrdersForParty($partyId)
    {

        $partyId = (int) $partyId;
        if ($partyId === 0) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_order`
			WHERE '.Commerce2QuoteService::visibilityCondition($partyId, '', 'order').'
			ORDER BY `created_at` DESC, `id` DESC');
        $rows = $db->loadObjectList();

        return $rows ? $rows : [];
    }

    /**
     * Every read of the model (back office list, form, exports, the entity API) leaves out the orders that wait for
     * their online payment: they are nobody's order yet (ConfigboxCommerce2Provisional).
     *
     * @return string[]
     */
    protected function getAccessWheres()
    {
        $wheres = parent::getAccessWheres();
        if ($this->includeProvisional == false) {
            $wheres[] = ConfigboxCommerce2Provisional::sqlVisible('`'.$this->getModelName().'`.');
        }
        return $wheres;
    }

    /**
     * @var bool Whether reads include the orders that wait for their online payment. Only the back office's order page
     *           turns it on, to show such an order read-only (ConfigboxViewSalesOrder) - never the list, exports or API.
     */
    public $includeProvisional = false;

    /**
     * The orders that wait for their online payment (ConfigboxCommerce2Provisional) the current user may see, newest
     * first, with their latest payment attempt: what the back office's list shows apart from the orders.
     *
     * @param int $limit
     * @return stdClass[] cbx_order rows with payment_status and payment_at (null without an attempt)
     */
    public function getProvisionalOrders($limit = 200)
    {

        $wheres = ['o.`awaiting_payment` = 1'];
        $wheres = array_merge($wheres, ConfigboxCommerce2ManagerScope::getWheresForTable($this->getTableName(), 'o'));

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT o.*,
				(SELECT p.`status` FROM `#__cbx_payment` AS p WHERE p.`order_id` = o.`id` ORDER BY p.`id` DESC LIMIT 1) AS `payment_status`,
				(SELECT p.`updated_at` FROM `#__cbx_payment` AS p WHERE p.`order_id` = o.`id` ORDER BY p.`id` DESC LIMIT 1) AS `payment_at`
			FROM `#__cbx_order` AS o
			WHERE '.implode(' AND ', $wheres).'
			ORDER BY o.`created_at` DESC, o.`id` DESC
			LIMIT '.(int) $limit);
        $rows = $db->loadObjectList();

        return $rows ? $rows : [];
    }

    /**
     * The order a person pays for: as getOrderForParty(), and their own order that waits for its online payment too
     * (ConfigboxCommerce2Provisional) - for the payment page, its return, confirm, status and cancel, nothing else.
     *
     * @param int $orderId
     * @param int $partyId
     * @return stdClass|null
     */
    public function getPayableOrderForParty($orderId, $partyId)
    {

        $orderId = (int) $orderId;
        $partyId = (int) $partyId;
        if ($orderId === 0 || $partyId === 0) {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_order`
			WHERE `id` = '.$orderId.'
			AND '.Commerce2QuoteService::partyVisibilityCondition($partyId, '', 'order').'
			LIMIT 1');
        $row = $db->loadObject();

        return $row ? $row : null;
    }

    /**
     * A single order scoped to a party (the confirmation / detail view). Returns null if the order does not
     * exist OR the party is neither its author nor its customer — so it doubles as the authorization check;
     * never trust an order id straight from the request. (Mirrors ConfigboxModelQuote::getQuoteForParty.)
     *
     * @param int $orderId
     * @param int $partyId
     * @return stdClass|null
     */
    public function getOrderForParty($orderId, $partyId)
    {

        $orderId = (int) $orderId;
        $partyId = (int) $partyId;
        if ($orderId === 0 || $partyId === 0) {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_order`
			WHERE `id` = '.$orderId.'
			AND '.Commerce2QuoteService::visibilityCondition($partyId, '', 'order').'
			LIMIT 1');
        $row = $db->loadObject();

        return $row ? $row : null;
    }

    /**
     * The frozen line rows of an order, in display order (read straight from the snapshot table).
     *
     * @param int $orderId
     * @return stdClass[]
     */
    public function getOrderLines($orderId)
    {

        $orderId = (int) $orderId;
        if ($orderId === 0) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_order_line` WHERE `order_id` = '.$orderId.' ORDER BY `ordering`, `id`');
        $rows = $db->loadObjectList();

        return $rows ? $rows : [];
    }

    /**
     * The frozen per-question config rows for a set of order line ids, keyed by line id.
     *
     * @param int[] $lineIds
     * @return array<int, stdClass[]>
     */
    public function getOrderLineConfigs($lineIds)
    {

        $ids = [];
        foreach ((array) $lineIds as $id) {
            $id = (int) $id;
            if ($id !== 0) {
                $ids[] = $id;
            }
        }
        if (!$ids) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_order_line_config`
			WHERE `line_id` IN ('.implode(',', $ids).')
			ORDER BY `line_id`, `ordering`, `id`');
        $rows = $db->loadObjectList();

        $byLine = [];
        if ($rows) {
            foreach ($rows as $row) {
                $byLine[(int) $row->line_id][] = $row;
            }
        }

        return $byLine;
    }

}
