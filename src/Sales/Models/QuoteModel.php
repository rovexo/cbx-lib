<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use Commerce2DealService;
use Commerce2QuoteService;
use ConfigboxApiRepresentation;
use ConfigboxBuyerType;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxDocumentCurrency;
use ConfigboxLinePrices;
use ConfigboxQuotePricing;
use ConfigboxRecordQuote;
use ConfigboxTaxTreatment;
use ConfigboxVatIdValidation;
use ConfigboxWebhookEvents;
use ConfigboxWriteQuote;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Pricing\QuotePricing\QuoteFieldRules;
use Rovexo\CbxCore\Sales\Models\QuoteModel as ConfigboxModelQuote;
use stdClass;

use function array_map;
use function implode;
use function is_array;
use function is_object;
use function property_exists;
use function round;
use function sprintf;
use function str_replace;
use function trim;

/**
 * ConfigboxModelQuote — a quote document (cbx_quote).
 *
 * A quote is raised by an author party for a customer party (self-quote: author == customer; agent quote:
 * author != customer). It carries frozen totals + a frozen address snapshot and can be converted into an
 * order (see the convert service). Lines live in cbx_quote_line (ConfigboxModelQuoteLine).
 *
 * Kenedo-fit (spec §8):
 *   - author_party_id + customer_party_id both target cbx_party, and billing_address_id + shipping_address_id
 *     both target cbx_address -> DUPLICATE-TARGET FKs -> all four are pseudo-joins (a plain join would collide
 *     on the parent-model alias, join.php:230).
 *   - *_address_snapshot, tax_breakdown: engine-owned JSON (LONGTEXT), NO property.
 *   - status, source: VARCHAR enums via dropdown + ConfigboxCommerceEnums, coerced in prepareForStorage.
 *   - money columns: stringType 'price'.
  * @method ConfigboxRecordQuote|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordQuote[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteQuote getDataFromRequest()
 */
#[LegacyName('ConfigboxModelQuote')]
class QuoteModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'quote';

    /**
     * @return string
     */
    /**
     * Read-only as an entity: a Commerce document changes through its services - raised, priced,
     * accepted, converted, paid - never by writing its storage rows. The commerce resource
     * (/cbx-api/v1/commerce/quotes) offers the writes and actions that exist.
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
        return 'commerce/quotes';
    }

    public function getEntityName()
    {
        return 'quote';
    }

    public function getTableName()
    {
        return '#__cbx_quote';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * The filters of the back office's Quotes list beyond the listing's own (pricing, from, manager, released by ... -
     * ConfigboxQuotePricing::getFilterDefaults()). Set by the list view for its own reads only, so opening a quote is never
     * filtered away.
     *
     * @var array<string, mixed>|null
     */
    public static $listFilters = null;

    protected function getAccessWheres()
    {

        $wheres = parent::getAccessWheres();

        if (is_array(self::$listFilters)) {
            $condition = ConfigboxQuotePricing::getListCondition(self::$listFilters, '`'.$this->getModelName().'`.`id`');
            if ($condition !== '') {
                $wheres[] = $condition;
            }
        }

        return $wheres;
    }

    /**
     * The list's Prices cell of a quote priced by hand: "Requested <day>", then "Released <day> by
     * <name>" - empty for a quote that was calculated.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getPricesListValue($record)
    {

        $lines = [];
        // A day stays in one piece where the line has to wrap.
        $day = function ($time) {
            return '<span class="text-nowrap">'.hsc(KenedoTimeHelper::getFormatted($time, 'date')).'</span>';
        };

        if (!empty($record->requested_at)) {
            $lines[] = sprintf(hsc(KText::_('QUOTE_LIST_PRICES_REQUESTED', 'Requested %s')), $day($record->requested_at));
        }

        if (!empty($record->released_at)) {
            $name = ConfigboxQuotePricing::getReleaserName($record);
            $lines[] = ($name !== '')
                ? sprintf(hsc(KText::_('QUOTE_LIST_PRICES_RELEASED_BY', 'Released %s by %s')), $day($record->released_at), hsc($name))
                : sprintf(hsc(KText::_('QUOTE_LIST_PRICES_RELEASED', 'Released %s')), $day($record->released_at));
        }

        return implode('<br>', $lines);
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
        ];

        $propDefs['quote_number'] = [
            'name' => 'quote_number', 'copySuffix' => true, 'unique' => true, 'dataType' => 'varchar(40)',
            'label' => KText::_('COMMERCE2_QUOTE_LABEL_NUMBER'),
            'type' => 'string',
            'required' => 0,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'quotes',
            'positionList' => 20,
            'positionForm' => 20000,
            'apiTitle' => 'Quote number',
            'apiDescription' => 'Human-readable reference shown to the customer. Assigned on creation and unique per store.',
        ];

        $propDefs['author_party_id'] = ConfigboxCommerceHelper::partyJoin('author_party_id', 'COMMERCE2_DOC_LABEL_AUTHOR', 1, 30, 30000, 'Raised by', 'The party that authored the quote.');
        $propDefs['customer_party_id'] = ConfigboxCommerceHelper::partyJoin('customer_party_id', 'COMMERCE2_DOC_LABEL_CUSTOMER', 1, 40, 31000, 'Customer', 'The party this quote is for.');

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(16)',
            'label' => KText::_('Status'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::quoteStatus(),
            'badges' => ConfigboxCommerceEnums::quoteStatusBadges(),
            'default' => 'draft',
            'addDropdownFilter' => true,
            'canSortBy' => true,
            'positionList' => 50,
            'positionForm' => 40000,
            'apiTitle' => 'Status',
            'apiDescription' => 'Where the document stands in its lifecycle.',
        ];

        $propDefs['valid_until'] = [
            'name' => 'valid_until', 'dataType' => 'date', 'label' => KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL'),
            'type' => 'datetime', 'required' => 0, 'positionForm' => 41000,
            'apiTitle' => 'Valid until',
            'apiDescription' => 'The last day the quote can be accepted (through the end of that day in the store\'s time zone); after it the quote is expired and can only be copied. Empty means it does not expire.',
        ];

        $propDefs['pricing_mode'] = [
            'name' => 'pricing_mode', 'dataType' => 'varchar(16)',
            'label' => KText::_('COMMERCE2_QUOTE_LABEL_PRICING_MODE', 'Pricing'),
            'tooltip' => KText::_('COMMERCE2_QUOTE_TOOLTIP_PRICING_MODE', 'How this quote got its prices. Automatic pricing: calculated when it was raised, the customer sees them at once. Manual pricing: somebody at the store sets them - until then the customer sees no prices and the quote has the status Price requested.'),
            'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::quotePricingMode(), 'default' => 'auto',
            'addDropdownFilter' => true, 'positionList' => 55, 'listHideBelow' => 'md', 'positionForm' => 41100,
            'apiTitle' => 'Pricing mode',
            'apiDescription' => 'How the quote gets its prices. `auto` (automatic pricing): calculated when it was raised. `on_request` (manual pricing): the buyer sees no prices until the store sets and releases them, which moves `status` from `requested` (Price requested) to `sent` (Awaiting acceptance).',
        ];
        $propDefs['requested_at'] = [
            'name' => 'requested_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 41150,
            // The list's Prices column: when they were asked for and released, and by whom.
            'canSortBy' => true, 'positionList' => 56,
            'labelList' => KText::_('QUOTE_LIST_PRICES', 'Prices'),
            'listValue' => ['ConfigboxModelQuote', 'getPricesListValue'],
            'label' => KText::_('COMMERCE2_QUOTE_LABEL_REQUESTED_AT', 'Prices requested'),
            'tooltip' => KText::_('COMMERCE2_QUOTE_TOOLTIP_REQUESTED_AT', 'When the buyer asked for prices - the last time, after an amendment. Empty for a quote priced automatically.'),
            'apiTitle' => 'Prices requested at',
            'apiDescription' => 'When the buyer asked for prices of a quote priced by hand (the last time, after an amendment). Empty for a quote priced automatically.',
        ];
        $propDefs['released_at'] = [
            'name' => 'released_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 41200,
            'label' => KText::_('COMMERCE2_QUOTE_LABEL_RELEASED_AT', 'Prices released'),
            'tooltip' => KText::_('COMMERCE2_QUOTE_TOOLTIP_RELEASED_AT', 'When the store released the prices of a quote that was priced on request. Set by the release, never by hand.'),
            'apiTitle' => 'Prices released at',
            'apiDescription' => 'When the store released the prices of a quote priced on request. Empty for a quote that was calculated, and for one still waiting.',
        ];
        $propDefs['released_by_user_id'] = [
            'name' => 'released_by_user_id', 'dataType' => 'int unsigned', 'type' => 'backofficeuser', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 41300,
            'label' => KText::_('COMMERCE2_QUOTE_LABEL_RELEASED_BY', 'Prices released by'),
            'tooltip' => KText::_('COMMERCE2_QUOTE_TOOLTIP_RELEASED_BY', 'Who released the prices - in the back office, on the website\'s pricing page or the approvals page.'),
            'apiTitle' => 'Prices released by',
            'apiDescription' => 'Id of the person (the host system\'s user account) who released the prices - in the back office, on the website\'s pricing or approvals page. Empty when the prices were calculated, or released by an API token or the command line, which act for no person.',
        ];

        $propDefs['released_in_back_office'] = [
            'name' => 'released_in_back_office', 'dataType' => 'tinyint(1) unsigned', 'type' => 'boolean', 'default' => 0, 'required' => 0, 'invisible' => true, 'positionForm' => 41350,
            'label' => KText::_('COMMERCE2_QUOTE_LABEL_RELEASED_IN_BACK_OFFICE', 'Released in the back office'),
            'tooltip' => KText::_('COMMERCE2_QUOTE_TOOLTIP_RELEASED_IN_BACK_OFFICE', 'Whether "Prices released by" is a back-office user. Only where the back office has users of its own (Magento). Set by the release, never by hand.'),
            'apiTitle' => 'Released in the back office',
            'apiDescription' => 'True when the prices were released by a back-office user (Magento\'s admin user), whose id releasedById is then. Always false where back-office users and website accounts are one (Joomla, WordPress).',
        ];

        $propDefs['customer_reference'] = [
            'name' => 'customer_reference', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_CUSTOMER_REFERENCE', 'Customer reference'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CUSTOMER_REFERENCE', 'The buyer\'s own reference for this document, typically their purchase order number. Printed on the document.'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true, 'positionForm' => 41400,
            'apiTitle' => 'Customer reference',
            'apiDescription' => 'The buyer\'s own reference for the document - typically a purchase order number. Free text, printed on the document; the store does not interpret it.',
        ];
        $propDefs['cost_center'] = [
            'name' => 'cost_center', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_COST_CENTER', 'Cost centre'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_COST_CENTER', 'The cost centre the buyer books this purchase to. Printed on the document.'),
            'type' => 'string', 'required' => 0, 'addSearchBox' => true, 'positionForm' => 41450,
            'apiTitle' => 'Cost centre',
            'apiDescription' => 'The cost centre the buyer books the purchase to. Free text (64 characters), printed on the document; the store does not interpret it.',
        ];
        $propDefs['buyer_note'] = [
            'name' => 'buyer_note', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_BUYER_NOTE', 'Note from the buyer'),
            'type' => 'string', 'options' => 'USE_TEXTAREA', 'rows' => 3, 'required' => 0, 'positionForm' => 41500,
            'apiTitle' => 'Note from the buyer',
            'apiDescription' => 'What the buyer wrote when raising the document: a delivery wish, a question about the configuration, context for whoever prices a request.',
        ];

        $propDefs['customer_undisclosed'] = [
            'name' => 'customer_undisclosed', 'dataType' => 'tinyint(1)',
            'label' => KText::_('COMMERCE2_LABEL_CUSTOMER_UNDISCLOSED', 'Customer not disclosed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CUSTOMER_UNDISCLOSED', 'A sales partner raised this for a customer of its own without naming them. Set by the system when the document is raised.'),
            'type' => 'boolean', 'default' => 0, 'required' => 0, 'positionForm' => 41600,
            'apiTitle' => 'Customer not disclosed',
            'apiDescription' => 'True when a sales partner raised the document for a customer of its own without naming them. `customer_party_id` then names the partner\'s own person, not the end customer. Set when the document is raised.',
        ];

        $propDefs['billing_address_id'] = ConfigboxCommerceHelper::addressJoin('billing_address_id', 'COMMERCE2_DOC_LABEL_BILLING_ADDRESS', 50000, 'Billing address', 'Address used for invoicing. A frozen reference - editing the address record does not rewrite a document that already used it.');
        $propDefs['shipping_address_id'] = ConfigboxCommerceHelper::addressJoin('shipping_address_id', 'COMMERCE2_DOC_LABEL_SHIPPING_ADDRESS', 51000, 'Delivery address', 'Address used for delivery. A frozen reference.');

        // The currency by id (a choice of the enabled currencies), with the frozen ISO code and rate next to
        // it - ConfigboxDocumentCurrency. Changeable only while the quote is a draft.
        $propDefs['currency_id'] = [
            'name' => 'currency_id', 'label' => KText::_('Currency'),
            'tooltip' => KText::_('CURRENCY_QUOTE_TOOLTIP', 'The currency of every amount in this quote. It can be changed only while the quote is a draft - the prices are then recalculated in the new currency. Once the quote has been sent or requested, its currency is fixed.'),
            'type' => 'currencyselect', 'required' => 0, 'positionForm' => 60000,
            'lockedReason' => ['ConfigboxDocumentCurrency', 'getQuoteFrozenReason'],
            'apiTitle' => 'Currency',
            'apiDescription' => 'ID of the currency (see /currencies) every amount of the quote is in. Writable only while the quote is a draft (status draft, no approval pending); a quote that has been sent or requested keeps its currency - a change is refused with 422.',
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
            'apiDescription' => 'The currency\'s rate against the base currency when the quote was made (amount = base amount x rate). Empty for an old quote in another currency than the base one, whose rate was not recorded.',
        ];

        $propDefs['total_net'] = ConfigboxCommerceHelper::money('total_net', 'COMMERCE2_LABEL_TOTAL_NET', 60, 61000, 'Net total', 'Sum of the line totals before tax. Stored as a decimal, in the document\'s currency.');
        $propDefs['total_tax'] = ConfigboxCommerceHelper::money('total_tax', 'COMMERCE2_LABEL_TOTAL_TAX', 0, 61100, 'Tax total', 'Sum of the tax amounts across the lines. Stored as a decimal, in the document\'s currency.');
        $propDefs['total_gross'] = ConfigboxCommerceHelper::money('total_gross', 'COMMERCE2_LABEL_TOTAL_GROSS', 70, 61200, 'Gross total', 'Net total plus tax total. Stored as a decimal, in the document\'s currency.');
        $propDefs['total_discount'] = ConfigboxCommerceHelper::money('total_discount', 'COMMERCE2_LABEL_TOTAL_DISCOUNT', 0, 61300, 'Discount total', 'Total reduction applied across the quote. Stored as a decimal, in the document\'s currency.');

        // How the document is taxed - decided by ConfigboxTaxTreatment when it is frozen, never by the form.
        // Who bought: "I'm buying as" (ConfigboxBuyerType), frozen when the quote was made - never by the form.
        $propDefs['buyer_type'] = [
            'name' => 'buyer_type', 'nullable' => true, 'dataType' => 'varchar(16)',
            'label' => KText::_('BUYER_TYPE_ADMIN_BOUGHT_AS', 'Bought as'),
            'type' => 'dropdown', 'choices' => ConfigboxBuyerType::getLabels(),
            'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61345,
            'apiTitle' => 'Buyer type',
            'apiDescription' => 'Whether the buyer said they buy as a private person (`private`: a consumer - prices with VAT, the consumer texts and the right of withdrawal) or for a company (`company`), frozen when the quote was made; it never changes with the customer afterwards. Carried into the order when the quote is accepted - no switch at acceptance. Null for quotes made before this was recorded: then the old guess applies (a company name or VAT ID on the billing address, an intra-EU VAT-free delivery, PunchOut, a company account or sales partner make a business).',
        ];
        $propDefs['buyer_type_source'] = [
            'name' => 'buyer_type_source', 'nullable' => true, 'dataType' => 'varchar(24)',
            'label' => KText::_('BUYER_TYPE_ADMIN_SOURCE', 'Buyer type set by'),
            'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61346,
            'apiTitle' => 'Buyer type source',
            'apiDescription' => 'Where `buyerType` came from: `checkout`, `quote_request`, `quote` (taken from the accepted quote), `company_account`, `partner`, `punchout`, `store_fixed` (the store sells to one side only), `staff`, `store` (a store\'s own code).',
        ];

        $propDefs['tax_treatment'] = [
            'name' => 'tax_treatment', 'nullable' => true, 'dataType' => 'varchar(32)',
            'label' => KText::_('TAX_TREATMENT_LABEL', 'VAT'),
            'type' => 'dropdown', 'choices' => ConfigboxTaxTreatment::kindLabels(),
            'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61350,
            'apiTitle' => 'VAT treatment',
            'apiDescription' => 'How the quote is taxed, decided when it was made. `domestic`: delivered in the store\'s own country, VAT charged. `intra_eu_exempt`: delivered to another EU member state, to a buyer with a VAT ID of that state - VAT-free intra-Community supply. `export_exempt`: delivered outside the EU - VAT-free export. `standard`: VAT charged (a consumer in another member state, or a VAT ID that does not match the buyer\'s country). `exempt`: VAT-free by the country settings of a store outside the EU. `customer_exempt`: the customer holds a valid tax exemption certificate (no tax; the certificate is named in the document\'s `taxPlace`). Empty for documents made before the rules were recorded.',
        ];

        // The VIES check of the buyer's VAT ID the quote was taxed with (ConfigboxVatIdValidation) - never by the form
        $propDefs += ConfigboxVatIdValidation::getDocumentPropertyDefinitions('quote', 61360);

        // What the sales partner that raised the quote earns on it. Written by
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
            'apiDescription' => 'ID of the sales partner (the company) that raised the quote for a customer of its own. Empty when the buyer raised it for themselves.',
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
                'apiDescription' => sprintf($layerSpec[2], 'quote'),
            ];
        }

        // The sales partner's deal on the quote (Commerce2DealService, 3.8.250) - its sales tracking towards its
        // customer, apart from `status`. Written by the service (the partner area, the REST action `deal`, an
        // order being made), never on the form - hence invisible. CRM mapping: docs/technical/com_configbox_deal_pipeline.md.
        $propDefs['deal_stage_id'] = [
            'name' => 'deal_stage_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61800,
            'label' => KText::_('DEAL_LABEL_STAGE', 'Stage'),
            'apiTitle' => 'Deal stage',
            'apiDescription' => 'ID of the deal stage (entity deal-stage) the sales partner\'s deal is in. Empty for a quote no sales partner raised. Pipedrive stage_id; the stage\'s key maps to Salesforce StageName.',
        ];
        $propDefs['deal_status'] = [
            'name' => 'deal_status', 'nullable' => true, 'dataType' => 'varchar(16)',
            'type' => 'dropdown', 'choices' => Commerce2DealService::statusLabels(),
            'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61810,
            'label' => KText::_('DEAL_LABEL_STATUS', 'Deal'),
            'apiTitle' => 'Deal status',
            'apiDescription' => '`open`, `won` or `lost` - the sales partner\'s outcome with its customer, separate from `status` (the quote\'s own lifecycle). A quote that became an order is won. Empty for a quote no sales partner raised.',
        ];
        $propDefs['deal_probability'] = [
            'name' => 'deal_probability', 'nullable' => true, 'dataType' => 'tinyint unsigned', 'signed' => false, 'numberType' => 'integer',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61820,
            'label' => KText::_('DEAL_LABEL_PROBABILITY', 'Win probability'),
            'apiTitle' => 'Deal win probability',
            'apiDescription' => 'Win probability in percent: the stage\'s default when the deal moved there, 100 when won, 0 when lost.',
        ];
        $propDefs['deal_expected_close_date'] = [
            'name' => 'deal_expected_close_date', 'nullable' => true, 'dataType' => 'date',
            'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61830,
            'label' => KText::_('DEAL_LABEL_EXPECTED_CLOSE', 'Expected close'),
            'apiTitle' => 'Deal expected close date',
            'apiDescription' => 'When the sales partner expects to close the deal. Pipedrive expected_close_date, Salesforce CloseDate.',
        ];
        $propDefs['deal_lost_reason'] = [
            'name' => 'deal_lost_reason', 'nullable' => true, 'dataType' => 'varchar(255)',
            'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 61840,
            'label' => KText::_('DEAL_LABEL_LOST_REASON', 'Why it was lost'),
            'apiTitle' => 'Deal lost reason',
            'apiDescription' => 'Why the sales partner lost the deal, in its words. Empty unless the deal is lost.',
        ];
        foreach ([
            'deal_stage_changed_at' => [61850, 'Deal stage changed', 'When the deal last moved to another stage.'],
            'deal_won_at'           => [61860, 'Deal won', 'When the deal was won - marked won, or the quote became an order.'],
            'deal_lost_at'          => [61870, 'Deal lost', 'When the deal was lost.'],
            'deal_closed_at'        => [61880, 'Deal closed', 'When the deal was won or lost - empty while it is open.'],
        ] as $dealColumn => $dealSpec) {
            $propDefs[$dealColumn] = [
                'name' => $dealColumn, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $dealSpec[0],
                'label' => $dealSpec[1],
                'apiTitle' => $dealSpec[1],
                'apiDescription' => $dealSpec[2],
            ];
        }

        $propDefs['discount_pct'] = [
            'name' => 'discount_pct', 'nullable' => true, 'dataType' => 'decimal(5,2)', 'label' => KText::_('COMMERCE2_LABEL_DISCOUNT_PCT'),
            'tooltip' => KText::_('LINE_PRICES_DISCOUNT_TOOLTIP', 'A discount on the whole quote, in percent of the lines\' net after their prices - on top of any customer-group discount the quote got from the cart. Applied to the quote\'s totals and tax per rate, and carried onto the order. Only while the quote is open and the store lets staff set their own prices.'),
            'type' => 'number', 'required' => 0, 'positionForm' => 70000,
            // Shown, not edited here: it is set with the line prices above the form (one field, one save).
            'readOnly' => true,
            'apiTitle' => 'Discount',
            'apiDescription' => 'The quote\'s own discount in percent (0 to 100) of the lines\' net after their prices, on top of any customer-group discount from the cart (cart_discount); total_discount is the sum. Changeable while the quote is open and the store setting quote_own_line_prices is on; refused otherwise.',
        ];
        $propDefs['discount_reason'] = [
            'name' => 'discount_reason', 'nullable' => true, 'label' => KText::_('COMMERCE2_LABEL_DISCOUNT_REASON'),
            'type' => 'string', 'required' => 0, 'positionForm' => 70100,
            'apiTitle' => 'Discount reason',
            'apiDescription' => 'Why the discount was granted. Free text, for audit.',
        ];
        $propDefs['commission_pct'] = [
            'name' => 'commission_pct', 'nullable' => true, 'dataType' => 'decimal(5,2)', 'label' => KText::_('COMMERCE2_LABEL_COMMISSION_PCT'),
            'type' => 'number', 'required' => 0, 'invisible' => true, 'positionForm' => 70200,
            'apiTitle' => 'Commission',
            'apiDescription' => 'Agent commission on this quote, as a percentage of its value.',
        ];

        $propDefs['converted_order_id'] = [
            'name' => 'converted_order_id', 'nullable' => true, 'signed' => false, 'numberType' => 'integer', 'dataType' => 'int unsigned', 'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80000,
            'label' => KText::_('COMMERCE2_LABEL_CONVERTED_ORDER_ID', 'Converted to order'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CONVERTED_ORDER_ID', 'The sales order this quote became when it was accepted. Empty while the quote is still open.'),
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
            'apiDescription' => 'The party (a member of a buying company) whose quote this was before a company administrator took them out of the company account. The quote then went to that administrator (`authorPartyId`, and `customerPartyId` where it was the member); this keeps who made it. Null for a quote that was never handed over.',
        ];
        $propDefs['handed_over_at'] = [
            'name' => 'handed_over_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 80120,
            'label' => KText::_('COMMERCE2_LABEL_HANDED_OVER_AT', 'Handed over'),
            'apiTitle' => 'Handed over at',
            'apiDescription' => 'When the quote was handed over to a company administrator (see `handedOverFromPartyId`), UTC. Null when it never was.',
        ];
        $propDefs['source'] = [
            'name' => 'source', 'dataType' => 'varchar(16)', 'type' => 'dropdown', 'choices' => ConfigboxCommerceEnums::documentSource(),
            'default' => 'native', 'invisible' => true, 'positionForm' => 80200,
            'label' => KText::_('COMMERCE2_LABEL_SOURCE', 'Source'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_SOURCE', 'Where this record came from: the storefront, an import, or someone creating it by hand.'),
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
            'name' => 'document_start', 'type' => 'groupstart', 'title' => KText::_('COMMERCE2_DOC_GROUP_QUOTE', 'The quote'),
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

        ConfigboxCommerceHelper::stampTimestamps($data);

        return parent::prepareForStorage($data);
    }

    /** @var bool While the store itself stores the quote it made from a cart */
    protected $isMadeFromCart = false;

    /**
     * Stores the quote that Commerce2FreezeService made from a cart: its pricing mode and that it waits for prices are what
     * the store found, not what somebody sent.
     *
     * @param stdClass $data The complete record of a new quote
     * @return bool
     */
    public function storeMadeFromCart($data)
    {

        $this->isMadeFromCart = true;

        try {
            return $this->store($data);
        } finally {
            $this->isMadeFromCart = false;
        }
    }

    /**
     * What the quote costs, and that it waits for prices no longer, belongs to whoever prices it.
     *
     * @param int    $id   0 for a new quote
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     * @see QuoteFieldRules
     */
    protected function assertMayStoreFields($id, $data)
    {

        if (!$id && $this->isMadeFromCart) {
            return;
        }

        $stored = $id ? ConfigboxQuotePricing::getQuoteRow($id) : null;
        if (is_object($stored) == false) {
            // A new one: measured by a quote with nothing in it
            $stored = (object) array_map(static fn ($definition) => $definition['default'] ?? null, $this->getPropertyDefinitions());
        }

        $refused = Cbx::get(QuoteFieldRules::class)->getRefusedField($stored, $data);
        if ($refused !== '') {
            $label = $this->getPropertyDefinitions()[$refused]['label'] ?? null;
            $text = sprintf(KText::_('PERMISSION_REFUSED', 'This needs the permission %s. Ask an administrator of this site if you need it.'), KText::_('PERMISSION_QUOTES_PRICE', 'Price quotes'));
            throw new KenedoValidationException($text, [['field' => $refused, 'label' => is_string($label) ? $label : $refused, 'message' => $text]]);
        }
    }

    /**
     * Stores a change of the quote's own fields (quotes are raised, priced and accepted by
     * Commerce2QuoteService, never here) and fires quote.updated with what changed.
     *
     * @param stdClass $data
     * @return bool
     */
    public function store($data)
    {

        $id = !empty($data->id) ? (int) $data->id : 0;
        $before = $id ? ConfigboxApiRepresentation::get('quote', $id) : null;

        $this->assertMayStoreFields($id, $data);

        // The quote's own discount is a price: it changes only on an open quote, while staff may set prices
        // (ConfigboxLinePrices), and its amount follows from the lines (ConfigboxDocumentDiscount).
        $discountChanged = false;
        if ($id && property_exists($data, 'discount_pct')) {
            $row = ConfigboxQuotePricing::getQuoteRow($id);
            $old = ($row && $row->discount_pct !== null) ? round((float) $row->discount_pct, 2) : null;
            $new = ($data->discount_pct === null || trim((string) $data->discount_pct) === '') ? null : round((float) str_replace(',', '.', (string) $data->discount_pct), 2);
            if ($new === 0.0) {
                $new = null;
            }
            if ($row && $new !== $old) {
                $blocker = ConfigboxLinePrices::getStaffBlocker($row, true);
                if ($blocker !== '') {
                    throw new KenedoValidationException($blocker, [['field' => 'discount_pct', 'label' => KText::_('COMMERCE2_LABEL_DISCOUNT_PCT'), 'message' => $blocker]]);
                }
                if ($new !== null && ($new < 0 || $new > 100)) {
                    $text = KText::_('LINE_PRICES_DISCOUNT_INVALID', 'The discount is a percentage between 0 and 100.');
                    throw new KenedoValidationException($text, [['field' => 'discount_pct', 'label' => KText::_('COMMERCE2_LABEL_DISCOUNT_PCT'), 'message' => $text]]);
                }
                $discountChanged = true;
            }
            $data->discount_pct = $new;
        }

        // A new currency is no plain write: refused once the quote is requested, recalculated otherwise.
        $newCurrencyId = ConfigboxDocumentCurrency::guardStore('quote', $data);

        if (parent::store($data) == false) {
            return false;
        }

        if ($newCurrencyId) {
            ConfigboxDocumentCurrency::changeQuoteCurrency($id, $newCurrencyId);
        }

        if ($discountChanged) {
            // updateObject() skips NULLs: a discount taken off is written by hand.
            if ($data->discount_pct === null) {
                $db = KenedoPlatform::getDb();
                $db->setPreparedQuery('UPDATE `#__cbx_quote` SET `discount_pct` = NULL WHERE `id` = :id', ['id' => $id]);
                $db->query();
            }
            ConfigboxLinePrices::afterPricesChanged('quote', $id);
        }

        if ($before) {
            $changes = ConfigboxWebhookEvents::diff($before, ConfigboxApiRepresentation::get('quote', $id));
            if ($changes) {
                ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_UPDATED, $id, $changes);
            }
        }

        return true;
    }

    /**
     * The quotes visible to a storefront party — ones it raised (author) or ones raised for it (customer).
     * Newest first. Ownership-scoped: the storefront must not list quotes across parties.
     *
     * @param int $partyId
     * @return stdClass[]
     */
    public function getQuotesForParty($partyId)
    {

        $partyId = (int) $partyId;
        if ($partyId === 0) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_quote`
			WHERE '.Commerce2QuoteService::visibilityCondition($partyId, '', 'quote').'
			ORDER BY `created_at` DESC, `id` DESC');
        $rows = $db->loadObjectList();

        return $rows ? $rows : [];
    }

    /**
     * A single quote scoped to a party (the detail view + the accept guard). Returns null if the quote does
     * not exist OR the party is neither its author nor its customer — so it doubles as the authorization
     * check: never trust a quote id straight from the request.
     *
     * @param int $quoteId
     * @param int $partyId
     * @return stdClass|null
     */
    public function getQuoteForParty($quoteId, $partyId)
    {

        $quoteId = (int) $quoteId;
        $partyId = (int) $partyId;
        if ($quoteId === 0 || $partyId === 0) {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_quote`
			WHERE `id` = '.$quoteId.'
			AND '.Commerce2QuoteService::visibilityCondition($partyId, '', 'quote').'
			LIMIT 1');
        $row = $db->loadObject();

        return $row ? $row : null;
    }

    /**
     * The frozen line rows of a quote, in display order (read straight from the snapshot table).
     *
     * @param int $quoteId
     * @return stdClass[]
     */
    public function getQuoteLines($quoteId)
    {

        $quoteId = (int) $quoteId;
        if ($quoteId === 0) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = '.$quoteId.' ORDER BY `ordering`, `id`');
        $rows = $db->loadObjectList();

        return $rows ? $rows : [];
    }

    /**
     * The frozen per-question config rows for a set of quote line ids, keyed by line id.
     *
     * @param int[] $lineIds
     * @return array<int, stdClass[]>
     */
    public function getQuoteLineConfigs($lineIds)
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
        $db->setQuery('SELECT * FROM `#__cbx_quote_line_config`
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
