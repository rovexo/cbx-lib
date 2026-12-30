<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Models;

use ConfigboxTaxExemption;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function implode;
use function sprintf;
use function strpos;
use function strtoupper;
use function substr;
use function trim;

/**
 * A customer's or a customer group's tax exemption (ConfigboxTaxExemption): the certificate, where and for which
 * taxes it counts, and how long. Set by the store only - in the customer's and the customer group's record, and
 * under Customers - Tax exemptions.
 *
 * A store adds fields of its own with model_property_customization/taxexemptions.php, like for any model.
 */
#[LegacyName('ConfigboxModelTaxExemptions')]
class TaxExemptionsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'taxexemptions';

    public function getEntityName()
    {
        return 'tax-exemption';
    }

    public function getTableName()
    {
        return '#__cbx_tax_exemption';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * The countries for "Applies in": ISO code => "Name (code)", by name.
     *
     * @return string[]
     */
    public static function getCountryCodeChoices()
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery("SELECT `country_2_code`, `country_name` FROM `#__cbx_countries` WHERE `published` = 1 AND `country_2_code` <> '' ORDER BY `country_name`");
        $choices = [];
        foreach ((array) $db->loadObjectList() as $row) {
            $choices[strtoupper($row->country_2_code)] = $row->country_name.' ('.strtoupper($row->country_2_code).')';
        }
        return $choices;
    }

    /**
     * The states and provinces that have an ISO code (US-TX, CA-ON): code => "Name (code)", by country and name.
     *
     * @return string[]
     */
    public static function getStateCodeChoices()
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery("SELECT `iso_code`, `name` FROM `#__cbx_states` WHERE `iso_code` <> '' ORDER BY `iso_code`");
        $choices = [];
        foreach ((array) $db->loadObjectList() as $row) {
            $choices[strtoupper($row->iso_code)] = $row->name.' ('.strtoupper($row->iso_code).')';
        }
        return $choices;
    }

    /**
     * The list's first column: the customer's e-mail, or "Group: <title>" for a group's exemption.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getListWho($record)
    {
        if (!empty($record->customer_id)) {
            $email = (string) ($record->customer_email ?? ($record->customer_id_display_value ?? ''));
            return hsc($email !== '' ? $email : '#'.(int) $record->customer_id);
        }
        if (!empty($record->group_id)) {
            $title = (string) ($record->group_id_display_value ?? '');
            if ($title === '') {
                $db = KenedoPlatform::getDb();
                $db->setPreparedQuery('SELECT `title` FROM `#__cbx_groups` WHERE `id` = :id', ['id' => (int) $record->group_id]);
                $title = (string) $db->loadResult();
            }
            return hsc(sprintf(KText::_('TAX_EXEMPTION_LIST_GROUP', 'Group: %s'), $title));
        }
        return '';
    }

    /**
     * The certificate number, with the state or province that issued it beside it.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getListCertificate($record)
    {
        $html = hsc((string) ($record->certificate_number ?? ''));
        $region = trim((string) ($record->issuing_region ?? ''));
        if ($region !== '') {
            $html .= ' <span class="cb-tax-exemption-region text-body-secondary">· '.hsc($region).'</span>';
        }
        return $html;
    }

    /**
     * "Valid until" as the reader's locale writes the day; empty for no end.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getListExpiry($record)
    {
        $value = (string) ($record->expires_on ?? '');
        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }
        return hsc(KenedoTimeHelper::getFormattedOnly(substr($value, 0, 10), 'date'));
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] =  [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['who_start'] = [
            'name' => 'who_start',
            'type' => 'groupstart',
            'title' => KText::_('TAX_EXEMPTION_GROUP_WHO', 'Who is exempt'),
            'toggle' => false,
            'defaultState' => 'opened',
            'positionForm' => 150,
        ];

        $propDefs['customer_id'] =  [
            'name' => 'customer_id', 'nullable' => true,
            'label' => KText::_('TAX_EXEMPTION_CUSTOMER', 'Customer'),
            'tooltip' => KText::_('TAX_EXEMPTION_CUSTOMER_TOOLTIP', 'The customer the exemption belongs to. Choose either a customer or a customer group.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'billing_email',
            'joinAdditionalProps' => [
                ['propertyName' => 'billing_email', 'selectAliasOverride' => 'customer_email'],
                ['propertyName' => 'billing_company_name', 'selectAliasOverride' => 'customer_company'],
            ],
            'defaultlabel' => KText::_('TAX_EXEMPTION_NO_CUSTOMER', 'No customer - for a group'),
            'modelClass' => 'ConfigboxModelCustomers',
            'modelMethod' => 'getRecords',
            'pickerSearch' => ['fields' => ['billing_email', 'billing_company_name', 'billing_last_name'], 'threshold' => 200, 'limit' => 50],
            'required' => 0,
            // One column for who is exempt - the customer, or the group (the group has its filter above the list)
            'labelList' => KText::_('TAX_EXEMPTION_LIST_WHO', 'Customer or group'),
            'listValue' => [__CLASS__, 'getListWho'],
            'positionList' => 20,
            'canSortBy' => true,
            'positionForm' => 200,
            'apiTitle' => 'Customer',
            'apiDescription' => 'The customer (customer id) the exemption belongs to; null for an exemption of a customer group.',
        ];

        $propDefs['group_id'] =  [
            'name' => 'group_id', 'nullable' => true,
            'label' => KText::_('TAX_EXEMPTION_GROUP', 'Customer group'),
            'tooltip' => KText::_('TAX_EXEMPTION_GROUP_TOOLTIP', 'Every customer of the group is exempt - unless they have an exemption of their own, which comes first.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('TAX_EXEMPTION_NO_GROUP', 'No group - for one customer'),
            'modelClass' => 'ConfigboxModelCustomerGroups',
            'modelMethod' => 'getRecords',
            'required' => 0,
            // Not a column of its own: the list's first column names the group (getListWho), so the list fits its card
            'addDropdownFilter' => true,
            'positionForm' => 300,
            'apiTitle' => 'Customer group',
            'apiDescription' => 'The customer group whose customers are exempt; null for an exemption of one customer.',
        ];

        $propDefs['who_end'] = [
            'name' => 'who_end',
            'type' => 'groupend',
            'positionForm' => 350,
        ];

        $propDefs['certificate_start'] = [
            'name' => 'certificate_start',
            'type' => 'groupstart',
            'title' => KText::_('TAX_EXEMPTION_GROUP_CERTIFICATE', 'Certificate'),
            'toggle' => false,
            'defaultState' => 'opened',
            'positionForm' => 400,
        ];

        $propDefs['certificate_number'] =  [
            'name' => 'certificate_number',
            'label' => KText::_('TAX_EXEMPTION_CERTIFICATE', 'Certificate number'),
            'tooltip' => KText::_('TAX_EXEMPTION_CERTIFICATE_TOOLTIP', 'Printed on quotes, orders and invoices of the customer, as the reason why no tax is charged.'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 40,
            'canSortBy' => true,
            'makeEditLink' => true,
            'addSearchBox' => true,
            'listValue' => [__CLASS__, 'getListCertificate'],
            'component' => 'com_configbox',
            'controller' => 'admintaxexemptions',
            'positionForm' => 500,
            'apiTitle' => 'Certificate number',
            'apiDescription' => 'The number of the exemption certificate; documents print it.',
        ];

        $propDefs['exemption_type'] =  [
            'name' => 'exemption_type',
            'label' => KText::_('TAX_EXEMPTION_TYPE', 'Kind of exemption'),
            'type' => 'dropdown',
            'choices' => ConfigboxTaxExemption::getTypeChoices(),
            'default' => 'resale',
            'required' => 1,
            'positionList' => 50,
            'addDropdownFilter' => true,
            'positionForm' => 600,
            'apiTitle' => 'Kind',
            'apiDescription' => 'Why the customer is exempt: `resale`, `government`, `nonprofit`, `diplomatic`, `manufacturing`, `agricultural`, `other` - or a kind a store adds (event onConfigboxGetTaxExemptionTypes).',
        ];

        $propDefs['reason'] =  [
            'readNullable' => true,
            'name' => 'reason',
            'label' => KText::_('TAX_EXEMPTION_REASON', 'Reason'),
            'tooltip' => KText::_('TAX_EXEMPTION_REASON_TOOLTIP', 'The exemption\'s legal reason in your own words, if you want it on record.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 700,
            'apiTitle' => 'Reason',
            'apiDescription' => 'The legal reason, free text.',
        ];

        $propDefs['issuing_region'] =  [
            'readNullable' => true,
            'name' => 'issuing_region',
            'label' => KText::_('TAX_EXEMPTION_ISSUED_BY', 'Issued by (state or province)'),
            'tooltip' => KText::_('TAX_EXEMPTION_ISSUED_BY_TOOLTIP', 'Who issued the certificate, e.g. Texas or British Columbia. Printed beside the number.'),
            'type' => 'string',
            'required' => 0,
            // Shown beside the certificate number in the list (getListCertificate)
            'positionForm' => 800,
            'apiTitle' => 'Issued by',
            'apiDescription' => 'The state or province (or authority) that issued the certificate.',
        ];

        $propDefs['certificate_end'] = [
            'name' => 'certificate_end',
            'type' => 'groupend',
            'positionForm' => 850,
        ];

        $propDefs['scope_start'] = [
            'name' => 'scope_start',
            'type' => 'groupstart',
            'title' => KText::_('TAX_EXEMPTION_GROUP_SCOPE', 'Where and when it counts'),
            'toggle' => false,
            'defaultState' => 'opened',
            'positionForm' => 900,
        ];

        $propDefs['scope_taxes'] =  [
            'name' => 'scope_taxes',
            'label' => KText::_('TAX_EXEMPTION_SCOPE', 'Exempt from'),
            'tooltip' => KText::_('TAX_EXEMPTION_SCOPE_TOOLTIP', 'All taxes, or only the second tax of a place - a reseller in British Columbia, say, pays the GST but no PST.'),
            'type' => 'dropdown',
            'choices' => ConfigboxTaxExemption::getScopeChoices(),
            'default' => 'all',
            'required' => 1,
            'positionList' => 70,
            'positionForm' => 1000,
            'apiTitle' => 'Exempt from',
            'apiDescription' => '`all` - no tax at all; `secondary` - only the second tax of a rate (PST, QST ...), the first is charged.',
        ];

        $propDefs['scope_countries'] =  [
            'readNullable' => true,
            'name' => 'scope_countries',
            'label' => KText::_('TAX_EXEMPTION_APPLIES_IN', 'Applies in'),
            'tooltip' => KText::_('TAX_EXEMPTION_APPLIES_IN_TOOLTIP', 'The countries whose deliveries the exemption covers. Leave empty for everywhere.'),
            'type' => 'codelist',
            'choices' => [__CLASS__, 'getCountryCodeChoices'],
            'emptyText' => KText::_('TAX_EXEMPTION_APPLIES_EVERYWHERE', 'Everywhere'),
            // The board's two hints under the fields, shown and not only behind the tooltip
            'helpText' => KText::_('TAX_EXEMPTION_APPLIES_IN_HELP', 'Leave empty for everywhere.'),
            'required' => 0,
            'positionForm' => 1100,
            'apiTitle' => 'Countries',
            'apiDescription' => 'ISO country codes, comma-separated, of the deliveries it covers; empty for all.',
        ];

        $propDefs['scope_states'] =  [
            'readNullable' => true,
            'name' => 'scope_states',
            'label' => KText::_('TAX_EXEMPTION_ONLY_IN_STATES', 'Only in these states or provinces'),
            'tooltip' => KText::_('TAX_EXEMPTION_ONLY_IN_STATES_TOOLTIP', 'Leave empty for every state or province of the countries above.'),
            'type' => 'codelist',
            'choices' => [__CLASS__, 'getStateCodeChoices'],
            'emptyText' => KText::_('TAX_EXEMPTION_APPLIES_ALL_STATES', 'All states and provinces'),
            'required' => 0,
            'positionForm' => 1200,
            'apiTitle' => 'States or provinces',
            'apiDescription' => 'ISO 3166-2 subdivision codes, comma-separated (US-TX, CA-BC); empty for every state of the countries.',
        ];

        $propDefs['valid_from'] =  [
            'name' => 'valid_from', 'dataType' => 'date',
            'label' => KText::_('TAX_EXEMPTION_VALID_FROM', 'Valid from'),
            'type' => 'datetime',
            'required' => 0,
            'positionForm' => 1300,
            'apiTitle' => 'Valid from',
            'apiDescription' => 'The first day (Y-m-d) it counts; null for no start.',
        ];

        $propDefs['expires_on'] =  [
            'name' => 'expires_on', 'dataType' => 'date',
            'label' => KText::_('TAX_EXEMPTION_VALID_UNTIL', 'Valid until'),
            'tooltip' => KText::_('TAX_EXEMPTION_VALID_UNTIL_TOOLTIP', 'The last day it counts. After this date tax is charged again; the dashboard warns 30 days before.'),
            'type' => 'datetime',
            'listValue' => [__CLASS__, 'getListExpiry'],
            'helpText' => KText::_('TAX_EXEMPTION_VALID_UNTIL_HELP', 'After this date tax is charged again.'),
            'required' => 0,
            'positionList' => 80,
            'canSortBy' => true,
            'positionForm' => 1400,
            'apiTitle' => 'Expires on',
            'apiDescription' => 'The last day (Y-m-d) it counts; null for no end.',
        ];

        $propDefs['published'] =  [
            'name' => 'published',
            'label' => KText::_('TAX_EXEMPTION_ACTIVE', 'Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 90,
            'positionForm' => 1500,
            'apiTitle' => 'Active',
            'apiDescription' => 'Whether the exemption counts at all.',
        ];

        $propDefs['note'] =  [
            'readNullable' => true,
            'name' => 'note',
            'label' => KText::_('TAX_EXEMPTION_INTERNAL_NOTE', 'Internal note'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1600,
            'apiTitle' => 'Internal note',
            'apiDescription' => 'For the store only; never printed.',
        ];

        $propDefs['scope_end'] = [
            'name' => 'scope_end',
            'type' => 'groupend',
            'positionForm' => 1700,
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 1800,
            'apiTitle' => 'Created', 'apiDescription' => 'When the exemption was entered (UTC).',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 1900,
            'apiTitle' => 'Changed', 'apiDescription' => 'When it was last changed (UTC).',
        ];

        return $propDefs;
    }

    public function validateData($data, $context = '')
    {

        $customer = !empty($data->customer_id);
        $group = !empty($data->group_id);
        if ($customer === $group) {
            throw $this->refuse('customer_id', KText::_('TAX_EXEMPTION_CUSTOMER_OR_GROUP', 'Choose either a customer or a customer group.'));
        }

        foreach (['scope_countries', 'scope_states'] as $field) {
            if (isset($data->$field)) {
                $list = implode(',', ConfigboxTaxExemption::codeList($data->$field));
                $data->$field = ($list === '') ? null : $list;
            }
        }

        if (!empty($data->valid_from) && !empty($data->expires_on) && substr($data->expires_on, 0, 10) < substr($data->valid_from, 0, 10)) {
            throw $this->refuse('expires_on', KText::_('TAX_EXEMPTION_EXPIRES_BEFORE_START', 'The exemption cannot expire before it starts.'));
        }

        return parent::validateData($data, $context);
    }

    public function store($data)
    {
        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        if (empty($data->id)) {
            $data->created_at = $now;
        }
        $data->updated_at = $now;
        $response = parent::store($data);
        ConfigboxTaxExemption::forget();
        return $response;
    }

    public function delete($ids)
    {
        $response = parent::delete($ids);
        ConfigboxTaxExemption::forget();
        return $response;
    }

}
