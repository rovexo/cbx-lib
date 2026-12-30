<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxQuoteTaxRates;
use ConfigboxRecordCounty;
use ConfigboxWriteCounty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordCounty|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordCounty[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCounty getDataFromRequest()
 */
#[LegacyName('ConfigboxModelCounties')]
class CountiesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'counties';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'county';
    }

    public function getTableName()
    {
        return '#__cbx_counties';
    }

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

        $propDefs['county_name'] = [
            'name' => 'county_name',
            'label' => KText::_('Name'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 20,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admincounties',
            'positionForm' => 300,
            'apiTitle' => 'Name',
            'apiDescription' => 'The county or district name.',
        ];

        $propDefs['state_id'] = [
            'name' => 'state_id', 'nullable' => false,
            'label' => KText::_('State'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Select State'),

            'modelClass' => 'ConfigboxModelStates',
            'modelMethod' => 'getRecords',

            'joinAdditionalProps' => [
                [
                    'propertyName' => 'name',
                    'selectAliasOverride' => 'name',
                    ],
            ],

            'groupby' => 'country_name',

            'required' => 1,
            'parent' => 1,
            'filterparents' => 1,
            'addDropdownFilter' => true,
            'positionList' => 40,
            'canSortBy' => true,
            'listCellWidth' => '100px',
            'positionForm' => 400,
            'apiTitle' => 'State',
            'apiDescription' => 'The state this county belongs to.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'positionList' => 100,
            'listCellWidth' => '50px',
            'default' => 1,
            'positionForm' => 500,
        ];

        $propDefs['general_end'] = [
            'name' => 'general_end',
            'type' => 'groupend',
            'positionForm' => 600,
        ];

        $propDefs['custom_start'] = [
            'name' => 'custom_start',
            'type' => 'groupstart',
            'title' => KText::_('Custom Fields'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 700,
        ];

        $propDefs['custom_1'] = [
            'name' => 'custom_1', 'dataType' => 'text',
            'label' => KText::_('Custom Field 1'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 800,
            'apiTitle' => 'Custom field 1',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_2'] = [
            'name' => 'custom_2', 'dataType' => 'text',
            'label' => KText::_('Custom Field 2'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 900,
            'apiTitle' => 'Custom field 2',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_3'] = [
            'name' => 'custom_3', 'dataType' => 'text',
            'label' => KText::_('Custom Field 3'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1000,
            'apiTitle' => 'Custom field 3',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_4'] = [
            'name' => 'custom_4', 'dataType' => 'text',
            'label' => KText::_('Custom Field 4'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1100,
            'apiTitle' => 'Custom field 4',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 15,
            'group' => 'state_id',
            'positionForm' => 1200,
        ];

        $propDefs['custom_end'] = [
            'name' => 'custom_end',
            'type' => 'groupend',
            'positionForm' => 1300,
        ];

        $propDefs['tax_start'] = [
            'name' => 'tax_start',
            'type' => 'groupstart',
            'title' => KText::_('County Tax'),
            'notes' => KText::_('TAX_RULE_MOST_SPECIFIC_NOTE', 'The most specific place wins: a city rate replaces the county, state and country rate for addresses in that city; it is not added. For US sales tax, enter the combined rate (state + county + city) on the most specific place.'),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 1400,
        ];

        $propDefs['tax_class_rates'] = [
            'name' => 'tax_class_rates',
            'type' => 'taxclassrates',
            'taxclasstype' => 'county',
            'label' => KText::_('TAX_RATES_PER_CLASS_LABEL', 'Tax rate per tax class'),
            'tooltip' => KText::_('TAX_RATE_TOOLTIP_COUNTY', 'Used for addresses in this county instead of the state and country rate, unless their city has a rate of its own. Enter the full rate that applies here.'),
            'apiTitle' => 'Tax rates',
            'apiDescription' => 'This county\'s own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the state\'s, the country\'s and the class\'s default rate for addresses in this county unless their city has a rate of its own: the most specific place wins, rates are never added - enter the combined rate.',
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
