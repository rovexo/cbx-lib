<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use CbSettings;
use ConfigboxCurrencyHelper;
use ConfigboxRecordShippingMethod;
use ConfigboxWriteShippingMethod;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordShippingMethod|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordShippingMethod[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteShippingMethod getDataFromRequest()
 */
#[LegacyName('ConfigboxModelShippingMethods')]
class ShippingMethodsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'shippingmethods';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'shipping-method';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_shipping_methods';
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
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 45,
            'required' => 1,
            'positionList' => 30,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminshippingmethods',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'The delivery option as customers read it at checkout.',
        ];

        $propDefs['shipper_id'] = [
            'name' => 'shipper_id', 'nullable' => false,
            'label' => KText::_('Shipper'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Shipper'),

            'modelClass' => 'ConfigboxModelShippers',
            'modelMethod' => 'getRecords',

            'joinAdditionalProps' => [
                ['propertyName' => 'title', 	'selectAliasOverride' => 'shipper_title'],
            ],

            'required' => 1,
            'filterparents' => 1,
            'addDropdownFilter' => true,
            'parent' => 1,
            'positionList' => 40,
            'listCellWidth' => '120px',
            'positionForm' => 300,
            'apiTitle' => 'Carrier',
            'apiDescription' => 'The carrier providing this option.',
        ];

        $propDefs['zone_id'] = [
            'name' => 'zone_id', 'nullable' => false,
            'label' => KText::_('Zone'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'label',
            'defaultlabel' => KText::_('Select Zone'),

            'modelClass' => 'ConfigboxModelZones',
            'modelMethod' => 'getRecords',

            'joinAdditionalProps' => [
                ['propertyName' => 'label', 	'selectAliasOverride' => 'zone_label'],
            ],

            'parent' => 1,
            'filterparents' => 1,
            'addDropdownFilter' => true,
            'required' => 1,
            'positionList' => 50,
            'listCellWidth' => '120px',
            'positionForm' => 400,
            'apiTitle' => 'Zone',
            'apiDescription' => 'Geographic zone this option is offered in. Others do not see it.',
        ];

        $propDefs['minweight'] = [
            'name' => 'minweight', 'dataType' => 'decimal(20,4) unsigned',
            'label' => KText::_('Minimum Weight'),
            'type' => 'number',
            'unit' => CbSettings::getInstance()->get('weightunits'),
            'required' => 1,
            'positionList' => 60,
            'listCellWidth' => '60px',
            'canSortBy' => true,
            'positionForm' => 500,
            'apiTitle' => 'Minimum weight',
            'apiDescription' => 'Lightest configuration this option is offered for.',
        ];

        $propDefs['maxweight'] = [
            'name' => 'maxweight', 'dataType' => 'decimal(20,4) unsigned',
            'label' => KText::_('Maximum Weight'),
            'type' => 'number',
            'unit' => CbSettings::getInstance()->get('weightunits'),
            'required' => 1,
            'positionList' => 70,
            'listCellWidth' => '60px',
            'canSortBy' => true,
            'positionForm' => 600,
            'apiTitle' => 'Maximum weight',
            'apiDescription' => 'Heaviest configuration this option is offered for.',
        ];

        $propDefs['deliverytime'] = [
            'name' => 'deliverytime', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
            'label' => KText::_('Delivery Time'),
            'type' => 'number',
            'required' => 0,
            'unit' => KText::_('Days'),
            'positionForm' => 700,
            'apiTitle' => 'Delivery time',
            'apiDescription' => 'Lead time shown to customers, as free text. Display only.',
        ];

        $propDefs['price'] = [
            'name' => 'price',
            'label' => KText::_('Price'),
            'type' => 'number', 'numberType' => 'money',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'required' => 0,
            'positionList' => 80,
            'listCellWidth' => '60px',
            'canSortBy' => true,
            'positionForm' => 800,
            'apiTitle' => 'Price',
            'apiDescription' => 'Charge for this option, before tax.',
        ];

        $propDefs['taxclass_id'] = [
            'name' => 'taxclass_id', 'nullable' => true,
            'label' => KText::_('Tax Class'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',

            'modelClass' => 'ConfigboxModelTaxClasses',
            'modelMethod' => 'getRecords',

            'tooltip' => KText::_('Choose a tax class that determines which tax rate will be used. In the order management you can override the tax rate of a tax rate for each country or state. This way you can have different tax rates for one product or service, depending on the delivery country.'),
            'required' => 0,
            'positionForm' => 900,
            'apiTitle' => 'Tax class',
            'apiDescription' => 'Tax class applied to the delivery charge.',
        ];

        // What the Commerce checkout's Delivery section says and does (Rovexo\CbxCore\Sales\Delivery)
        $propDefs['buyer_note'] = [
            'name' => 'buyer_note',
            'label' => KText::_('CBX_DELIVERY_METHOD_NOTE', 'Note for the buyer'),
            'tooltip' => KText::_('CBX_DELIVERY_METHOD_NOTE_HINT', 'One short line under the name of the method in the checkout.'),
            'type' => 'translatable',
            'langType' => 48,
            'required' => 0,
            'positionForm' => 920,
            'apiTitle' => 'Note for the buyer',
            'apiDescription' => 'One short line shown under the method\'s name in the Commerce checkout, per language.',
        ];
        $propDefs['is_pickup'] = [
            'name' => 'is_pickup',
            'label' => KText::_('CBX_DELIVERY_METHOD_PICKUP', 'This is a pick-up'),
            'tooltip' => KText::_('CBX_DELIVERY_METHOD_PICKUP_HINT', 'The buyer collects the order. The checkout shows the address and the opening note and never chooses this method for the buyer.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 940,
            'apiTitle' => 'Pick-up',
            'apiDescription' => 'Whether the buyer collects the order instead of having it delivered. A pick-up is never preselected in the checkout and is taxed for the store\'s country.',
        ];
        $propDefs['pickup_address'] = [
            'name' => 'pickup_address', 'dataType' => 'varchar(500)', 'nullable' => true,
            'label' => KText::_('CBX_DELIVERY_METHOD_PICKUP_ADDRESS', 'Pick-up address'),
            'type' => 'string',
            'required' => 0,
            'appliesWhen' => ['is_pickup' => '1'],
            'positionForm' => 960,
            'apiTitle' => 'Pick-up address',
            'apiDescription' => 'Where the buyer collects the order, in one line: name of the place, street, postal code, city, country.',
        ];
        $propDefs['pickup_note'] = [
            'name' => 'pickup_note',
            'label' => KText::_('CBX_DELIVERY_METHOD_PICKUP_NOTE', 'Opening note'),
            'tooltip' => KText::_('CBX_DELIVERY_METHOD_PICKUP_NOTE_HINT', 'When the order can be collected and what to bring.'),
            'type' => 'translatable',
            'langType' => 49,
            'required' => 0,
            'appliesWhen' => ['is_pickup' => '1'],
            'positionForm' => 980,
            'apiTitle' => 'Opening note',
            'apiDescription' => 'When and how the order can be collected at the pick-up address, per language.',
        ];
        $propDefs['external_id'] = [
            'name' => 'external_id', 'dataType' => 'varchar(100)',
            'label' => KText::_('External ID'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1000,
            'apiTitle' => 'External id',
            'apiDescription' => 'Identifier used by a fulfilment system for this option.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 100,
            'listCellWidth' => '60px',
            'canSortBy' => true,
            'positionForm' => 1100,
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 20,
            'positionForm' => 1200,
        ];

        return $propDefs;

    }
}
