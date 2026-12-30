<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\ListState;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAnswers;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierStates;

/**
 * The store's accounts with carriers: which module asks for prices, with which settings, and how the prices are sold.
 * The checkout reads them through Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts.
 *
 * A module's own fields are rows of the form named `carriersetting_<module>_<field>`; the property `settings` stores
 * them together, secrets encrypted.
 */
#[LegacyName('ConfigboxModelCarrierAccounts')]
class CarrierAccountsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'carrieraccounts';

    /** @return string */
    public function getEntityName()
    {
        return 'carrier-account';
    }

    /** @return string */
    public function getTableName()
    {
        return '#__cbx_carrier_accounts';
    }

    /** @return string */
    public function getTableKey()
    {
        return 'id';
    }

    /** @return array<string, array<string, mixed>> */
    public function getPropertyDefinitions()
    {
        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(200)', 'type' => 'string', 'required' => 1, 'maxLength' => 200,
            'label' => KText::_('Name'),
            'tooltip' => KText::_('CBX_CARRIER_ACCOUNT_TITLE_TIP', 'For you only. Buyers see the names of the carrier and the service.'),
            'positionList' => 20, 'canSortBy' => true, 'addSearchBox' => true, 'makeEditLink' => true,
            'component' => 'com_configbox', 'controller' => 'admincarrieraccounts',
            'positionForm' => 200,
            'apiTitle' => 'Title', 'apiDescription' => 'How the account is named in the back office. Buyers do not see it.',
        ];

        $modules = Cbx::get(CarrierModules::class);

        $propDefs['module_key'] = [
            'name' => 'module_key', 'dataType' => 'varchar(60)', 'type' => 'dropdown', 'required' => 1,
            'label' => KText::_('CBX_CARRIER', 'Carrier'),
            'choices' => $modules->getChoices(),
            'positionList' => 30, 'canSortBy' => true, 'positionForm' => 210,
            'apiTitle' => 'Carrier module',
            'apiDescription' => 'Which module asks for prices: `usps`, `canadapost`, `easypost`, `sendcloud`, or one the store added. The module\'s own settings are posted as `carriersetting_<module>_<field>`.',
        ];

        $states = Cbx::get(CarrierStates::class);
        $propDefs['prices_state'] = [
            'name' => 'prices_state', 'type' => 'liststate', 'label' => KText::_('CBX_CARRIER_LIST_PRICES', 'Prices'),
            'state' => static fn (object $record): ListState => $states->getOfPrices((new Row(\get_object_vars($record)))->int('id')),
            'positionList' => 40,
        ];
        $propDefs['tracking_state'] = [
            'name' => 'tracking_state', 'type' => 'liststate', 'label' => KText::_('CBX_CARRIER_LIST_TRACKING', 'Shipment status'),
            'state' => static fn (object $record): ListState => $states->getOfTracking((new Row(\get_object_vars($record)))->int('id')),
            'positionList' => 45,
        ];

        $propDefs['connection_start'] = [
            'name' => 'connection_start', 'type' => 'groupstart', 'title' => KText::_('CBX_CARRIER_GROUP_CONNECTION', 'Connection'), 'positionForm' => 300,
        ];

        $position = 301;
        foreach ($modules->getAll() as $key => $module) {
            foreach ($module->getConfigFields() as $declared) {
                $field = new Row($declared);
                $name = 'carriersetting_' . $key . '_' . $field->string('name');
                $propDefs[$name] = [
                    'name' => $name, 'type' => 'providersetting', 'settingsRegistry' => 'carriers',
                    'label' => $field->string('label'), 'tooltip' => $field->stringOrNull('tooltip'),
                    'required' => $field->bool('required') ? 1 : 0,
                    'settingType' => $field->string('type', 'text'), 'settingName' => $field->string('name'), 'providerKey' => $key,
                    'choices' => $field->raw('choices') ?? [], 'default' => $field->string('default'), 'helpText' => $field->string('helpText'),
                    'appliesWhen' => ['module_key' => $key], 'positionForm' => $position++,
                ];
            }
            $propDefs['carriersetting_' . $key . '_status'] = [
                'name' => 'carriersetting_' . $key . '_status', 'type' => 'providersetting', 'settingsRegistry' => 'carriers',
                'label' => '', 'hideAdminLabel' => 1, 'settingType' => 'status', 'settingName' => '_status', 'providerKey' => $key,
                'appliesWhen' => ['module_key' => $key], 'positionForm' => $position++,
            ];
        }

        $propDefs['settings'] = [
            'name' => 'settings', 'nullable' => true, 'dataType' => 'mediumtext', 'type' => 'partsourcesettings',
            'settingsRegistry' => 'carriers', 'label' => KText::_('Settings'), 'hideAdminLabel' => 1, 'required' => 0,
            // Passwords: accepted on writes, never returned by a read
            'apiSensitive' => true,
            'positionForm' => 899,
            'apiTitle' => 'Settings',
            'apiDescription' => 'The module\'s settings together. Write-only: post the fields as `carriersetting_<module>_<field>` instead.',
        ];

        $propDefs['is_test'] = [
            'name' => 'is_test', 'type' => 'boolean', 'default' => 0, 'required' => 0,
            'label' => KText::_('CBX_CARRIER_TEST', 'Test mode'),
            'tooltip' => KText::_('CBX_CARRIER_TEST_TIP', 'Asks the test system of the carrier. Buyers see its prices, which are not real. Use it only while you try the carrier out.'),
            'positionForm' => 900,
            'apiTitle' => 'Test mode', 'apiDescription' => 'Whether the carrier\'s test system is asked. Its prices are not real.',
        ];

        $propDefs['connection_end'] = ['name' => 'connection_end', 'type' => 'groupend', 'positionForm' => 910];

        $propDefs['is_active'] = [
            'name' => 'is_active', 'type' => 'boolean', 'default' => 1, 'required' => 0,
            'label' => KText::_('Active'),
            'tooltip' => KText::_('CBX_CARRIER_ACTIVE_TIP', 'The checkout and your quotes ask this carrier for prices.'),
            'positionList' => 50, 'listCellWidth' => '60px', 'positionForm' => 220,
            'apiTitle' => 'Active', 'apiDescription' => 'Whether the checkout and quotes ask this account for prices.',
        ];

        $propDefs['try_start'] = [
            'name' => 'try_start', 'type' => 'groupstart', 'title' => KText::_('CBX_CARRIER_GROUP_TRY', 'Try it'), 'positionForm' => 1050,
        ];

        $propDefs['services'] = [
            'name' => 'services', 'nullable' => true, 'dataType' => 'text', 'type' => 'string', 'required' => 0,
            'options' => 'USE_TEXTAREA', 'formTemplate' => 'carriertry', 'hideAdminLabel' => 1,
            'label' => KText::_('CBX_CARRIER_SERVICES', 'Services offered'),
            'tooltip' => KText::_('CBX_CARRIER_SERVICES_TIP', 'The codes of the services buyers can choose, one per line. Empty offers every service the carrier has a price for.'),
            'positionForm' => 1100,
            'apiTitle' => 'Services offered', 'apiDescription' => 'The carrier\'s service codes offered to buyers, one per line. Empty for all.',
        ];

        $propDefs['try_end'] = ['name' => 'try_end', 'type' => 'groupend', 'positionForm' => 1110];

        $propDefs['price_start'] = [
            'name' => 'price_start', 'type' => 'groupstart', 'title' => KText::_('CBX_CARRIER_GROUP_PRICE', 'Your price'), 'positionForm' => 1150,
        ];

        $propDefs['markup_percent'] = [
            'name' => 'markup_percent', 'dataType' => 'decimal(10,4)', 'type' => 'number', 'default' => 0, 'unit' => '%',
            'label' => KText::_('CBX_CARRIER_MARKUP_PERCENT', 'Markup in percent'),
            'tooltip' => KText::_('CBX_CARRIER_MARKUP_PERCENT_TIP', 'Added to the price of the carrier. A negative number is a discount.'),
            'positionForm' => 1200,
            'apiTitle' => 'Markup in percent', 'apiDescription' => 'Added to the carrier\'s price; negative for a discount.',
        ];

        $propDefs['markup_fixed'] = [
            'name' => 'markup_fixed', 'dataType' => 'decimal(20,4)', 'type' => 'number', 'default' => 0,
            'label' => KText::_('CBX_CARRIER_MARKUP_FIXED', 'Markup per order'),
            'tooltip' => KText::_('CBX_CARRIER_MARKUP_FIXED_TIP', 'Added once per order, in the base currency of the store and before tax.'),
            'positionForm' => 1300,
            'apiTitle' => 'Markup per order', 'apiDescription' => 'Added once per order after the percentage, net, in the store\'s base currency.',
        ];

        $propDefs['taxclass_id'] = [
            'name' => 'taxclass_id', 'nullable' => true, 'type' => 'join', 'required' => 0,
            'label' => KText::_('Tax Class'),
            'propNameKey' => 'id', 'propNameDisplay' => 'title', 'modelClass' => 'ConfigboxModelTaxClasses', 'modelMethod' => 'getRecords',
            'tooltip' => KText::_('CBX_CARRIER_TAX_CLASS_TIP', 'How the delivery is taxed. Without one the delivery carries no tax.'),
            'positionForm' => 1400,
            'apiTitle' => 'Tax class', 'apiDescription' => 'Tax class applied to the carrier\'s prices.',
        ];

        $propDefs['price_end'] = ['name' => 'price_end', 'type' => 'groupend', 'positionForm' => 1410];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int', 'type' => 'ordering', 'label' => KText::_('Ordering'),
            'canSortBy' => true, 'positionList' => 15, 'positionForm' => 1500,
            'apiTitle' => 'Ordering', 'apiDescription' => 'The place of the account among the others.',
        ];

        return $propDefs;
    }

    /**
     * @param int|string $id The API gives it as text
     * @param bool       $wasInsert
     *
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {
        Cbx::get(CarrierAnswers::class)->forget((int) $id);

        return parent::afterStore((int) $id, $wasInsert);
    }
}
