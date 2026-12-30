<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Models;

use ConfigboxEuVatRates;
use ConfigboxQuoteTaxRates;
use ConfigboxRecordTaxClass;
use ConfigboxUpdateHelper;
use ConfigboxWriteTaxClass;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function trim;

/**
 * SAMPLE ANNOTATION - pending a decision on whether the generator maintains these for every model.
 *
 * These two lines are what make an IDE resolve a record's fields: KenedoModel::getRecord() is
 * declared as returning a plain object, and .phpstorm.meta.php cannot override a return type based
 * on the receiver, so the concrete type has to be stated on the model itself.
 *
  * @method ConfigboxRecordTaxClass|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordTaxClass[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteTaxClass getDataFromRequest()
 */
#[LegacyName('ConfigboxModelTaxClasses')]
class TaxClassesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'taxclasses';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'tax-class';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_tax_classes';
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

        $propDefs['id'] =  [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['title'] =  [
            'name' => 'title',
            'label' => KText::_('Name'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 20,
            'canSortBy' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admintaxclasses',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'Identifies the tax class where products and methods select one.',
        ];

        $propDefs['default_tax_rate'] =  [
            'name' => 'default_tax_rate', 'dataType' => 'decimal(4,2) unsigned',
            'label' => KText::_('Default Tax'),
            'tooltip' => KText::_('TAX_CLASS_DEFAULT_RATE_TOOLTIP', 'Used where the address\'s country, state, county or city has no rate of its own for this class. The most specific place with a rate wins; rates are not added.'),
            'type' => 'number',
            'required' => 1,
            'unit' => '%',
            'positionList' => 30,
            'canSortBy' => true,
            'listCellWidth' => '120px',
            'positionForm' => 300,
            'apiTitle' => 'Default rate',
            'apiDescription' => 'The class\'s rate in percent, for addresses whose country, state, county and city have no rate of their own for it. The most specific place with a rate wins; rates are never added.',
        ];

        // The tax's name and a second tax on the default rate (ConfigboxTaxRates, 3.8.404); the EU rate category (3.8.405)
        if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_tax_classes', 'tax2_rate')) {

            $propDefs['tax_name'] =  [
                'readNullable' => true,
                'name' => 'tax_name',
                'label' => KText::_('TAX_NAME_LABEL', 'Name of the tax'),
                'tooltip' => KText::_('TAX_NAME_TOOLTIP', 'How documents call this tax, e.g. GST or HST. Leave it empty for the usual name (VAT).'),
                'type' => 'string',
                'required' => 0,
                'positionForm' => 310,
                'apiTitle' => 'Name of the tax',
                'apiDescription' => 'How documents call the tax of the default rate (GST, HST, VAT ...). Empty: the store\'s usual name.',
            ];

            // The second tax in a folding group of its own (315-345), open by default so a class that has one shows it
            $propDefs['tax2_start'] =  [
                'name' => 'tax2_start',
                'type' => 'groupstart',
                'title' => KText::_('TAX2_GROUP_TITLE', 'Second tax'),
                'notes' => hsc(KText::_('TAX2_GROUP_NOTES_SWITCH_PLAIN', 'Some places charge two taxes, e.g. GST plus PST in some Canadian provinces. Documents show each on a line of its own. Where there is one tax, answer No to “Add a second tax”.')),
                'showNotes' => true,
                'toggle' => true,
                'defaultState' => 'opened',
                'positionForm' => 315,
            ];

            // The board's switch: on shows the second tax's fields, off clears them on saving (the class has one tax)
            $propDefs['tax2_enabled'] =  [
                'name' => 'tax2_enabled',
                'label' => KText::_('TAX2_ENABLED_LABEL', 'Add a second tax'),
                'tooltip' => KText::_('TAX2_ENABLED_TOOLTIP', 'On: a second tax with its own name and rate is charged besides the first. Off: the class has one tax; saving clears the second tax\'s fields.'),
                'type' => 'boolean',
                // Derived (no column): loadTax2Enabled() gives an int, so the read schema and the types say integer as well
                'readType' => 'integer',
                'default' => 0,
                'loadValue' => [__CLASS__, 'loadTax2Enabled'],
                'storeValue' => [__CLASS__, 'storeTax2Enabled'],
                'positionForm' => 318,
                'apiTitle' => 'Second tax: on',
                'apiDescription' => 'Whether the class has a second tax (a name or a rate of the second tax is set). Writing false clears tax2_name, tax2_rate and tax2_compound.',
            ];

            $propDefs['tax2_name'] =  [
                'readNullable' => true,
                'name' => 'tax2_name',
                'appliesWhen' => ['tax2_enabled' => '1'],
                'label' => KText::_('TAX2_NAME_FIELD_LABEL', 'Name of the second tax'),
                'tooltip' => KText::_('TAX2_NAME_TOOLTIP_SWITCH', 'A second tax charged besides the first one, e.g. PST or QST. Documents show it on a line of its own.'),
                'type' => 'string',
                'required' => 0,
                'positionForm' => 320,
                'apiTitle' => 'Second tax: name',
                'apiDescription' => 'Name of a second tax the default rate carries (PST, QST, RST ...), shown on a line of its own.',
            ];

            $propDefs['tax2_rate'] =  [
                'name' => 'tax2_rate',
                'appliesWhen' => ['tax2_enabled' => '1'],
                'label' => KText::_('TAX2_RATE_LABEL', 'Rate of the second tax'),
                'type' => 'number',
                // Three decimals, as the column has them - Quebec's QST is 9.975 %
                'decimals' => 3,
                'required' => 0,
                'nullable' => true,
                'unit' => '%',
                'positionForm' => 330,
                'apiTitle' => 'Second tax: rate',
                'apiDescription' => 'Rate of the second tax in percent; null for none. The rate charged is the default rate plus this (compounded: plus this on the net and the first tax).',
            ];

            $propDefs['tax2_compound'] =  [
                'name' => 'tax2_compound',
                'appliesWhen' => ['tax2_enabled' => '1'],
                'label' => KText::_('TAX2_BASE_LEGEND', 'Second tax calculated on'),
                'tooltip' => KText::_('TAX2_BASE_TOOLTIP_PLAIN', 'The usual way is the net price. On the net price plus the first tax is for a tax charged on top of another, as Quebec’s QST once was.'),
                'type' => 'boolean',
                // The same two worded choices as on a place's rates (KenedoPropertyTaxclassrates), not Yes/No
                'choiceLabels' => [
                    '0' => KText::_('TAX2_BASE_NET', 'The net price'),
                    '1' => KText::_('TAX2_BASE_COMPOUNDED', 'The net price plus the first tax (compounded)'),
                ],
                'default' => 0,
                'positionForm' => 340,
                'apiTitle' => 'Second tax: compounded',
                'apiDescription' => 'Whether the second tax is charged on the net plus the first tax instead of on the net.',
            ];

            // What the two taxes make of 100.00, worked out in the browser as the fields change (configbox/adminTaxExample)
            $propDefs['tax2_example'] =  [
                'name' => 'tax2_example',
                'type' => 'note',
                'noteText' => '<div class="alert alert-info cb-tax2-example" role="status" data-cb-tax2-example'
                    .' data-text-plain="'.hsc(KText::_('TAX2_EXAMPLE_PLAIN', 'Example on 100.00: %1$s %2$s + %3$s %4$s = %5$s.')).'"'
                    .' data-text-other-compounded="'.hsc(KText::_('TAX2_EXAMPLE_IF_COMPOUNDED', 'Compounded it would be %s.')).'"'
                    .' data-text-other-plain="'.hsc(KText::_('TAX2_EXAMPLE_IF_NOT_COMPOUNDED', 'Not compounded it would be %s.')).'"'
                    .' data-name-first="'.hsc(KText::_('TAX2_EXAMPLE_FIRST_TAX', 'Tax')).'"'
                    .' data-name-second="'.hsc(KText::_('TAX2_EXAMPLE_SECOND_TAX', 'Second tax')).'"'
                    .' data-decimal-mark="'.hsc(KText::_('DECIMAL_MARK', '.')).'" hidden></div>',
                'appliesWhen' => ['tax2_enabled' => '1'],
                'positionForm' => 342,
            ];

            $propDefs['tax2_end'] =  [
                'name' => 'tax2_end',
                'type' => 'groupend',
                'positionForm' => 345,
            ];
        }

        if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_tax_classes', 'eu_rate_category')) {
            $propDefs['eu_rate_category'] =  [
                'name' => 'eu_rate_category',
                'label' => KText::_('EU_RATE_CATEGORY_LABEL', 'EU VAT rate'),
                'tooltip' => KText::_('EU_RATE_CATEGORY_TOOLTIP', 'For deliveries to EU countries: which of the country\'s rates this class charges - the shop takes it from the EU VAT rate table (Settings - EU VAT rates) for every country that has no rate of its own here. A country\'s own rate always wins.'),
                'type' => 'dropdown',
                'choices' => ConfigboxEuVatRates::getCategoryChoices(),
                'default' => '',
                'nullable' => true,
                'required' => 0,
                'positionList' => 35,
                'positionForm' => 350,
                'apiTitle' => 'EU VAT rate category',
                'apiDescription' => 'Which rate of an EU member state the class charges where no rate of its own is set for the country: `standard`, `reduced`, `reduced_low`, `super_reduced`, `zero`, `parking`; empty: the table is not used.',
            ];

            // The class's EU rates per country, with its own rate where the store knows better (view admintaxclasseurates)
            $classId = (KRequest::getKeyword('controller', '') === 'admintaxclasses') ? KRequest::getInt('id', 0) : 0;
            $propDefs['eu_rates_link'] = [
                'name' => 'eu_rates_link',
                'type' => 'note',
                'noteText' => hsc(KText::_('TAX_CLASS_EU_RATES_FORM_NOTE', 'The rate of every EU country for this class, and a rate of its own where you know better:')),
                'noteLinkUrl' => KLink::getRoute('index.php?option=com_configbox&controller=admintaxclasseurates'.($classId ? '&class_id='.$classId : ''), false),
                'noteLinkText' => KText::_('TAX_CLASS_EU_RATES_OPEN', 'EU rates per tax class'),
                'appliesWhen' => ['eu_rate_category' => '*'],
                'positionForm' => 355,
            ];
        }

        $propDefs['id_external'] =  [
            'name' => 'id_external',
            'label' => KText::_('External ID'),
            'tooltip' => KText::_('The tax class ID of your third party order management system. Leave empty if you use ConfigBox Order Management.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 400,
            'apiTitle' => 'External id',
            'apiDescription' => 'Identifier used by an external tax or accounting system for this class.',
        ];

        return $propDefs;

    }

    /**
     * @return stdClass[]
     */
    public function getTaxClasses()
    {
        $db = KenedoPlatform::getDb();
        $query = 'SELECT * FROM `#__cbx_tax_classes`';
        $db->setQuery($query);
        return $db->loadObjectList();
    }

    public function getRecordUsageInfo()
    {

        $usage = [
            'com_configbox' => [

                'ConfigboxModelProducts' => [
                    [
                        'titleField' => 'title',
                        'fkField' => 'taxclass_id',
                        'controller' => 'adminproducts',
                        'name' => KText::_('Product Base Price'),
                    ],
                    [
                        'titleField' => 'title',
                        'fkField' => 'taxclass_recurring_id',
                        'controller' => 'adminproducts',
                        'name' => KText::_('Product Base Price Recurring'),
                    ],
                ],

                'ConfigboxModelPaymentMethods' => [
                    [
                        'titleField' => 'title',
                        'fkField' => 'taxclass_id',
                        'controller' => 'adminpaymentmethods',
                        'name' => KText::_('Payment Method Price'),
                    ],
                ],

                'ConfigboxModelShippingMethods' => [
                    [
                        'titleField' => 'title',
                        'fkField' => 'taxclass_id',
                        'controller' => 'adminshippingmethods',
                        'name' => KText::_('Delivery Method Price'),
                    ],
                ],

                'ConfigboxModelCarrierAccounts' => [
                    [
                        'titleField' => 'title',
                        'fkField' => 'taxclass_id',
                        'controller' => 'admincarrieraccounts',
                        'name' => KText::_('CBX_CARRIER_ACCOUNT', 'Carrier account'),
                    ],
                ],
            ],
        ];

        return $usage;

    }

    /**
     * Property tax2_enabled, read: on where the class has a second tax (a name or a rate).
     *
     * @param KenedoProperty $property
     * @param stdClass $record
     * @return int
     */
    public static function loadTax2Enabled($property, $record)
    {
        $hasRate = isset($record->tax2_rate) && $record->tax2_rate !== '';
        $hasName = isset($record->tax2_name) && trim((string) $record->tax2_name) !== '';
        return ($hasRate || $hasName) ? 1 : 0;
    }

    /**
     * Property tax2_enabled, written: off clears the second tax of the class.
     *
     * @param mixed $value
     * @param KenedoProperty $property
     * @param stdClass $data
     * @return void
     */
    public static function storeTax2Enabled($value, $property, $data)
    {
        $id = isset($data->id) ? (int) $data->id : 0;
        if (!$id || $value == 1) {
            return;
        }
        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('UPDATE `#__cbx_tax_classes` SET `tax2_name` = NULL, `tax2_rate` = NULL, `tax2_compound` = 0 WHERE `id` = :id', ['id' => $id]);
        $db->query();
    }

    /**
     * Open quotes follow a tax rate that changes here (ConfigboxQuoteTaxRates).
     * @inheritDoc
     */
    public function store($data)
    {
        $response = ConfigboxQuoteTaxRates::follow(function () use ($data) {
            return parent::store($data);
        });
        $this->storeEmptyTaxNamesAsNull(isset($data->id) ? (int) $data->id : 0);
        return $response;
    }

    /**
     * An empty name of the tax or of the second tax is NULL (no name), as the migration left it - so a form saved
     * without changes stays as it was, and a name cleared in the form is gone (updateObject() skips NULLs).
     * @param int $id
     * @return void
     */
    protected function storeEmptyTaxNamesAsNull($id)
    {
        if (!$id || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_tax_classes', 'tax2_name')) {
            return;
        }
        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("UPDATE `#__cbx_tax_classes` SET `tax_name` = NULLIF(`tax_name`, ''), `tax2_name` = NULLIF(`tax2_name`, '') WHERE `id` = :id", ['id' => $id]);
        $db->query();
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
