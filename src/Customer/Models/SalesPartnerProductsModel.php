<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use Commerce2CommissionService;
use ConfigboxApiTokenHelper;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerceHelper;
use ConfigboxRecordSalesPartnerProduct;
use ConfigboxWriteSalesPartnerProduct;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel as ConfigboxModelSalesPartnerProducts;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function sprintf;
use function trim;

/**
 * ConfigboxModelSalesPartnerProducts — what ONE sales partner earns on ONE product, where that differs
 * from everybody else.
 *
 * The most specific of the five places a commission or overage percentage can be set (this row, the
 * product for the partner's customer group, the product, the partner, the store - see
 * Commerce2CommissionService::resolveRates()). Either percentage
 * may be left empty: the row then only overrides the other one.
 *
 * @see Commerce2CommissionService
 *
 * @method ConfigboxRecordSalesPartnerProduct|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordSalesPartnerProduct[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteSalesPartnerProduct getDataFromRequest()
 */
#[LegacyName('ConfigboxModelSalesPartnerProducts')]
class SalesPartnerProductsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'salespartnerproducts';

    public function getEntityName()
    {
        return 'sales-partner-product';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_CUSTOMERS;
    }

    public function getTableName()
    {
        return '#__cbx_sales_partner_product';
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
            'invisible' => true,
            'positionForm' => 200,
            'apiTitle' => 'Sales partner',
            'apiDescription' => 'The sales partner these percentages are for.',
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id',
            'label' => KText::_('Product'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getRecords',
            'defaultlabel' => KText::_('COMMERCE2_PARTNER_SELECT_PRODUCT', 'Select a product'),
            'required' => 1,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'salespartnerproducts',
            'positionForm' => 300,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product these percentages are for. One row per partner and product.',
        ];

        $propDefs['commission_percent'] = [
            'name' => 'commission_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_PRODUCT_TOOLTIP_COMMISSION', 'What this company earns on this product, as a share of its net value. Leave empty to keep what the product or the company says.'),
            'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
            'positionList' => 30,
            'positionForm' => 400,
            'apiTitle' => 'Commission',
            'apiDescription' => 'This partner\'s commission on this product, as a percentage. Empty = no override.',
        ];

        $propDefs['overage_percent'] = [
            'name' => 'overage_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_OVERAGE', 'Share of the overage'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_PRODUCT_TOOLTIP_OVERAGE', 'The share this company keeps of what it sells this product for above your price. Leave empty to keep what the product or the company says.'),
            'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
            'positionList' => 40,
            'positionForm' => 500,
            'apiTitle' => 'Overage share',
            'apiDescription' => 'This partner\'s share of the overage on this product, as a percentage. Empty = no override.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Created at', 'apiDescription' => 'When the record was created (UTC).',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Updated at', 'apiDescription' => 'When the record was last changed (UTC).',
        ];

        // While empty, the level below applies - the form says which (ConfigboxInheritedValues::partnerRate()).
        foreach (['commission_percent' => 'commission', 'overage_percent' => 'overage'] as $name => $rate) {
            $propDefs[$name]['inheritedValue'] = ['ConfigboxInheritedValues', 'partnerRate'];
            $propDefs[$name]['inheritLevel'] = 'partner_product';
            $propDefs[$name]['inheritRate'] = $rate;
        }

        // What the store does not let its regional sales managers change shows as text, with a hint.
        ConfigboxCommerce2ManagerScope::lockPropertyDefinitions($this->getTableName(), $propDefs);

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

        foreach (['commission_percent', 'overage_percent'] as $field) {
            if (isset($data->$field) && trim((string) $data->$field) === '') {
                $data->$field = null;
            }
        }

        return parent::prepareForStorage($data);
    }

    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);

        // Territories and product rates are a sales partner's - a direct customer has neither.
        if (!empty($data->sales_partner_id)) {
            $company = ConfigboxCommerce2Company::getCompany((int) $data->sales_partner_id);
            if ($company && $company->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
                throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_COMPANY_NOT_A_PARTNER', '%s is a direct customer, not a sales partner. Change its type first.'), $company->company_name));
            }
        }

        if (!empty($data->sales_partner_id) && !empty($data->product_id)) {

            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `id` FROM `#__cbx_sales_partner_product` WHERE `sales_partner_id` = '.(int) $data->sales_partner_id
                .' AND `product_id` = '.(int) $data->product_id.' AND `id` != '.(int) (isset($data->id) ? $data->id : 0));

            if ($db->loadResult()) {
                throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_PRODUCT_DUPLICATE', 'This company already has percentages of its own for that product. Change that row instead.'));
            }

        }

        return true;
    }

}
