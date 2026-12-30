<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxAgentAccess;
use ConfigboxConsentLog;
use ConfigboxCountryHelper;
use ConfigboxDocumentCurrency;
use ConfigboxPermissionHelper;
use ConfigboxPhoneHelper;
use ConfigboxRecordCustomer;
use ConfigboxTimeZoneHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use ConfigboxVatIdValidation;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountLinks;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Types\SecretProperty as KenedoPropertySecret;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function array_keys;
use function array_merge;
use function count;
use function defined;
use function filter_var;
use function in_array;
use function intval;
use function preg_match;
use function property_exists;
use function strlen;
use function strpos;
use function strval;
use function substr;
use function trim;
use function var_export;

/**
 * @method ConfigboxRecordCustomer|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordCustomer[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 */
#[LegacyName('ConfigboxModelCustomers')]
class CustomersModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'customers';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'customer';
    }

    /**
     * What the last check found.
     *
     * @var array<int, array{fieldName: string, errorCode: string, message: string|null}>
     * @see validateData(), setValidationIssues(), getValidationIssues()
     */
    protected $validationIssues = [];

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_users';
    }

    /**
     * @return string Name of the table's primary key
     */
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
            'label' => KText::_('ID'),
            'default' => 0,
            'canSortBy' => true,
            'addSearchBox' => true,
            'positionForm' => 100,
        ];

        $propDefs['billing_start'] = [
            'name' => 'billing_start',
            'type' => 'groupstart',
            'title' => KText::_('Billing'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 200,
        ];

        $propDefs['billing_company_name'] = [
            'name' => 'billing_company_name',
            'label' => KText::_('Billing Company Name'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'canSortBy' => true,
            'positionList' => 50,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admincustomers',
            'listCellWidth' => '80px',
            'addSearchBox' => true,
            'positionForm' => 300,
            'apiTitle' => 'Billing company',
            'apiDescription' => 'Company name on the invoice.',
        ];

        $propDefs['billing_salutation_id'] = [
            'name' => 'billing_salutation_id', 'nullable' => true,
            'label' => KText::_('Billing Salutation'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Choose a Salutation'),
            'modelClass' => 'ConfigboxModelSalutations',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'positionForm' => 400,
            'apiTitle' => 'Billing salutation',
            'apiDescription' => 'Form of address on the invoice.',
        ];

        $propDefs['billing_first_name'] = [
            'name' => 'billing_first_name',
            'label' => KText::_('Billing First Name'),
            'type' => 'string',
            'default' => '',
            'positionList' => 20,
            'canSortBy' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admincustomers',
            'listCellWidth' => '80px',
            'required' => 1,
            'positionForm' => 500,
            'apiTitle' => 'Billing first name',
            'apiDescription' => 'First name on the invoice.',
        ];

        $propDefs['billing_last_name'] = [
            'name' => 'billing_last_name',
            'label' => KText::_('Billing Last Name'),
            'type' => 'string',
            'default' => '',
            'positionList' => 30,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admincustomers',
            'listCellWidth' => '80px',
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'addSearchBox' => true,
            'required' => 1,
            'positionForm' => 600,
            'apiTitle' => 'Billing last name',
            'apiDescription' => 'Last name on the invoice.',
        ];

        $propDefs['billing_address_line_1'] = [
            'name' => 'billing_address_line_1',
            'label' => KText::_('Billing Address'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 700,
            'apiTitle' => 'Billing address line 1',
            'apiDescription' => 'Street and number for the invoice.',
        ];

        $propDefs['billing_address_line_2'] = [
            'name' => 'billing_address_line_2',
            'label' => KText::_('Billing Address 2'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 800,
            'apiTitle' => 'Billing address line 2',
            'apiDescription' => 'Additional billing address line.',
        ];

        $propDefs['billing_postal_code'] = [
            'name' => 'billing_postal_code',
            'label' => KText::_('Billing Postal Code'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 900,
            'apiTitle' => 'Billing postal code',
            'apiDescription' => 'Postal code for the invoice.',
        ];

        $propDefs['billing_city'] = [
            'name' => 'billing_city',
            'label' => KText::_('Billing City'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 1000,
            'apiTitle' => 'Billing city',
            'apiDescription' => 'City name for the invoice, as free text.',
        ];

        $propDefs['billing_country_id'] = [
            'name' => 'billing_country_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('Billing Country'),
            'apiDescription' => 'The country of the billing address (a `country` id).',
            'type' => 'countryselect',
            'stateFieldName' => 'billing_state_id',
            'defaultlabel' => KText::_('Choose Country'),
            'required' => 1,
            'positionForm' => 1100,
        ];

        $propDefs['billing_state_id'] = [
            'name' => 'billing_state_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('Billing State'),
            'apiDescription' => 'The state or province of the billing address (a `state` id). Empty where the country has none.',
            'type' => 'stateselect',
            'countryFieldName' => 'billing_country_id',
            'positionForm' => 1200,
        ];

        $propDefs['billing_county_id'] = [
            'name' => 'billing_county_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('Billing County'),
            'apiDescription' => 'The county of the billing address (a `county` id). Empty where the state has none.',
            'type' => 'countyselect',
            'stateFieldName' => 'billing_state_id',
            'positionForm' => 1300,
        ];

        $propDefs['billing_city_id'] = [
            'name' => 'billing_city_id', 'nullable' => true,
            'label' => KText::_('Billing City'),

            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'city_name',
            'defaultlabel' => KText::_('Select City'),

            'modelClass' => 'ConfigboxModelCities',
            'modelMethod' => 'getRecords',
            'positionForm' => 1400,
            'apiTitle' => 'Billing city record',
            'apiDescription' => 'Reference to a managed city record, on stores that use one. Mutually exclusive with the free-text `billing_city`.',
        ];

        $propDefs['billing_email'] = [
            'name' => 'billing_email',
            'label' => KText::_('Billing Email'),
            'type' => 'string',
            'default' => '',
            'required' => 1,
            'positionList' => 40,
            'canSortBy' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admincustomers',
            'addSearchBox' => true,
            'positionForm' => 1500,
            'apiTitle' => 'Billing email',
            'apiDescription' => 'Contact email for invoicing.',
        ];

        $propDefs['billing_phone'] = [
            'name' => 'billing_phone',
            'label' => KText::_('Billing Phone'),
            'type' => 'phone', 'countryField' => 'billing_country_id', 'countryFinder' => ['ConfigboxModelCustomers', 'findPhoneCountry'],
            'addSearchBox' => true,
            'default' => '',
            'required' => 0,
            'positionList' => 45,
            'positionForm' => 1600,
            'apiTitle' => 'Billing phone',
            'apiDescription' => 'Contact phone for invoicing.',
        ];

        $propDefs['billing_end'] = [
            'name' => 'billing_end',
            'type' => 'groupend',
            'positionForm' => 1700,
        ];

        $propDefs['shipping_start'] = [
            'name' => 'shipping_start',
            'type' => 'groupstart',
            'title' => KText::_('Shipping'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 1800,
        ];

        $propDefs['shipping_company_name'] = [
            'name' => 'shipping_company_name',
            'label' => KText::_('Company Name'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 1900,
            'apiTitle' => 'Delivery company',
            'apiDescription' => 'Company name for delivery, when shipping to a business.',
        ];

        $propDefs['shipping_salutation_id'] = [
            'name' => 'shipping_salutation_id', 'nullable' => true,
            'label' => KText::_('Salutation'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Choose a Salutation'),
            'modelClass' => 'ConfigboxModelSalutations',
            'modelMethod' => 'getRecords',
            'positionForm' => 2000,
            'apiTitle' => 'Delivery salutation',
            'apiDescription' => 'Form of address for the delivery recipient.',
        ];

        $propDefs['shipping_first_name'] = [
            'name' => 'shipping_first_name',
            'label' => KText::_('First Name'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'component' => 'com_configbox',
            'controller' => 'admincustomers',
            'positionForm' => 2100,
            'apiTitle' => 'Delivery first name',
            'apiDescription' => 'Recipient\'s first name for delivery.',
        ];

        $propDefs['shipping_last_name'] = [
            'name' => 'shipping_last_name',
            'label' => KText::_('Last Name'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'component' => 'com_configbox',
            'controller' => 'admincustomers',
            'positionForm' => 2200,
            'apiTitle' => 'Delivery last name',
            'apiDescription' => 'Recipient\'s last name for delivery.',
        ];

        $propDefs['shipping_address_line_1'] = [
            'name' => 'shipping_address_line_1',
            'label' => KText::_('Address'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 2300,
            'apiTitle' => 'Delivery address line 1',
            'apiDescription' => 'Street and number for delivery.',
        ];

        $propDefs['shipping_address_line_2'] = [
            'name' => 'shipping_address_line_2',
            'label' => KText::_('Address 2'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 2400,
            'apiTitle' => 'Delivery address line 2',
            'apiDescription' => 'Additional delivery address line.',
        ];

        $propDefs['shipping_postal_code'] = [
            'name' => 'shipping_postal_code',
            'label' => KText::_('ZIP Code'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 2500,
            'apiTitle' => 'Delivery postal code',
            'apiDescription' => 'Postal code for delivery.',
        ];

        $propDefs['shipping_city'] = [
            'name' => 'shipping_city',
            'label' => KText::_('City'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 2600,
            'apiTitle' => 'Delivery city',
            'apiDescription' => 'City name for delivery, as free text. Where the store uses a managed city list, `shipping_city_id` carries the reference instead.',
        ];

        $propDefs['shipping_country_id'] = [
            'name' => 'shipping_country_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('Country'),
            'apiDescription' => 'The country of the delivery address (a `country` id).',
            'type' => 'countryselect',
            'stateFieldName' => 'shipping_state_id',
            'defaultlabel' => KText::_('Choose Country'),
            'positionForm' => 2700,
        ];

        // NOTE: these two (then named 'state' and 'county_id') were each declared twice here, back to
        // back and unconditionally, so the first of each pair was dead - overwritten before anything
        // could read it. The dead copies were also wrong in ways that were therefore invisible: the
        // discarded county property was typed 'string' rather than 'countyselect'. Only the versions
        // that actually took effect are kept.
        $propDefs['shipping_state_id'] = [
            'name' => 'shipping_state_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('State'),
            'apiDescription' => 'The state or province of the delivery address (a `state` id). Empty where the country has none.',
            'type' => 'stateselect',
            'countryFieldName' => 'shipping_country_id',
            'positionForm' => 3000,
        ];

        $propDefs['shipping_county_id'] = [
            'name' => 'shipping_county_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('County'),
            'apiDescription' => 'The county of the delivery address (a `county` id). Empty where the state has none.',
            'type' => 'countyselect',
            'stateFieldName' => 'shipping_state_id',
            'positionForm' => 3100,
        ];

        $propDefs['shipping_city_id'] = [
            'name' => 'shipping_city_id', 'nullable' => true,
            'label' => KText::_('City'),

            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'city_name',
            'defaultlabel' => KText::_('Select City'),

            'modelClass' => 'ConfigboxModelCities',
            'modelMethod' => 'getRecords',
            'positionForm' => 3200,
            'apiTitle' => 'Delivery city record',
            'apiDescription' => 'Reference to a managed city record, on stores that use one. Mutually exclusive with the free-text `shipping_city`.',
        ];

        $propDefs['shipping_email'] = [
            'name' => 'shipping_email',
            'label' => KText::_('Email'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 3300,
            'apiTitle' => 'Delivery email',
            'apiDescription' => 'Contact email for the delivery.',
        ];

        $propDefs['shipping_phone'] = [
            'name' => 'shipping_phone',
            'label' => KText::_('Phone'),
            'type' => 'phone', 'countryField' => 'shipping_country_id', 'countryFinder' => ['ConfigboxModelCustomers', 'findPhoneCountry'],
            'default' => '',
            'required' => 0,
            'positionForm' => 3400,
            'apiTitle' => 'Delivery phone',
            'apiDescription' => 'Contact phone for the delivery.',
        ];

        $propDefs['shipping_end'] = [
            'name' => 'shipping_end',
            'type' => 'groupend',
            'positionForm' => 3500,
        ];

        $propDefs['other_start'] = [
            'name' => 'other_start',
            'type' => 'groupstart',
            'title' => KText::_('Other'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 3600,
        ];

        $propDefs['vat_number'] = [
            'name' => 'vat_number',
            'label' => KText::_('VAT IN'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'tooltip' => KText::_('The VAT identification number of the customer.'),
            'positionForm' => 3700,
            'apiTitle' => 'VAT identification number',
            'apiDescription' => 'Customer\'s VAT identification number, with its country prefix (EL for Greece, XI for Northern Ireland). Checked against the EU\'s VIES service when the customer saves it; accepted unchecked when VIES cannot be reached. For a store in the EU, a VAT ID of the buyer\'s own member state - not the store\'s - makes a delivery to another member state VAT-free (intra-Community supply); a customer in the store\'s own country pays VAT with or without one.',
        ];

        $propDefs['shipping_same_as_billing'] = [
            'name' => 'shipping_same_as_billing',
            'label' => KText::_('Billing address same as delivery'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 3800,
            'apiTitle' => 'Billing same as delivery',
            'apiDescription' => 'Whether the billing fields mirror the delivery fields. When set, the `billing_*` fields are not maintained separately and should be read from their `shipping_*` counterparts.',
        ];

        $propDefs['group_id'] = [
            'name' => 'group_id', 'nullable' => true,
            'label' => KText::_('Customer Group'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelCustomerGroups',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'positionList' => 10000,
            'addDropdownFilter' => true,
            'canSortBy' => true,
            'positionForm' => 3900,
            'apiTitle' => 'Customer group',
            'apiDescription' => 'Group deciding which price overrides and payment methods apply to this customer.',
        ];

        // Whether an AI agent may act for this account: the most specific level of the cascade
        // (ConfigboxAgentAccess::resolve()). The form shows the whole chain under the field.
        $propDefs['agent_use'] = [
            'name' => 'agent_use', 'dataType' => 'varchar(16)', 'nullable' => false,
            'label' => KText::_('AGENT_USE_LABEL', 'AI agent use'),
            'tooltip' => KText::_('AGENT_USE_TOOLTIP_PERSON', 'Whether an AI agent may act for this customer. This is the last and most specific level: the store setting for the customer\'s kind comes first, then their customer group, then their company or sales partner, then this field. The most specific level that says something decides; "As the level above" leaves it to the levels before. Always allowed and Not allowed here count whatever the levels above say. On request: not until a request is approved - approving sets this field to Always allowed. A change counts from the next thing the agent does; a connection is not ended.'),
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getUseChoices(),
            // "As the store setting says" says what the store setting is (on the form; the list filter keeps the short label).
            'inheritedValue' => ['ConfigboxInheritedValues', 'agentUse'],
            'default' => 'inherit',
            'required' => 0,
            'positionList' => 10100,
            'addDropdownFilter' => true,
            'positionForm' => 3950,
            'apiTitle' => 'AI agent use',
            'apiDescription' => 'The customer\'s own level in the decision whether an AI agent (a connected assistant, a machine client, a PunchOut account) may act for them: `inherit` - as the levels above say (the store setting for the customer\'s kind `agent_access_personal` / `agent_access_company` / `agent_access_partners`, then the customer group\'s `agent_access`, then the company\'s or sales partner\'s `agent_access`); `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The most specific level that is not `inherit` decides. Before 3.8.95 the values were `default`, `enabled` and `blocked`; they are still accepted and read as `inherit`, `everyone` and `none`. Takes effect on the agent\'s next call; connections are not ended.',
        ];

        $propDefs['platform_user_id'] = [
            'name' => 'platform_user_id', 'signed' => false, 'numberType' => 'integer', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('Platform User ID'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 4000,
            'apiTitle' => 'Host user account',
            'apiDescription' => 'Id of the matching user in the host CMS. Empty for a guest who never registered.',
        ];

        $propDefs['language_tag'] = [
            'name' => 'language_tag', 'nullable' => false,
            'label' => KText::_('Preferred Language'),
            'apiDescription' => 'The language the customer gets e-mails and documents in, as a tag such as en-GB. One of the store\'s active languages.',
            'type' => 'pseudojoin', 'dataType' => 'varchar(5)',
            'isPseudoJoin' => true,
            'propNameKey' => 'tag',
            'propNameDisplay' => 'label',
            'defaultlabel' => KText::_('Select Language'),

            'modelClass' => 'ConfigboxModelLanguages',
            'modelMethod' => 'getActiveLanguages',

            'required' => 0,
            'positionForm' => 4100,
        ];

        // The currency the account sees prices in once signed in (its company's wins, if it has one).
        $propDefs['preferred_currency_id'] = ConfigboxDocumentCurrency::getPreferenceProperty(
            4150,
            KText::_('CURRENCY_PREFERRED_ACCOUNT_TOOLTIP', 'The currency this customer sees prices in once signed in - catalog, configurator, cart, quotes. A company the customer buys for can set its own, which then counts instead. Only enabled currencies can be chosen.'),
            'ID of the currency (GET /currencies) the customer sees prices in once signed in; null for the store\'s default. The company\'s preferred currency, where the customer buys for one, counts first.'
        );

        $propDefs['timezone'] = ConfigboxTimeZoneHelper::getPropertyDefinition(
            'timezone',
            KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'),
            KText::_('TIMEZONE_CUSTOMER_HINT', 'The time zone this customer sees times in - in the shop and in e-mails and documents to them. Empty: decided by their address, else their browser, else the store\'s default.'),
            KText::_('TIMEZONE_CUSTOMER_AUTOMATIC', 'Automatic - by address, browser or store default'),
            4150,
            'Time zone',
            'IANA time zone name the customer chose (e.g. `America/New_York`). Times shown to the customer, and in e-mails and documents to them, use it. Empty: decided by their billing address, else their browser, else the store default.'
        );

        $propDefs['newsletter'] = [
            'name' => 'newsletter',
            'label' => KText::_('Newsletter'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 4200,
            'apiTitle' => 'Newsletter opt-in',
            'apiDescription' => 'Whether the customer consented to marketing email.',
        ];

        $propDefs['is_temporary'] = [
            'name' => 'is_temporary', 'dataType' => 'int unsigned',
            'label' => KText::_('Temporary Customer'),
            'type' => 'boolean',
            'required' => 0,
            'default' => 0,
            'positionForm' => 4300,
            'apiTitle' => 'Temporary record',
            'apiDescription' => 'Whether this customer was created by a guest checkout rather than a registration. Temporary customers are removed by the cleanup task once their carts expire.',
        ];

        $propDefs['custom_1'] = [
            'name' => 'custom_1', 'nullable' => true,
            'label' => KText::_('Custom Field 1'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 4400,
            'apiTitle' => 'Custom field 1',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_2'] = [
            'name' => 'custom_2', 'nullable' => true,
            'label' => KText::_('Custom Field 2'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 4500,
            'apiTitle' => 'Custom field 2',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_3'] = [
            'name' => 'custom_3', 'nullable' => true,
            'label' => KText::_('Custom Field 3'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 4600,
            'apiTitle' => 'Custom field 3',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_4'] = [
            'name' => 'custom_4', 'nullable' => true,
            'label' => KText::_('Custom Field 4'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'positionForm' => 4700,
            'apiTitle' => 'Custom field 4',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['other_end'] = [
            'name' => 'other_end',
            'type' => 'groupend',
            'positionForm' => 4800,
        ];

        $propDefs['created'] = [
            'name' => 'created',
            'label' => KText::_('Creation Date'),
            'type' => 'datetime',
            'default' => null,
            'required' => 0,
            'positionForm' => 10000,
            'invisible' => true,
            'apiTitle' => 'Created',
            'apiDescription' => 'When the customer record was first written.',
        ];

        return $propDefs;
    }

    /**
     * This is overridden because the user field definitions say what fields are there (instead of model properties)
     *
     * @param string|null $formType The customer form the request comes from (checkout, quotation, saveorder, profile):
     *                              the store's own fields which that form does not have are dropped from the request,
     *                              see isStorePropertyClosed(). Null for a caller that is no customer form (the API).
     * @return stdClass
     */
    public function getDataFromRequest($formType = null)
    {

        $fieldDefinitions = ConfigboxUserHelper::getUserFields();
        $properties = $this->getProperties();

        $data = new stdClass();
        foreach ($fieldDefinitions as $fieldName => $fieldDefinition) {
            $properties[$fieldName]->getDataFromRequest($data);
        }

        // The store's own fields. One the posted form does not have stays out of the data, so that it is not taken
        // for emptied (prepareForStorage() keeps its stored value).
        $inForm = $this->getStorePropertiesForForm(($formType === null) ? KRequest::getString('form_type', '') : $formType);
        foreach ($this->getStoreProperties() as $fieldName => $property) {

            if ($formType !== null && $this->isStorePropertyClosed($property, $formType)) {
                $this->dropStorePropertyFromRequest($property);
                continue;
            }

            $property->getDataFromRequest($data);
            if (!isset($inForm[$fieldName]) && !isset($data->$fieldName) && KRequest::getVar($fieldName, null) === null) {
                unset($data->$fieldName);
            }
        }

        $properties['custom_1']->getDataFromRequest($data);
        $properties['custom_2']->getDataFromRequest($data);
        $properties['custom_3']->getDataFromRequest($data);
        $properties['custom_4']->getDataFromRequest($data);
        $properties['group_id']->getDataFromRequest($data);
        $properties['id']->getDataFromRequest($data);

        // Staff's to set, never the customer's own: outside the back office the stored value stands.
        if (KenedoPlatform::p()->isAdminArea() && KRequest::getString('agent_use', '') !== '') {
            $properties['agent_use']->getDataFromRequest($data);
            $data->agent_use = ConfigboxAgentAccess::normaliseOverride($data->agent_use);
        } else {
            $data->agent_use = ConfigboxAgentAccess::getAccountUse(isset($data->id) ? (int) $data->id : 0);
        }

        $data->platform_user_id = KRequest::getInt('platform_user_id');

        // The preferred currency, where the form has it (back office); a form without it keeps the stored one.
        if (KRequest::getVar('preferred_currency_id', null) !== null) {
            $data->preferred_currency_id = ConfigboxDocumentCurrency::normalizeKeptPreference(KRequest::getString('preferred_currency_id', ''), '#__cbx_users', isset($data->id) ? (int) $data->id : 0);
        } else {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT `preferred_currency_id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => isset($data->id) ? (int) $data->id : 0]);
            $stored = (int) $db->loadResult();
            $data->preferred_currency_id = $stored ? $stored : null;
        }

        return $data;

    }

    /**
     * The fields a store has added to the customer (model_property_customization/customers.php), without the stock
     * ones it only changed.
     *
     * @return KenedoProperty[] Keys are the fields' names
     */
    public function getStoreProperties()
    {

        $names = array_diff_key($this->getCustomPropertyDefinitions(), $this->getPropertyDefinitions());

        return array_filter($names ? array_intersect_key($this->getProperties(), $names) : [], function ($property) {
            return $property->getStorageKind() !== 'layout';
        });

    }

    /**
     * Those of the store's own fields that a customer form has. The definition says so with the key customerForms:
     * a list of form types (checkout, quotation, saveorder, profile), true for all four, or false for a field of the
     * staff's. The customer record in the back office has every field with the key, also with false.
     *
     * @param string $formType
     * @return KenedoProperty[] Keys are the fields' names
     */
    public function getStorePropertiesForForm($formType)
    {

        $isBackOffice = KenedoPlatform::p()->isAdminArea();

        return array_filter($this->getStoreProperties(), function ($property) use ($formType, $isBackOffice) {
            return $isBackOffice ? $property->getPropertyDefinition('customerForms') !== null : $this->isStorePropertyInForm($property, $formType);
        });

    }

    /**
     * @param KenedoProperty $property
     * @param string $formType
     * @return bool
     */
    public function isStorePropertyInForm($property, $formType)
    {
        $forms = $property->getPropertyDefinition('customerForms');
        return ($formType !== '' && ($forms === true || in_array($formType, (array) $forms, true)));
    }

    /**
     * Whether a customer may not send the field with this form: its definition says which forms have it, and this is
     * none of them. Without the key customerForms it stays open, for stores whose template has the field.
     *
     * @param KenedoProperty $property
     * @param string $formType
     * @return bool Never in the back office
     */
    public function isStorePropertyClosed($property, $formType)
    {
        return KenedoPlatform::p()->isAdminArea() === false
            && $property->getPropertyDefinition('customerForms') !== null
            && $this->isStorePropertyInForm($property, $formType) === false;
    }

    /**
     * Takes all a request can say about a field out of it. Not reading the field is not enough: files, images and
     * secrets look for an upload or a delete mark while they are stored.
     *
     * @param KenedoProperty $property
     * @return void
     */
    protected function dropStorePropertyFromRequest($property)
    {

        $name = $property->propertyName;

        foreach (array_merge($this->getStorePropertyKeys($property), [$name.'-delete', $name.KenedoPropertySecret::CLEAR_SUFFIX]) as $key) {
            KRequest::setVar($key, null);
        }

        unset($_FILES[$name]);

    }

    /**
     * @param KenedoProperty $property
     * @return string[] The field's names in the data: its own, a translatable one has one per language too
     */
    protected function getStorePropertyKeys($property)
    {

        $keys = [$property->propertyName];

        if ($property->getType() === 'translatable') {
            foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
                $keys[] = KenedoLanguageHelper::getTranslationKey($property->propertyName, $tag);
            }
        }

        return $keys;

    }

    /**
     * What a form says under one of the store's own fields that is empty though it is required: the definition's
     * messageMissing, else "Please fill in this field."
     *
     * @param KenedoProperty $property
     * @return string
     */
    public function getStorePropertyMissingMessage($property)
    {
        $message = $property->getPropertyDefinition('messageMissing', '');
        return (is_string($message) && $message !== '') ? $message : ConfigboxUserHelper::getUserFieldMessage($property->propertyName, 'empty_field');
    }

    /**
     * Adds the stored values of the store's own fields that the data does not have. An order's address never has
     * them, the user record only those with a column in the customers' table.
     *
     * @param stdClass $data Customer data or order address; the id is the customer's
     * @return void
     */
    public function addStorePropertyValues($data)
    {

        $names = [];

        foreach ($this->getStoreProperties() as $property) {
            foreach ($this->getStorePropertyKeys($property) as $name) {
                if (property_exists($data, $name)) {
                    continue;
                }
                // Null keeps a stored secret; its stored text would be taken for a new one
                if ($property->getType() === 'secret') {
                    $data->$name = null;
                } else {
                    $names[] = $name;
                }
            }
        }

        if (!$names) {
            return;
        }

        $record = empty($data->id) ? null : $this->getRecord((int) $data->id);

        foreach ($names as $name) {
            $data->$name = isset($record->$name) ? $record->$name : null;
        }

    }

    /**
     * Storing a customer can change whether an AI agent may act for them (the field "Use of AI
     * agents"): the agent activity log says so, like it does for a request that was approved.
     *
     * @param stdClass $data
     * @return true
     * @throws KenedoValidationException
     * @throws KenedoSystemException
     */
    public function store($data)
    {

        $customerId = !empty($data->id) ? (int) $data->id : 0;
        $before = $customerId ? ConfigboxAgentAccess::mayUseAgents($customerId) : null;
        // The newsletter consent as it was: a change of it is recorded with the words the form showed (ConfigboxConsentLog)
        $newsletterBefore = ConfigboxConsentLog::getStoredNewsletter($customerId);

        $success = parent::store($data);

        if ($before !== null) {
            ConfigboxAgentAccess::noteUseChange($customerId, $before);
        }

        $storedId = !empty($data->id) ? (int) $data->id : $customerId;
        if ($storedId && property_exists($data, 'newsletter') && $data->newsletter !== null) {
            try {
                ConfigboxConsentLog::noteNewsletterChange($storedId, $newsletterBefore, (string) $data->newsletter);
            } catch (Exception $e) {
                KLog::log('The newsletter consent of customer '.$storedId.' could not be recorded: '.$e->getMessage(), 'error');
            }
        }

        return $success;
    }

    public function prepareForStorage($data)
    {

        // In case 'shipping_same_as_billing' wasn't set, set the default value.
        if ($data->shipping_same_as_billing === null) {
            $props = $this->getProperties();
            $data->shipping_same_as_billing = $props['shipping_same_as_billing']->getPropertyDefinition('default', '1');
        }

        // If shipping is same as billing, copy over billing fields
        if ($data->shipping_same_as_billing == 1) {
            $fieldDefinitions = ConfigboxUserHelper::getUserFields();
            foreach ($fieldDefinitions as $fieldName => $fieldDefinition) {
                // If it's a billing field..
                if (strpos($fieldName, 'billing_') === 0) {
                    // ..get the corresponding shipping field name and copy the value over
                    $pendant = 'shipping_'.substr($fieldName, strlen('billing_'));
                    $data->$pendant = $data->$fieldName;
                }
            }
        }

        // If we got a shipping_city_id, overwrite the shipping_city text value
        if (!empty($data->shipping_city_id)) {
            $data->shipping_city = ConfigboxCountryHelper::getCityName($data->shipping_city_id);
        }

        // If we got a billing_city_id, overwrite the billing_city text value
        if (!empty($data->billing_city_id)) {
            $data->billing_city = ConfigboxCountryHelper::getCityName($data->billing_city_id);
        }

        // On updates with no user password, put the existing password in the data
        if ($data->id && empty($data->password)) {
            $user = ConfigboxUserHelper::getUser($data->id, false, false);
            if ($user && !empty($user->password)) {
                $data->password = $user->password;
            }
        }

        if (empty($data->created)) {
            if ($data->id) {
                $user = ConfigboxUserHelper::getUser($data->id, false, false);
                if ($user && !empty($user->created)) {
                    $data->created = $user->created;
                }
            } else {
                $data->created = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
            }
        }

        // An EU VAT ID typed without its country code gets the billing country's (Greece: EL) - the tax rules need it
        if (!empty($data->vat_number) && !empty($data->billing_country_id)) {
            $billingCountry = ConfigboxCountryHelper::getCountry((int) $data->billing_country_id);
            if ($billingCountry) {
                $data->vat_number = ConfigboxVatIdValidation::completeWithCountry($data->vat_number, (string) $billingCountry->country_2_code);
            }
        }

        // Remove the flag to make the customer non-temporary
        $data->is_temporary = 0;

        $this->addStorePropertyValues($data);

        parent::prepareForStorage($data);

        return true;

    }

    /**
     * THROWS on refusal, never returns false (exceptions conversion). Callers catch
     * KenedoValidationException; comparing the return value against false is dead code — that
     * exact mistake in orderAddressComplete() 500'd the checkout for every guest. For a yes/no
     * probe, catch the exception and treat it as the "no" branch.
     *
     * @param stdClass $data A customer's record or an order's address
     * @param string $context
     * @return true
     * @throws KenedoValidationException carrying one issue per refused field
     */
    public function validateData($data, $context = '')
    {

        // Sneak in the right context from the form_type
        if ($context == '') {
            if (KRequest::getString('form_type')) {
                $context = KRequest::getString('form_type');
            }
        }

        // Last resort, and the one that makes this callable off a form at all. The context selects a
        // COLUMN - 'require_'.$context, one of require_checkout / require_quotation / require_saveorder
        // / require_profile on the user-field definitions - so an empty one asked for `require_`, which
        // no definition has: PHP warned "Undefined property: KenedoObject::$require_" and every field
        // then read as not-required. Harmless-looking on a form, where form_type is always posted, and
        // fatal off one: the entity API, the MCP tools and the CLI importer have no request to sneak a
        // form_type out of, so `cbx_create_entity` on a customer failed outright.
        //
        // 'profile' is the right default because it is the ADMIN CRUD context - the account's own field
        // set, independent of any checkout or quotation step - and admin CRUD is exactly what a caller
        // with no form is doing. A caller that means a checkout still says so, and every in-tree caller
        // does (checkout.php passes 'checkout'; rfq/saveorder/user pass the form's own type).
        //
        // BE AWARE IT IS THE STRICTEST OF THE FOUR, not the loosest: on stock definitions 'profile'
        // requires 19 fields against checkout's 18, quotation's 11 and saveorder's 3. That is not a
        // reason to pick a laxer one - it is what admin CRUD means - but it does make this a real
        // behaviour change for callers that had no context: they were validating against a column that
        // did not exist, so EVERY field read as not-required and nothing was ever refused. Records the
        // API accepted before may now be refused, correctly. In practice the bill is the 9 billing
        // fields: 'newsletter' is in $ignoredFields, and the 9 shipping_* ones drop out whenever
        // shipping_same_as_billing is set.
        if ($context == '') {
            $context = 'profile';
        }

        $keyRequired = 'require_'.$context;
        $fieldDefinitions = ConfigboxUserHelper::getUserFields();
        $validationIssues = [];

        $ignoredFields = ['shipping_same_as_billing', 'newsletter'];

        // With 'same as billing' on, the shipping fields are DERIVED - prepareForStorage() copies
        // them from billing before validation ever runs - so any problem with them IS a billing
        // problem, and the customer should read it once, on the field they can actually edit.
        // Validating the copies too doubled every message ("Billing X is required." AND
        // "Shipping X is required.") for fields the form does not even show while the box is ticked.
        if ($data->shipping_same_as_billing == 1) {
            foreach (array_keys((array) $fieldDefinitions) as $fieldName) {
                if (strpos($fieldName, 'shipping_') === 0) {
                    $ignoredFields[] = $fieldName;
                }
            }
        }

        // First, check for required empty fields
        foreach ($fieldDefinitions as $fieldName => $fieldDefinition) {

            // Skip ignored fields
            if (in_array($fieldName, $ignoredFields)) {
                continue;
            }

            // Prepare value
            $value = trim(strval($data->$fieldName));

            // Check for missing data
            if ($fieldDefinition->$keyRequired && empty($value)) {

                // Empty for a reason: there was nothing to choose from
                if ($this->hasNothingToChoose($fieldName, $data, $fieldDefinitions, $keyRequired)) {
                    continue;
                }

                // Add a validation issue
                $validationIssues[] = [
                    'fieldName' => $fieldName,
                    'errorCode' => 'empty_field',
                    'message' => ConfigboxUserHelper::getUserFieldMessage($fieldName, 'empty_field'),
                ];

            }
        }

        // Now check for non-empty fields with specific validation
        foreach ($fieldDefinitions as $fieldName => $fieldDefinition) {

            if (in_array($fieldName, $ignoredFields)) {
                continue;
            }

            // Prepare value
            $value = trim(strval($data->$fieldName));

            // Skip non-empty fields
            if ($value === '') {
                continue;
            }

            switch ($fieldName) {

                case 'shipping_email':
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $validationIssues[] = [
                            'fieldName' => $fieldName,
                            'errorCode' => 'invalid_value',
                            'message' => ConfigboxUserHelper::getUserFieldMessage($fieldName, 'invalid_value'),
                        ];
                    }
                    break;

                case 'billing_email':
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $validationIssues[] = [
                            'fieldName' => $fieldName,
                            'errorCode' => 'invalid_value',
                            'message' => ConfigboxUserHelper::getUserFieldMessage($fieldName, 'invalid_value'),
                        ];
                    }
                    break;

                    // NB: the old dead 'county'/'billingcounty' arms are gone - the canonical field names have
                    // been shipping_county_id/billing_county_id since 2.6.14, so they could never match (and
                    // they validated against countryIdExists on top).

                case 'shipping_state_id':
                    if ($value != 0 && ConfigboxCountryHelper::stateIdExists((int) $value, (int) $data->shipping_country_id) == false) {
                        $validationIssues[] = [
                            'fieldName' => $fieldName,
                            'errorCode' => 'invalid_value',
                            'message' => ConfigboxUserHelper::getUserFieldMessage($fieldName, 'invalid_value'),
                        ];
                    }
                    break;

                case 'billing_state_id':
                    if ($value != 0 && ConfigboxCountryHelper::stateIdExists((int) $value, (int) $data->billing_country_id) == false) {
                        $validationIssues[] = [
                            'fieldName' => $fieldName,
                            'errorCode' => 'invalid_value',
                            'message' => ConfigboxUserHelper::getUserFieldMessage($fieldName, 'invalid_value'),
                        ];
                    }
                    break;

                    // Refused when VIES says the ID is not valid, or it is not shaped as an ID of its country. VIES not
                    // answering refuses nothing: the ID is checked again when it matters (ConfigboxVatIdValidation).
                case 'vat_number':
                    if (ConfigboxUserHelper::checkVatIn($value, $data->billing_country_id) == false) {
                        $validationIssues[] = [
                            'fieldName' => $fieldName,
                            'errorCode' => 'invalid_value',
                            'message' => (ConfigboxUserHelper::$error !== '') ? ConfigboxUserHelper::$error : ConfigboxUserHelper::getUserFieldMessage($fieldName, 'invalid_value'),
                        ];
                    }
                    break;

            }

        }

        if (!defined('CONFIGBOX_IGNORE_DUPLICATE_EMAIL')) {
            // Get the user data
            $user = ConfigboxUserHelper::getUser($data->id, true, false);

            // If we deal with non-registered user, see if there is another account with that email address already.
            if (empty($user->platform_user_id) && ConfigboxPermissionHelper::canEditOrders() == false) {

                $db = KenedoPlatform::getDb();
                $query = '
				SELECT `id`
				FROM `#__cbx_users`
				WHERE `id` != '.intval($data->id)." AND `platform_user_id` != 0 AND `platform_user_id` IS NOT NULL AND `billing_email` = '".$db->getEscaped($data->billing_email)."'
				LIMIT 1";
                $db->setQuery($query);
                $id = $db->loadResult();

                if ($id) {
                    $validationIssues[] = [
                        'fieldName' => 'billing_email',
                        'errorCode' => 'account_exists',
                        'message' => KText::_('You already have an account with that email address. You can log in or recover your password above the address form.'),
                    ];
                }

            }
        }

        // Which website account the record belongs to. Data without the field leaves it as it is.
        if (property_exists($data, 'platform_user_id')) {
            $storedId = 0;
            if (!empty($data->id)) {
                $db = KenedoPlatform::getDb();
                $db->setPreparedQuery('SELECT `platform_user_id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => (int) $data->id]);
                $storedId = (int) $db->loadResult();
            }
            if (Cbx::get(AccountLinks::class)->mayChange($storedId, (int) $data->platform_user_id) === false) {
                $validationIssues[] = [
                    'fieldName' => 'platform_user_id',
                    'errorCode' => 'invalid_value',
                    'message' => KText::_('CUSTOMER_ACCOUNT_LINK_STAFF', 'Only a full administrator can link or unlink the website account of somebody who works in the back office.'),
                ];
            }
        }

        // Check if customer group exists
        $group = ConfigboxUserHelper::getGroupData($data->group_id);
        if (!$group) {
            $validationIssues[] = [
                'fieldName' => 'group_id',
                'errorCode' => 'invalid_value',
                'message' => KText::_('Selected customer group does not exist.'),
            ];
        }

        // The store's own fields of this form, each checked by its type. Data that does not have one is not asked for it.
        foreach ($this->getStoreProperties() as $fieldName => $property) {

            if (property_exists($data, $fieldName) === false || $this->isStorePropertyInForm($property, $context) === false) {
                continue;
            }

            try {
                $property->check($data);
            } catch (KenedoValidationException $e) {
                $isEmpty = in_array($data->$fieldName, [null, '', []], true);
                $validationIssues[] = [
                    'fieldName' => $fieldName,
                    'errorCode' => $isEmpty ? 'empty_field' : 'invalid_value',
                    'message' => $isEmpty ? $this->getStorePropertyMissingMessage($property) : $e->getMessage(),
                ];
            }

        }

        // Kept because it is a public model API that customization code may read.
        $this->setValidationIssues($validationIssues);

        if (count($validationIssues)) {

            // This model collected field-level issues long before the exceptions existed, and they map
            // straight onto what a KenedoValidationException carries - so the field survives all the
            // way to the response instead of being flattened into a list of sentences.
            $failure = null;

            foreach ($validationIssues as $valIssue) {

                $issue = $this->refuse($valIssue['fieldName'], (string) $valIssue['message']);

                if ($failure === null) {
                    $failure = $issue;
                } else {
                    $failure->absorb($issue);
                }

            }

            throw $failure;

        }

        return true;

    }

    /**
     * State, county and city list hang on the level above them. One that had no entries to offer is not missing, and
     * one below a level that is missing itself is not reported on top of it: "Choose the country." is all there is to
     * do at that point.
     *
     * @param string $fieldName
     * @param stdClass $data
     * @param stdClass[] $fieldDefinitions ConfigboxUserHelper::getUserFields()
     * @param string $keyRequired E.g. require_checkout
     * @return bool
     */
    protected function hasNothingToChoose($fieldName, $data, $fieldDefinitions, $keyRequired)
    {

        if (!preg_match('/^(billing|shipping)_(state_id|county_id|city_id)$/', $fieldName, $matches)) {
            return false;
        }

        $countryField = $matches[1].'_country_id';
        $countryId = intval($data->$countryField);
        $stateId = intval($data->{$matches[1].'_state_id'});
        $countyId = intval($data->{$matches[1].'_county_id'});

        // The city list belongs to a county. Without one the city is the text field's (billing_city), checked by itself.
        if ($matches[2] == 'city_id') {
            return ($countyId == 0 || ConfigboxCountryHelper::hasCities($countyId) == false);
        }

        if ($countryId == 0) {
            return (bool)$fieldDefinitions[$countryField]->$keyRequired;
        }

        if ($matches[2] == 'state_id') {
            return (ConfigboxCountryHelper::hasStates($countryId) == false);
        }

        // The county: without a state there are none to choose from
        if ($stateId == 0) {
            return (ConfigboxCountryHelper::hasStates($countryId) == false || $fieldDefinitions[$matches[1].'_state_id']->$keyRequired);
        }

        return (ConfigboxCountryHelper::hasCounties($stateId) == false);
    }

    /**
     * @param array<int, array{fieldName: string, errorCode: string, message: string|null}> $issues
     * @return void
     */
    public function setValidationIssues($issues)
    {
        $this->validationIssues = $issues;
    }

    /**
     * Returns more detailed infos about validation issues than getErrors
     * Sample:
     *
     * array(
     *  array(
     * 	 'fieldName' => '',
     *   'errorCode' => '',
     *   'message' => '',
     *  ),
     * )
     *
     * @return array<int, array{fieldName: string, errorCode: string, message: string|null}>
     */
    public function getValidationIssues()
    {
        return $this->validationIssues;
    }

    /**
     * Makes the customer's account on the platform and sends the welcome mail.
     *
     * @param int|string $customerId
     * @return bool Always true
     * @throws KenedoSystemException When the platform made no account
     */
    public function registerPlatformUser($customerId)
    {

        $customerId = (int) $customerId;

        ConfigboxUserHelper::resetUserCache($customerId);
        /** @var ConfigboxUserData $customer Without a record it is an empty one, never null */
        $customer = ConfigboxUserHelper::getUser($customerId);

        // Add a platform user account
        /** @var stdClass|false $registrationData */
        $registrationData = ConfigboxUserHelper::registerPlatformUser($customer);

        // Abort if registration failed
        if (!$registrationData) {
            throw KenedoSystemException::logged('Could not register platform user. Configbox User id is "'.$customer->id.'". Error message is "'.ConfigboxUserHelper::getError().'". Provided user data was '.var_export($customer, true).'.');
        }

        // Log for debugging
        KLog::log('Registered platform user account for Configbox user id "'.$customer->id.'". Platform user id is "'.(int)$registrationData->platformUserId.'"', 'debug');

        // Set the platform user id (the id gets stored in the registerPlatformUser method
        $customer->platform_user_id = $registrationData->platformUserId;

        // Store the platform user id
        $db = KenedoPlatform::getDb();
        $query = 'UPDATE `'.$this->getTableName().'` SET `platform_user_id` = '.intval($customer->platform_user_id).' WHERE `id` = '.intval($customer->id);
        $db->setQuery($query);
        $updateSuccess = $db->query();

        // Abort if that update failed somehow
        if ($updateSuccess == false) {
            throw KenedoSystemException::logged('Could not update the platform id of Configbox user with id "'.$customer->id.'". Error message is "'.$db->getErrorMsg().'".');
        }

        ConfigboxUserHelper::resetUserCache($customerId);

        // Send the registration shipping_email
        $sendSuccess = ConfigboxUserHelper::sendRegistrationEmail($customer, $registrationData->passwordClear);

        // Alert the user that he may not have gotten the registration shipping_email
        // Deliberately NOT fatal and deliberately not thrown: the account exists and works, only the
        // welcome mail did not arrive, and aborting the registration over it would be worse than the
        // problem. It is logged so an operator can notice a broken mailer.
        if ($sendSuccess == false) {
            KLog::log('Could not send the registration shipping_email to ConfigBox user id "'.$customer->id.'". The account itself was created correctly.', 'warning');
        }

        KenedoObserver::triggerEvent('onCustomerRegistration', [$customer]);

        return true;

    }

    /**
     * The country of a phone number where its own address says none (property type `phone`, `countryFinder`).
     *
     * @param stdClass $record
     * @return string ISO code, '' when none is known
     */
    public static function findPhoneCountry($record)
    {
        // The other address as it is being saved, before what is stored
        foreach (['billing_country_id', 'shipping_country_id'] as $field) {
            if (!empty($record->{$field})) {
                return (string) ConfigboxCountryHelper::getCountry2Code((int) $record->{$field});
            }
        }
        return empty($record->id) ? '' : ConfigboxPhoneHelper::getUserCountryCode($record->id);
    }

}
