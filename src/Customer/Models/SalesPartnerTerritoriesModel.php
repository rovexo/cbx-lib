<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxApiTokenHelper;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2Territory;
use ConfigboxCommerceHelper;
use ConfigboxRecordSalesPartnerTerritory;
use ConfigboxWriteSalesPartnerTerritory;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel as ConfigboxModelSalesPartnerTerritories;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function sprintf;

/**
 * ConfigboxModelSalesPartnerTerritories — one territory of one sales partner: a country, or a state /
 * province of it.
 *
 * `region_code` is the ISO 3166-2 code of the state or province (`AT-4`, `US-CA`), or '' for the
 * whole country. What territories mean, when two of them overlap and why an overlap is allowed:
 * ConfigboxCommerce2Territory.
 *
 * @see ConfigboxCommerce2Territory
 *
 * @method ConfigboxRecordSalesPartnerTerritory|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordSalesPartnerTerritory[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteSalesPartnerTerritory getDataFromRequest()
 */
#[LegacyName('ConfigboxModelSalesPartnerTerritories')]
class SalesPartnerTerritoriesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'salespartnerterritories';

    public function getEntityName()
    {
        return 'sales-partner-territory';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_CUSTOMERS;
    }

    public function getTableName()
    {
        return '#__cbx_sales_partner_territory';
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
            'positionList' => 10, 'positionForm' => 100,
        ];

        $propDefs['sales_partner_id'] = [
            'name' => 'sales_partner_id',
            'label' => KText::_('COMMERCE2_TITLE_SALES_PARTNER', 'Sales partner'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'company_name',
            'modelClass' => 'ConfigboxModelCompany',
            'modelMethod' => 'getRecords',
            'defaultlabel' => KText::_('COMMERCE2_PARTNER_SELECT', 'Select a sales partner'),
            'required' => 1,
            'positionList' => 20,
            'positionForm' => 200,
            'apiTitle' => 'Sales partner',
            'apiDescription' => 'The sales partner the territory is assigned to.',
        ];

        $propDefs['country_code'] = [
            'name' => 'country_code', 'dataType' => 'char(2)',
            'label' => KText::_('COMMERCE2_PARTNER_FIELD_COUNTRY_NAME', 'Country'),
            'tooltip' => KText::_('COMMERCE2_TERRITORY_TOOLTIP_COUNTRY', 'The country, as its two-letter code - AT, DE, US.'),
            'type' => 'string', 'default' => '', 'required' => 1,
            'positionList' => 30, 'canSortBy' => true,
            'makeEditLink' => true, 'component' => 'com_configbox', 'controller' => 'salespartnerterritories',
            'positionForm' => 300,
            'apiTitle' => 'Country',
            'apiDescription' => 'The country of the territory, as an ISO 3166-1 alpha-2 code (AT, DE, US).',
        ];

        $propDefs['region_code'] = [
            'name' => 'region_code', 'dataType' => 'varchar(12)',
            'label' => KText::_('COMMERCE2_TERRITORY_LABEL_REGION', 'State or province'),
            'tooltip' => KText::_('COMMERCE2_TERRITORY_TOOLTIP_REGION', 'Leave empty for the whole country. For a single state or province, its code - AT-4 for Upper Austria, US-CA for California.'),
            'type' => 'string', 'default' => '', 'required' => 0,
            'positionList' => 40,
            'positionForm' => 400,
            'apiTitle' => 'Region',
            'apiDescription' => 'The state or province, as an ISO 3166-2 code (AT-4, US-CA). Empty = the whole country.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Created at', 'apiDescription' => 'When the record was created (UTC).',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Updated at', 'apiDescription' => 'When the record was last changed (UTC).',
        ];

        return $propDefs;
    }

    public function getListingTasks()
    {
        return [
            ['title' => KText::_('Add'), 'task' => 'add', 'primary' => true],
            ['title' => KText::_('Remove'), 'task' => 'remove'],
        ];
    }

    public function prepareForStorage($data)
    {

        ConfigboxCommerceHelper::stampTimestamps($data);

        try {
            list($data->country_code, $data->region_code) = ConfigboxCommerce2Territory::normalize(
                isset($data->country_code) ? $data->country_code : '',
                isset($data->region_code) ? $data->region_code : ''
            );
        } catch (Exception $e) {
            // validateData() says what is wrong; nothing is stored in that case.
        }

        return parent::prepareForStorage($data);
    }

    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);

        try {
            list($countryCode, $regionCode) = ConfigboxCommerce2Territory::normalize(
                isset($data->country_code) ? $data->country_code : '',
                isset($data->region_code) ? $data->region_code : ''
            );
        } catch (Exception $e) {
            throw new KenedoValidationException($e->getMessage());
        }

        // Territories and product rates are a sales partner's - a direct customer has neither.
        if (!empty($data->sales_partner_id)) {
            $company = ConfigboxCommerce2Company::getCompany((int) $data->sales_partner_id);
            if ($company && $company->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
                throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_COMPANY_NOT_A_PARTNER', '%s is a direct customer, not a sales partner. Change its type first.'), $company->company_name));
            }
        }

        if (!empty($data->sales_partner_id)) {

            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery(
                'SELECT `id` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = :partner AND `country_code` = :country AND `region_code` = :region AND `id` != :id',
                ['partner' => (int) $data->sales_partner_id, 'country' => $countryCode, 'region' => $regionCode, 'id' => (int) (isset($data->id) ? $data->id : 0)]
            );

            if ($db->loadResult()) {
                throw new KenedoValidationException(KText::_('COMMERCE2_TERRITORY_DUPLICATE', 'This sales partner already has that territory.'));
            }
        }

        return true;
    }

}
