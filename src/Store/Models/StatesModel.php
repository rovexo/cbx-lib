<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxQuoteTaxRates;
use ConfigboxRecordState;
use ConfigboxTimeZoneHelper;
use ConfigboxWriteState;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordState|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordState[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteState getDataFromRequest()
 */
#[LegacyName('ConfigboxModelStates')]
class StatesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'states';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'state';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_states';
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

        $propDefs['general_start'] = [
            'name' => 'general_start',
            'type' => 'groupstart',
            'title' => KText::_('General'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 100,
        ];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'positionForm' => 200,
        ];

        $propDefs['name'] = [
            'name' => 'name',
            'label' => KText::_('Name'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 20,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminstates',
            'positionForm' => 300,
            'apiTitle' => 'Name',
            'apiDescription' => 'The state or province name as shown to customers.',
        ];

        $propDefs['iso_code'] = [
            'name' => 'iso_code', 'dataType' => 'varchar(50)',
            'label' => KText::_('State code'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 30,
            'canSortBy' => true,
            'listCellWidth' => '50px',
            'positionForm' => 400,
            'apiTitle' => 'ISO code',
            'apiDescription' => 'ISO 3166-2 subdivision code, e.g. `US-CA`.',
        ];

        $propDefs['fips_number'] = [
            'name' => 'fips_number', 'dataType' => 'varchar(5)',
            'label' => KText::_('FIPS Number'),
            'tooltip' => KText::_('TOOLTIP_FIPS_NUMBER', 'The state\'s two-digit FIPS code. Only for states of the USA and provinces of Canada - with it, the shop can preselect a visitor\'s state from their location. Leave it empty for all other countries.'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 35,
            'canSortBy' => true,
            'listCellWidth' => '50px',
            'positionForm' => 500,
            'apiTitle' => 'FIPS code',
            'apiDescription' => 'Two-digit FIPS code of a US state or Canadian province: a visitor\'s state is preselected with it when visitor geolocation is on. Empty for all other countries.',
        ];

        $propDefs['country_id'] = [
            'name' => 'country_id', 'nullable' => true,
            'label' => KText::_('Country'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'country_name',
            'defaultlabel' => KText::_('Select Country'),

            'modelClass' => 'ConfigboxModelCountries',
            'modelMethod' => 'getRecords',

            'joinAdditionalProps' => [
                ['propertyName' => 'country_name', 	'selectAliasOverride' => 'country_name'],
            ],

            'required' => 1,
            'parent' => 1,
            'filterparents' => 1,
            'addDropdownFilter' => true,
            'positionList' => 40,
            'canSortBy' => true,
            'listCellWidth' => '100px',
            'positionForm' => 600,
            'apiTitle' => 'Country',
            'apiDescription' => 'The country this subdivision belongs to.',
        ];

        $propDefs['timezone'] = ConfigboxTimeZoneHelper::getPropertyDefinition(
            'timezone',
            KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'),
            KText::_('TIMEZONE_STATE_HINT', 'The time zone customers with an address in this state see times in, unless they chose one themselves. Leave empty to use the country\'s.'),
            KText::_('TIMEZONE_STATE_AUTOMATIC', 'Same as the country'),
            650,
            'Time zone',
            'IANA time zone name for customers whose address is in this state, unless they chose their own. Empty: the country\'s zone. Filled in for the states of countries with several zones (US, CA, AU, BR, MX, RU) when installed.'
        );

        $propDefs['custom_1'] = [
            'name' => 'custom_1', 'nullable' => true,
            'label' => KText::_('Custom Field 1'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 700,
            'apiTitle' => 'Custom field 1',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_2'] = [
            'name' => 'custom_2', 'nullable' => true,
            'label' => KText::_('Custom Field 2'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 800,
            'apiTitle' => 'Custom field 2',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_3'] = [
            'name' => 'custom_3', 'nullable' => true,
            'label' => KText::_('Custom Field 3'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 900,
            'apiTitle' => 'Custom field 3',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_4'] = [
            'name' => 'custom_4', 'nullable' => true,
            'label' => KText::_('Custom Field 4'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1000,
            'apiTitle' => 'Custom field 4',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 15,
            'group' => 'country_id',
            'positionForm' => 1100,
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'positionList' => 100,
            'listCellWidth' => '50px',
            'default' => 1,
            'positionForm' => 1200,
        ];

        $propDefs['general_end'] = [
            'name' => 'general_end',
            'type' => 'groupend',
            'positionForm' => 1300,
        ];

        $propDefs['tax_start'] = [
            'name' => 'tax_start',
            'type' => 'groupstart',
            'title' => KText::_('Tax Override'),
            'notes' => KText::_('TAX_RULE_MOST_SPECIFIC_NOTE', 'The most specific place wins: a city rate replaces the county, state and country rate for addresses in that city; it is not added. For US sales tax, enter the combined rate (state + county + city) on the most specific place.'),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 1400,
        ];

        $propDefs['tax_class_rates'] = [
            'name' => 'tax_class_rates',
            'type' => 'taxclassrates',
            'taxclasstype' => 'state',
            'label' => KText::_('TAX_RATES_PER_CLASS_LABEL', 'Tax rate per tax class'),
            'tooltip' => KText::_('TAX_RATE_TOOLTIP_STATE', 'Used for addresses in this state instead of the country rate and the tax class\'s default rate, unless their county or city has a rate of its own. Enter the full rate that applies here.'),
            'apiTitle' => 'Tax rates',
            'apiDescription' => 'This state\'s own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the country\'s and the class\'s default rate for addresses in this state unless their county or city has a rate of its own: the most specific place wins, rates are never added.',
            'positionForm' => 1500,
        ];

        $propDefs['tax_end'] = [
            'name' => 'tax_end',
            'type' => 'groupend',
            'positionForm' => 1600,
        ];

        return $propDefs;

    }

    /**
     * Open quotes follow a tax rate that changes here (ConfigboxQuoteTaxRates).
     * @inheritDoc
     */
    public function store($data)
    {
        return ConfigboxQuoteTaxRates::follow(function () use ($data) {
            return parent::store($data);
        });
    }

    /**
     * @inheritDoc
     */
    public function delete($ids)
    {
        return ConfigboxQuoteTaxRates::follow(function () use ($ids) {
            return parent::delete($ids);
        });
    }

}
