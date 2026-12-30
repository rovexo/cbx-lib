<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxBuyerType;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxDocumentCurrency;
use ConfigboxGroupAssignment;
use ConfigboxPhoneHelper;
use ConfigboxRecordParty;
use ConfigboxWriteParty;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Models\PartyModel as ConfigboxModelParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_merge;
use function gmdate;
use function preg_replace;
use function property_exists;
use function sprintf;
use function trim;

/**
 * ConfigboxModelParty — a person OR an organization in the Commerce 2 subsystem.
 *
 * A party is the universal identity: a customer, an agent, or a contact person. It may or may not have a
 * host-CMS login (`platform_user_id`, nullable — a quote recipient can be a bare name). Addresses hang off
 * the party (see ConfigboxModelAddress); billing/shipping are chosen per document by role.
 *
 * Kenedo-fit notes (see docs/cb4-specs/com_configbox_commerce2_spec.md §0):
 *   - `kind` is a plain VARCHAR enum surfaced as a `dropdown` (choices from ConfigboxCommerceEnums);
 *     validated in prepareForStorage() because KenedoProperty::check() does not validate membership.
 *   - `custom_fields` is an engine-owned LONGTEXT JSON column with NO property definition (Kenedo has no
 *     json property type; a raw string property would mangle it). Read/write it with hand SQL + json.
 *   - `owner_agent_party_id` and `default_{billing,shipping}_address_id` are self / cross-referential FKs;
 *     the stock `join` property aliases by the parent MODEL name, so two joins to the same parent collide.
 *     They are declared `isPseudoJoin => true` (display-only join, no automatic SQL join) to avoid that.
 *   - `platform_user_id` targets a per-platform CMS user table (not FK-able portably); existence is checked
 *     against KenedoPlatform in prepareForStorage().
  * @method ConfigboxRecordParty|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordParty[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteParty getDataFromRequest()
 */
#[LegacyName('ConfigboxModelParty')]
class PartyModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'party';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'party';
    }

    public function getTableName()
    {
        return '#__cbx_party';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 10000,
        ];

        $propDefs['kind'] = [
            'name' => 'kind', 'dataType' => 'varchar(16)',
            'label' => KText::_('COMMERCE2_PARTY_LABEL_KIND'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::partyKind(),
            'default' => 'person',
            'addDropdownFilter' => true,
            'canSortBy' => true,
            'positionList' => 30,
            'positionForm' => 20000,
            'apiTitle' => 'Party type',
            'apiDescription' => 'Whether this party is a person or an organization. Decides which name fields carry meaning: a person uses `first_name`/`last_name`, an organization uses `display_name`.',
        ];

        $propDefs['display_name'] = [
            'name' => 'display_name',
            'label' => KText::_('COMMERCE2_PARTY_LABEL_DISPLAY_NAME'),
            'type' => 'string',
            'required' => 1,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'parties',
            'positionList' => 20,
            'positionForm' => 30000,
            'apiTitle' => 'Display name',
            'apiDescription' => 'The name used wherever the party is shown as one string. For an organization this is the company name; for a person it is normally derived from the first and last name.',
        ];

        $propDefs['first_name'] = [
            'name' => 'first_name', 'nullable' => true,
            'label' => KText::_('First Name'),
            'type' => 'string',
            'required' => 0,
            'appliesWhen' => ['kind' => 'person'],
            'positionForm' => 30100,
            'apiTitle' => 'First name',
            'apiDescription' => 'Given name. Meaningful when `kind` is a person.',
        ];

        $propDefs['last_name'] = [
            'name' => 'last_name', 'nullable' => true,
            'label' => KText::_('Last Name'),
            'type' => 'string',
            'required' => 0,
            'appliesWhen' => ['kind' => 'person'],
            'positionForm' => 30200,
            'apiTitle' => 'Last name',
            'apiDescription' => 'Family name. Meaningful when `kind` is a person.',
        ];

        $propDefs['email'] = [
            'name' => 'email', 'nullable' => true,
            'label' => KText::_('Email'),
            'type' => 'string',
            'required' => 0,
            'addSearchBox' => true,
            'positionList' => 40,
            'positionForm' => 30300,
            'apiTitle' => 'Email',
            'apiDescription' => 'Primary contact address for the party.',
        ];

        $propDefs['phone'] = [
            'name' => 'phone', 'nullable' => true,
            'label' => KText::_('Phone'),
            'type' => 'phone', 'countryFinder' => ['ConfigboxModelParty', 'findPhoneCountry'],
            'addSearchBox' => true,
            'required' => 0,
            'positionList' => 45,
            'positionForm' => 30400,
            'apiTitle' => 'Phone',
            'apiDescription' => 'Primary contact number for the party.',
        ];

        // "I'm buying as" (ConfigboxBuyerType): what the customer said last - decides net or gross display and the
        // consumer texts of their next orders and quotes. Placed documents keep their own (frozen) value.
        $propDefs['buyer_type'] = [
            'name' => 'buyer_type', 'nullable' => true, 'dataType' => 'varchar(16)',
            'label' => KText::_('BUYER_TYPE_ADMIN_LABEL', 'Buys as'),
            'tooltip' => KText::_('BUYER_TYPE_ADMIN_TOOLTIP', 'Decides how prices are shown and whether the consumer texts and the withdrawal button apply. Not chosen yet: asked at the next checkout. Orders already placed keep what they were placed with.'),
            'type' => 'radio',
            'choices' => ConfigboxBuyerType::getChoices(),
            // One under the other, "Not chosen yet" with what it means; the lines under it are buyer_type_info's
            'stacked' => true,
            'choiceHints' => ['' => KText::_('BUYER_TYPE_ADMIN_HINT_NOT_CHOSEN', 'Asked at the next checkout')],
            'default' => null,
            'required' => 0,
            'appliesWhen' => ['kind' => 'person'],
            'addDropdownFilter' => true,
            'positionForm' => 38000,
            'apiTitle' => 'Buys as',
            'apiDescription' => 'What the customer said at checkout, in the quote request or in the customer area ("I\'m buying as"): `private` (a consumer: prices with VAT, consumer rights such as withdrawal) or `company` (a business). Null: not chosen yet - asked at the next checkout. Company accounts, sales partners and PunchOut buyers are always treated as `company`, whatever this says. Changing it never changes orders or quotes already made; they keep their own `buyerType`.',
        ];

        $propDefs['buyer_company_name'] = [
            'name' => 'buyer_company_name', 'nullable' => true, 'dataType' => 'varchar(255)',
            'label' => KText::_('BUYER_TYPE_ADMIN_COMPANY_NAME', 'Company name'),
            'tooltip' => KText::_('BUYER_TYPE_ADMIN_COMPANY_NAME_TOOLTIP', 'The company the customer buys for, given when they buy as a company. Printed on the billing address of their orders.'),
            'type' => 'string', 'default' => null, 'required' => 0,
            'appliesWhen' => ['kind' => 'person'],
            'positionForm' => 39000,
            'apiTitle' => 'Company name',
            'apiDescription' => 'The company a person buys for, given with buyer type `company`. Copied onto the billing address of new orders and quotes. Not the name of a company account (see companies).',
        ];

        $propDefs['buyer_type_source'] = [
            'name' => 'buyer_type_source', 'nullable' => true, 'dataType' => 'varchar(24)',
            'label' => KText::_('BUYER_TYPE_ADMIN_SOURCE', 'Buyer type set by'),
            'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true,
            'positionForm' => 40150,
            'apiTitle' => 'Buyer type set by',
            'apiDescription' => 'Where `buyerType` was set last: `checkout`, `quote_request`, `account` (customer area), `staff` (back office), `store` (a store\'s own code). Written by the store, never send it.',
        ];

        $propDefs['buyer_type_changed_at'] = [
            'name' => 'buyer_type_changed_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'label' => KText::_('BUYER_TYPE_ADMIN_CHANGED_AT', 'Buyer type set on'),
            'positionForm' => 40160,
            'apiTitle' => 'Buyer type set at',
            'apiDescription' => 'When `buyerType` was set last, UTC. Written by the store, never send it.',
        ];

        // The lines under "Buys as": what it decides, and who set it last and when ("Last chosen by the customer at
        // checkout on ...")
        $propDefs['buyer_type_info'] = [
            'name' => 'buyer_type_info',
            'label' => '',
            'type' => 'buyertypeinfo',
            'hideAdminLabel' => true,
            'appliesWhen' => ['kind' => 'person'],
            'positionForm' => 38500,
            'apiTitle' => 'Buyer type history',
            'apiDescription' => 'Back-office form chrome only (who set the buyer type last, and when); no value.',
        ];

        $propDefs['tax_id'] = [
            'name' => 'tax_id', 'nullable' => true,
            // "VAT ID" on the customer form, beside "Buys as" (the API keeps calling it a tax ID)
            'label' => KText::_('PARTY_LABEL_VAT_ID', 'VAT ID'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_PARTY_TAX_ID'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 40000,
            'apiTitle' => 'Tax ID',
        ];

        $propDefs['tax_id_type'] = [
            'name' => 'tax_id_type', 'nullable' => true,
            'label' => KText::_('COMMERCE2_LABEL_TAX_ID_TYPE'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::taxIdType(),
            'defaultlabel' => KText::_('COMMERCE2_SELECT_TAX_ID_TYPE'),
            'required' => 0,
            'positionForm' => 40100,
            'apiTitle' => 'Tax ID type',
            'apiDescription' => 'Which scheme `tax_id` belongs to, e.g. an EU VAT number or an ABN. Determines how it is interpreted, not whether it is valid.',
        ];

        // Cross/self FKs: pseudo-joins (see class doc). Display only; not a source of an automatic SQL join.
        $propDefs['buyer_reference'] = [
            'name' => 'buyer_reference', 'nullable' => true, 'dataType' => 'varchar(255)',
            'label' => KText::_('BUYER_REFERENCE_LABEL', 'Buyer reference (Leitweg-ID)'),
            'tooltip' => KText::_('BUYER_REFERENCE_CUSTOMER_TOOLTIP', 'The reference this customer wants on its e-invoices - for German public authorities the Leitweg-ID. Printed on its invoices and written into XRechnung and Peppol e-invoices. The customer can change it in the customer area.'),
            'type' => 'string', 'default' => null, 'required' => 0,
            'positionForm' => 40200,
            'apiTitle' => 'Buyer reference',
            'apiDescription' => 'EN 16931 BT-10: the reference the customer wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own; empty here falls back to the customer\'s company.',
        ];

        $propDefs['owner_agent_party_id'] = [
            'name' => 'owner_agent_party_id', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTY_LABEL_CUSTOMER_OF', 'Customer of'),
            'tooltip' => KText::_('COMMERCE2_PARTY_TOOLTIP_CUSTOMER_OF', 'The sales partner who keeps this customer. Empty for your own, direct customers.'),
            'type' => 'join',
            // The list says whose customer somebody is and filters by it: your own, any sales
            // partner's, or one sales partner's.
            'addDropdownFilter' => true,
            'positionList' => 35,
            'filterChoices' => ['ConfigboxModelParty', 'getCustomerOfFilterChoices'],
            'filterWhere' => ['ConfigboxModelParty', 'getCustomerOfFilterWhere'],
            'listValue' => ['ConfigboxModelParty', 'getCustomerOfListValue'],
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'display_name',
            'defaultlabel' => KText::_('COMMERCE2_SELECT_OWNER_AGENT'),
            'modelClass' => 'ConfigboxModelParty',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 50000,
        ];

        $propDefs['default_billing_address_id'] = [
            'name' => 'default_billing_address_id', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTY_LABEL_DEFAULT_BILLING'),
            'type' => 'join',
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'label',
            'defaultlabel' => KText::_('COMMERCE2_SELECT_ADDRESS'),
            'modelClass' => 'ConfigboxModelAddress',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 51000,
            'apiTitle' => 'Default billing address',
            'apiDescription' => 'Address pre-selected for invoicing. Documents keep their own address references, so changing this does not alter an order that already exists.',
        ];

        $propDefs['default_shipping_address_id'] = [
            'name' => 'default_shipping_address_id', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTY_LABEL_DEFAULT_SHIPPING'),
            'type' => 'join',
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'label',
            'defaultlabel' => KText::_('COMMERCE2_SELECT_ADDRESS'),
            'modelClass' => 'ConfigboxModelAddress',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 52000,
            'apiTitle' => 'Default delivery address',
            'apiDescription' => 'Address pre-selected for delivery. Documents keep their own address references.',
        ];

        $propDefs['is_anonymous'] = [
            'name' => 'is_anonymous',
            'label' => KText::_('COMMERCE2_PARTY_LABEL_ANONYMOUS'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_PARTY_ANONYMOUS'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 60000,
        ];

        // A sales partner's end customer: the currency its quotes are made in by default.
        $propDefs['preferred_currency_id'] = ConfigboxDocumentCurrency::getPreferenceProperty(
            65000,
            KText::_('CURRENCY_PREFERRED_PARTY_TOOLTIP', 'The currency quotes for this customer are made in - a sales partner quoting for them starts in it. Store default: the partner\'s own currency. Only enabled currencies can be chosen; one the store disables later counts as the store default.'),
            'ID of the currency (GET /currencies) new quotes for this party are made in; null leaves it to the company or the store. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`.'
        );

        // The addresses of this customer or contact, kept here - they have no screen of their own in the menu.
        $propDefs['addresses'] = [
            'name' => 'addresses',
            'label' => KText::_('COMMERCE2_PARTY_LABEL_ADDRESSES', 'Addresses'),
            'tooltip' => KText::_('COMMERCE2_PARTY_TOOLTIP_ADDRESSES', 'The addresses kept for this customer or contact. Which one is used for invoices and for delivery by default is chosen above.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAddresses',
            'viewFilters' => [
                ['filterName' => 'address.party_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'party_id',
            'parentKeyField' => 'id',
            'positionForm' => 70000,
            'apiTitle' => 'Addresses',
            'apiDescription' => 'The addresses of this party (see address, `party_id`).',
        ];

        // The data protection card: download all data, anonymise on a deletion request (ConfigboxPrivacy). A person's
        // card only - a company's data is the business's.
        $propDefs['privacy_actions'] = [
            'name' => 'privacy_actions',
            'label' => KText::_('PRIVACY_CARD_TITLE', 'Data protection'),
            'type' => 'privacyactions',
            'subjectParam' => 'party_id',
            'hideAdminLabel' => true,
            'appliesWhen' => ['kind' => 'person'],
            'positionForm' => 80000,
            'apiTitle' => 'Data protection actions',
            'apiDescription' => 'Back-office form chrome only (download all data, anonymise on a deletion request); no value.',
        ];

        // Timestamps: declared as (invisible) properties so KenedoModel::store()'s base-data loop persists
        // them — store() only writes columns that have a property. Filled in prepareForStorage().
        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'label' => KText::_('COMMERCE2_LABEL_CREATED_AT'), 'positionForm' => 900000,
        ];
        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'positionForm' => 900100,
            'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
        ];

        // platform_user_id: set programmatically (host CMS link), not a form field but needs to persist ->
        // declared invisible so store() writes it.
        $propDefs['platform_user_id'] = [
            'name' => 'platform_user_id', 'signed' => false, 'numberType' => 'integer', 'dataType' => 'int unsigned', 'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true,
            'positionForm' => 900200,
            'label' => KText::_('COMMERCE2_LABEL_PLATFORM_USER_ID', 'Host user account'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_PLATFORM_USER_ID', 'Id of the matching user in the host system (the Joomla or WordPress user). Empty for a party that has no login.'),
        ];

        // custom_fields: engine-owned JSON, deliberately NO property (see class doc).

        // Every field sits in a group (the back office's form rule): headings, labels and controls
        // then share one left edge, and a look that boxes its fields has a heading to hang them on.
        $propDefs['general_start'] = [
            'name' => 'general_start', 'type' => 'groupstart', 'title' => KText::_('General'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 9000,
        ];
        $propDefs['general_end'] = ['name' => 'general_end', 'type' => 'groupend', 'positionForm' => 69000];

        return $propDefs;
    }

    /**
     * The stock buttons, and the bulk actions on the selected rows: customer group, website groups
     * (ConfigboxGroupAssignment). The list inside a sales partner's record leaves the bulk actions
     * out (ConfigboxViewParties).
     *
     * @return list<array<string, mixed>>
     */
    public function getListingTasks()
    {
        return array_merge(parent::getListingTasks(), ConfigboxGroupAssignment::getListingTasks());
    }

    /**
     * Mutate $data in place with defaults/validation, then let the base run each property's prep.
     * Mirrors the codebase convention (e.g. ConfigboxModelCustomers): mutate the object, call
     * parent::prepareForStorage($data) LAST, return true|false. KenedoProperty::check() does not validate
     * enum membership, so we do it here (the columns are plain VARCHAR, not SQL ENUM).
     *
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {

        // A party must always have a display name; fall back to the person's name if the form left it blank.
        if (empty($data->display_name)) {
            $name = trim((isset($data->first_name) ? $data->first_name : '') . ' ' . (isset($data->last_name) ? $data->last_name : ''));
            $data->display_name = ($name !== '') ? $name : KText::_('COMMERCE2_PARTY_UNNAMED');
        }

        ConfigboxCommerceHelper::stampTimestamps($data);

        // "Buys as": '' is "not chosen yet". Changed here (staff, the API), it says so - where it came from and when.
        if (property_exists($data, 'buyer_type')) {
            $data->buyer_type = (ConfigboxBuyerType::normalize($data->buyer_type) !== '') ? ConfigboxBuyerType::normalize($data->buyer_type) : null;
            $current = !empty($data->id) ? ConfigboxBuyerType::getStored((int) $data->id) : null;
            if (!$current || (string) $current->type !== (string) $data->buyer_type) {
                $data->buyer_type_source = ($data->buyer_type !== null) ? 'staff' : null;
                $data->buyer_type_changed_at = ($data->buyer_type !== null) ? gmdate('Y-m-d H:i:s') : null;
            } else {
                $data->buyer_type_source = ($current->source !== '') ? $current->source : null;
                $data->buyer_type_changed_at = ($current->changedAt !== '') ? $current->changedAt : null;
            }
        }

        return parent::prepareForStorage($data);
    }

    /** @var string[]|null party id of a sales partner => its company name */
    protected static $salesPartnerNames = null;

    /**
     * @return string[] party id of a sales partner => its company name, by name
     */
    public static function getSalesPartnerNames()
    {

        if (self::$salesPartnerNames === null) {

            self::$salesPartnerNames = [];

            $db = KenedoPlatform::getDb();
            $db->setQuery("SELECT `party_id`, `company_name` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`').' ORDER BY `company_name`');

            foreach ((array) $db->loadObjectList() as $row) {
                self::$salesPartnerNames[(int) $row->party_id] = (string) $row->company_name;
            }
        }

        return self::$salesPartnerNames;
    }

    /**
     * The "Customer of" filter of the list: your own customers, any sales partner's, or one partner's.
     *
     * @return array<string, mixed>
     */
    public static function getCustomerOfFilterChoices()
    {

        $options = [
            'all'      => KText::_('COMMERCE2_PARTY_FILTER_ALL', 'All customers'),
            'direct'   => KText::_('COMMERCE2_PARTY_FILTER_DIRECT', 'Direct customers'),
            'partners' => KText::_('COMMERCE2_PARTY_FILTER_PARTNERS', 'Customers of sales partners'),
        ];

        foreach (self::getSalesPartnerNames() as $partyId => $name) {
            $options[$partyId] = sprintf(KText::_('COMMERCE2_PARTY_FILTER_OF', 'Customers of %s'), $name);
        }

        return $options;
    }

    /**
     * The condition for the two filter values that are not a sales partner.
     *
     * A direct customer is nobody's customer but the store's - and neither a sales partner itself nor
     * somebody who signs in for one, who are in the same table without being customers.
     *
     * @param string $value      direct | partners
     * @param string $tableAlias
     * @return string|null NULL for anything else (a sales partner's party id is matched as usual)
     */
    public static function getCustomerOfFilterWhere($value, $tableAlias)
    {

        $alias = '`'.preg_replace('/[^A-Za-z0-9_]/', '', $tableAlias).'`';

        if ($value === 'partners') {
            return $alias.'.`owner_agent_party_id` IS NOT NULL';
        }

        if ($value === 'direct') {
            return '('.$alias.'.`owner_agent_party_id` IS NULL'
                .' AND '.$alias.".`id` NOT IN (SELECT `party_id` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner')"
                .' AND '.$alias.".`id` NOT IN (SELECT e.`party_id` FROM `#__cbx_company_user` AS e JOIN `#__cbx_company` AS c ON c.`id` = e.`company_id` WHERE c.`company_type` = 'sales_partner'))";
        }

        return null;
    }

    /**
     * @param stdClass $record
     * @return string whose customer the record is, for the list
     */
    public static function getCustomerOfListValue($record)
    {

        $names = self::getSalesPartnerNames();
        $ownerId = isset($record->owner_agent_party_id) ? (int) $record->owner_agent_party_id : 0;

        if ($ownerId) {
            // HTML (a listValue draws the cell): the partner's name is the partner's own text
            return hsc(isset($names[$ownerId]) ? $names[$ownerId] : KText::_('COMMERCE2_PARTY_OWNER_UNKNOWN', 'A sales partner'));
        }

        if (isset($record->id) && isset($names[(int) $record->id])) {
            return hsc(KText::_('COMMERCE2_PARTY_IS_PARTNER', 'Sales partner'));
        }

        return hsc(KText::_('COMMERCE2_PARTY_IS_DIRECT', 'Direct'));
    }

    /**
     * The country of a phone number where its own record says none (property type `phone`, `countryFinder`).
     *
     * @param stdClass $record
     * @return string ISO code, '' when none is known
     */
    public static function findPhoneCountry($record)
    {
        return empty($record->id) ? '' : ConfigboxPhoneHelper::getPartyCountryCode($record->id);
    }

}
