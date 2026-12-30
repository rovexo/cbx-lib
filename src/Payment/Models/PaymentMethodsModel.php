<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Models;

use ConfigboxCurrencyHelper;
use ConfigboxPaymentRegistry;
use ConfigboxPspHelper;
use ConfigboxRecordPaymentMethod;
use ConfigboxWritePaymentMethod;
use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_unshift;
use function str_replace;

/**
 * @method ConfigboxRecordPaymentMethod|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPaymentMethod[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePaymentMethod getDataFromRequest()
 */
#[LegacyName('ConfigboxModelPaymentMethods')]
class PaymentMethodsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'paymentmethods';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'payment-method';
    }

    public function getTableName()
    {
        return '#__cbx_payment_methods';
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
            'positionForm' => 1000,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 46,
            'required' => 1,
            'positionList' => 30,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminpaymentmethods',
            'canSortBy' => true,
            'positionForm' => 1100,
            'apiTitle' => 'Name',
            'apiDescription' => 'The payment option as customers read it at checkout.',
        ];

        $propDefs['connector_name'] = [
            'name' => 'connector_name',
            'label' => KText::_('PAYMENTS_LEGACY_CONNECTOR_LABEL'),
            'appliesWhen' => [
                'provider' => '',
            ],
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,
            'propNameKey' => 'value',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelPaymentMethods',
            'modelMethod' => 'getPspConnectors',
            'default' => '',
            'tooltip' => KText::_('Choose from one of the installed payment classes. After saving you will see additional specific settings at the bottom of the form.'),
            'required' => 0,
            'options' => '',
            'positionList' => 60,
            'canSortBy' => true,
            'listCellWidth' => '150px',
            'positionForm' => 1200,
        ];

        $propDefs['provider'] = [
            'name' => 'provider',
            'label' => KText::_('PAYMENTS_PROVIDER_LABEL'),
            'type' => 'dropdown',
            'choices' => $this->getNewProviderChoices(),
            'default' => '',
            'tooltip' => KText::_('PAYMENTS_PROVIDER_TOOLTIP'),
            'positionList' => 61,
            'positionForm' => 1150,
            'apiTitle' => 'Payment provider',
            'apiDescription' => 'Registry key of the new-style payment provider this method is bound to (the discovered providers, e.g. stripe or demopay), or empty for legacy connector methods. A method must not carry both a provider and a connector_name.',
        ];

        // Every provider's config fields as REAL properties (docs §15b): full row chrome, and
        // appliesWhen ties each set to the provider select, so switching providers shows the
        // right fields LIVE — no save-first. Layout storage: no columns, no API/schema presence;
        // the params property below stays the blob's one writer.
        $position = 1152;
        try {
            foreach (ConfigboxPaymentRegistry::getProviders() as $providerKey => $providerObj) {
                foreach ($providerObj->getConfigFields() as $field) {
                    // Info fields render too (as a note, no input) - they only skip STORAGE
                    // (ConfigboxProviderSettings::buildBlob leaves them out of the blob).
                    $propDefs['psetting_'.$providerKey.'_'.$field['name']] = [
                        'name' => 'psetting_'.$providerKey.'_'.$field['name'],
                        'type' => 'providersetting',
                        'label' => $field['label'],
                        'hideAdminLabel' => (($field['label'] ?? '') === '') ? 1 : 0,
                        // ADVISORY required: renders the marker, but never blocks a save - an admin
                        // may park a half-configured method (the status row says what is missing,
                        // and the checkout offering fail-closes on isConfigured). The property's
                        // check() is a no-op for exactly this reason.
                        'required' => !empty($field['required']) ? 1 : 0,
                        'tooltip' => isset($field['tooltip']) ? $field['tooltip'] : null,
                        'settingType' => $field['type'],
                        'settingName' => $field['name'],
                        'providerKey' => $providerKey,
                        'choices' => isset($field['choices']) ? $field['choices'] : [],
                        'default' => isset($field['default']) ? $field['default'] : '',
                        'helpText' => isset($field['helpText']) ? $field['helpText'] : '',
                        'appliesWhen' => ['provider' => $providerKey],
                        'positionForm' => $position++,
                    ];
                }
                // The provider's verdict on its configuration, right under its fields.
                $propDefs['psetting_'.$providerKey.'_status'] = [
                    'name' => 'psetting_'.$providerKey.'_status',
                    'type' => 'providersetting',
                    'label' => '', 'hideAdminLabel' => 1,
                    'settingType' => 'status',
                    'settingName' => '_status',
                    'providerKey' => $providerKey,
                    'appliesWhen' => ['provider' => $providerKey],
                    'positionForm' => $position++,
                ];
            }
        } catch (Exception $e) {
            KLog::log('Payment method form: provider registry unavailable: '.$e->getMessage(), 'error');
        }

        $propDefs['params'] = [
            'name' => 'params', 'nullable' => true, 'dataType' => 'text',
            'label' => KText::_('PROP_PAYMENT_METHOD_PARAMS'),
            // The row renders only for LEGACY connector methods now (the provider fields above
            // are real properties); its getDataFromRequest still runs for BOTH worlds as the
            // blob's one writer.
            'appliesWhen' => ['provider' => ''],
            'hideAdminLabel' => 1,
            'type' => 'paymentmethodparams',
            // The blob holds the legacy connector's credentials (merchant ids, secrets, API keys).
            // Accepted on writes, never returned by any API read - the same contract as the settings
            // secrets. A token that reads the store configuration gets the method without them.
            'apiSensitive' => true,
            'required' => 0,
            'positionForm' => 1250,
            'apiDescription' => 'The settings of a payment method that runs on a legacy payment connector (merchant ids, keys and the like). Methods on a payment provider keep theirs on the provider.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'positionList' => 70,
            'listCellWidth' => '60px',
            'default' => 1,
            'canSortBy' => true,
            'positionForm' => 1300,
        ];

        $propDefs['price'] = [
            'name' => 'price',
            'label' => KText::_('Static extra charge'),
            'type' => 'number', 'numberType' => 'money',
            'required' => 0,
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'tooltip' => KText::_('Set an extra charge that customers have to pay for using this payment method.'),
            'positionForm' => 1400,
            'apiTitle' => 'Fixed surcharge',
            'apiDescription' => 'Flat fee added when this option is chosen, before tax.',
        ];

        $propDefs['percentage'] = [
            'name' => 'percentage',
            'label' => KText::_('Extra charge percentage'),
            'type' => 'number',
            'unit' => '%',
            'required' => 0,
            'tooltip' => KText::_('Enter an percentage for the extra charge here - 0 to 100 of the order total. The amount is added to the static extra charge.'),
            'positionForm' => 1500,
            'apiTitle' => 'Percentage surcharge',
            'apiDescription' => 'Fee as a percentage of the order total, added to the flat fee.',
        ];

        $propDefs['price_min'] = [
            'name' => 'price_min',
            'label' => KText::_('Minimum Extra Charge'),
            'type' => 'number', 'numberType' => 'money',
            'required' => 0,
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'tooltip' => KText::_('The minimum extra charge for the payment method. Leave empty to be ignored.'),
            'positionForm' => 1600,
            'apiTitle' => 'Minimum order total',
            'apiDescription' => 'Smallest order total this option is offered for.',
        ];

        $propDefs['price_max'] = [
            'name' => 'price_max',
            'label' => KText::_('Maximum Extra Charge'),
            'type' => 'number', 'numberType' => 'money',
            'required' => 0,
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'tooltip' => KText::_('The maximum extra charge for the payment method. Leave empty to be ignored.'),
            'positionForm' => 1700,
            'apiTitle' => 'Maximum order total',
            'apiDescription' => 'Largest order total this option is offered for.',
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
            'positionForm' => 1800,
            'apiTitle' => 'Tax class',
            'apiDescription' => 'Tax class applied to the payment surcharge, if any.',
        ];

        $propDefs['customer_group_ids'] = [

            'name' => 'customer_group_ids',
            'label' => KText::_('PROP_PAYMENT_METHOD_CUSTOMER_GROUPS_LABEL'),
            'tooltip' => KText::_('PROP_PAYMENT_METHOD_CUSTOMER_GROUPS_TOOLTIP'),
            'required' => 0,
            'type' => 'multiselect',

            'modelClass' => 'ConfigboxModelCustomerGroups',
            'modelMethod' => 'getRecords',

            'xrefTable' => '#__cbx_xref_group_payment_method',
            'fkOwn' => 'payment_id',
            'fkOther' => 'group_id',

            'keyOwn' => 'id',

            'tableOther' => '#__cbx_groups',
            'keyOther' => 'id',
            'displayColumnOther' => 'title',
            'asCheckboxes' => true,
            'positionForm' => 1850,

        ];

        $propDefs['country_ids'] = [

            'name' => 'country_ids',
            'label' => KText::_('PROP_PAYMENT_METHOD_COUNTRIES_LABEL'),
            'tooltip' => KText::_('PROP_PAYMENT_METHOD_COUNTRIES_TOOLTIP'),
            'required' => 0,
            'type' => 'multiselect',

            'modelClass' => 'ConfigboxModelCountries',
            'modelMethod' => 'getRecords',

            'xrefTable' => '#__cbx_xref_country_payment_method',
            'fkOwn' => 'payment_id',
            'fkOther' => 'country_id',

            'keyOwn' => 'id',

            'tableOther' => '#__cbx_countries',
            'keyOther' => 'id',
            'displayColumnOther' => 'country_name',
            'asCheckboxes' => true,
            'positionForm' => 1900,

        ];

        $propDefs['desc'] = [
            'name' => 'desc',
            'label' => KText::_('Description'),
            'type' => 'translatable',
            'langType' => 47,
            'required' => 0,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 2000,
            'apiTitle' => 'Description',
            'apiDescription' => 'Explanatory text shown with the option at checkout.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 20,
            'positionForm' => 2100,
        ];

        return $propDefs;
    }

    /**
     * Keeps the connector's name to the characters a file name has
     * and refuses a method that names a payment provider and a legacy connector at once.
     * @param stdClass $data
     * @return bool
     * @throws KenedoValidationException if a property refuses its data, or the method has both payment systems
     */
    public function prepareForStorage($data)
    {

        $success = parent::prepareForStorage($data);
        if ($success == false) {
            return false;
        }

        $data->connector_name = str_replace(['/', '\\', '..'], '', (string) ($data->connector_name ?? ''));

        $this->refuseProviderWithLegacyConnector($data);

        return true;
    }

    /**
     * EITHER a new-style provider OR a legacy connector. Both at once would make two payment
     * systems race for the same order, which is not a configuration, it is an incident.
     *
     * The refusal names the provider field: with a provider chosen the form shows that field and
     * hides the connector's (its appliesWhen), so that is where the person can act on it.
     *
     * @param stdClass $data The method as it is about to be stored
     * @return void
     * @throws KenedoValidationException if the method has a provider and a legacy connector
     */
    protected function refuseProviderWithLegacyConnector($data)
    {

        if (!empty($data->provider) && !empty($data->connector_name)) {
            $message = KText::_('Choose either a payment provider or a legacy connector, not both.');
            throw new KenedoValidationException($message, [['field' => 'provider', 'label' => KText::_('PAYMENTS_PROVIDER_LABEL'), 'message' => $message]]);
        }

    }

    /**
     * Choices for the provider dropdown: '' plus every discovered new-style provider.
     *
     * @return array<string, string> key => title
     */
    public function getNewProviderChoices()
    {
        $choices = ['' => KText::_('None (use a legacy connector)')];
        foreach (ConfigboxPaymentRegistry::getProviders() as $key => $provider) {
            $choices[$key] = $provider->getTitle();
        }
        return $choices;
    }

    /**
     * @return list<stdClass> The connectors from before the providers: value and title
     */
    public function getPspConnectors()
    {

        $connectorNames = ConfigboxPspHelper::getConnectorNames();

        $items = [];

        foreach ($connectorNames as $connectorName) {

            $data = new stdClass();
            $data->value = $connectorName;
            $data->title = ConfigboxPspHelper::getPspConnectorTitle($connectorName);

            $items[] = $data;

        }

        // A real none-option first: without one the select DISPLAYS the alphabetically first
        // connector on methods that use no legacy connector at all, which reads as configuration.
        $none = new stdClass();
        $none->value = '';
        $none->title = KText::_('PAYMENTS_NO_LEGACY_CONNECTOR');
        array_unshift($items, $none);

        return $items;

    }

}
