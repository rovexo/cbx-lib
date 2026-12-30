<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Models;

use ConfigboxDocumentCurrency;
use ConfigboxRecordCurrency;
use ConfigboxWriteCurrency;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function intval;
use function is_numeric;
use function sprintf;

/**
 * @method ConfigboxRecordCurrency|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordCurrency[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCurrency getDataFromRequest()
 */
#[LegacyName('ConfigboxModelCurrencies')]
class CurrenciesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'currencies';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'currency';
    }

    public function getTableName()
    {
        return '#__cbx_currencies';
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
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 6,
            'required' => 1,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admincurrencies',
            'canSortBy' => true,
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'The currency\'s name as shown to customers.',
        ];

        $propDefs['multiplicator'] = [
            'name' => 'multiplicator', 'dataType' => 'decimal(10,5) unsigned',
            'label' => KText::_('Multiplicator'),
            'type' => 'number',
            'required' => 1,
            'positionList' => 30,
            'listCellWidth' => '70px',
            'listHideBelow' => 'sm',
            'positionForm' => 300,
            'apiTitle' => 'Exchange rate',
            'apiDescription' => 'Rate against the store\'s base currency. Prices are stored in the base currency and converted for display, so changing this re-prices the storefront but never rewrites a document.',
        ];

        $propDefs['symbol'] = [
            'name' => 'symbol',
            'label' => KText::_('Currency Symbol'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 40,
            'listCellWidth' => '70px',
            'listHideBelow' => 'sm',
            'positionForm' => 400,
            'apiTitle' => 'Symbol',
            'apiDescription' => 'Symbol used when formatting amounts, e.g. `€`.',
        ];

        $propDefs['code'] = [
            'name' => 'code', 'unique' => true, 'dataType' => 'varchar(10)',
            'label' => KText::_('Currency Code'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 50,
            'listCellWidth' => '90px',
            'listHideBelow' => 'sm',
            'positionForm' => 500,
            'apiTitle' => 'ISO code',
            'apiDescription' => 'ISO 4217 code, e.g. `EUR`. Used when a document records its currency.',
        ];

        $propDefs['default'] = [
            'name' => 'default',
            'label' => KText::_('Default'),
            'type' => 'boolean',
            'positionList' => 60,
            'listCellWidth' => '90px',
            'default' => 0,
            'invisible' => true,
            'positionForm' => 600,
            'apiTitle' => 'Default currency',
            'apiDescription' => 'Whether this is the currency shown to a customer who has not chosen one.',
        ];

        $propDefs['base'] = [
            'name' => 'base',
            'label' => KText::_('Base Currency'),
            'type' => 'boolean',
            'positionList' => 70,
            'listCellWidth' => '90px',
            'default' => 0,
            'invisible' => true,
            'positionForm' => 700,
            'apiTitle' => 'Base currency',
            'apiDescription' => 'Whether this is the currency prices are stored in. Exactly one currency carries it.',
        ];

        $propDefs['published'] = [
            'name' => 'published', 'dataType' => 'int',
            'label' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 80,
            'listCellWidth' => '50px',
            'positionForm' => 800,
        ];

        return $propDefs;
    }

    public function getListingTasks()
    {
        $tasks = [
                ['title' => KText::_('Make Default'), 	'task' => 'makeDefault'],
                ['title' => KText::_('Make Base'), 		'task' => 'makeBase'],
                ['title' => KText::_('Add'), 			'task' => 'add',          'primary' => true],
                ['title' => KText::_('Remove'), 			'task' => 'remove'],
        ];
        return $tasks;
    }

    /**
     * Makes the currency the base currency
     * @param int $id Currency ID
     * @return bool
     */
    public function makeBase($id)
    {

        $db = KenedoPlatform::getDb();
        $query = "UPDATE `#__cbx_currencies` SET `base` = '0'";
        $db->setQuery($query);
        $success = $db->query();

        if ($success) {
            $query = "UPDATE `#__cbx_currencies` SET `base` = '1' WHERE `id` = ".intval($id);
            $db->setQuery($query);
            $success = $db->query();
        }

        return (bool) $success;

    }

    /**
     * Makes the currency the default currency
     * @param int $id Currency ID
     * @return bool
     */
    public function makeDefault($id)
    {

        $db = KenedoPlatform::getDb();
        $query = "UPDATE `#__cbx_currencies` SET `default` = '0'";
        $db->setQuery($query);
        $success = $db->query();

        if ($success) {

            $query = "UPDATE `#__cbx_currencies` SET `default` = '1', `published` = '1' WHERE `id` = ".intval($id). ' LIMIT 1';
            $db->setQuery($query);
            $success = $db->query();
        }

        return (bool) $success;

    }

    /**
     * The store needs at least one currency left - a whole-batch condition that canDelete()
     * cannot see, so it stays here.
     *
     * @param int|int[] $ids
     * @return bool
     */
    public function delete($ids)
    {

        if (is_numeric($ids)) {
            $ids = [$ids];
        }

        $currencies = $this->getRecords();

        if (count($currencies) <= count($ids)) {
            throw new KenedoValidationException(KText::_('You cannot delete all currencies.'));
        }

        return parent::delete($ids);

    }

    /**
     * The base and the default currency may not go.
     *
     * @param int $id
     * @return true
     * @throws KenedoValidationException if the record may not be deleted
     */
    public function canDelete($id)
    {

        $currency = $this->getRecord($id);

        if ($currency === null) {
            return true;
        }

        if ($currency->base == 1) {
            throw new KenedoValidationException(KText::_('You cannot delete the base currency.'));
        }
        if ($currency->default == 1) {
            throw new KenedoValidationException(KText::_('You cannot delete the default currency.'));
        }

        // Quotes, orders and payments keep the currency they were made in (a foreign key that refuses the
        // delete) - say so instead of letting the database refuse it.
        $documents = ConfigboxDocumentCurrency::countDocumentsIn((int) $id);
        if ($documents > 0) {
            throw new KenedoValidationException(sprintf(KText::_('CURRENCY_DELETE_IN_USE', 'You cannot delete the currency %s: %d quotes, orders or payments are in it. Disable it instead - documents keep their currency, and nobody can choose it any more.'), $currency->code, $documents));
        }

        return parent::canDelete($id);

    }
}
