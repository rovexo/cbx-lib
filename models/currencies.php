<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordCurrency|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordCurrency[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCurrency getDataFromRequest()
 */
class ConfigboxModelCurrencies extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'currency';
	}

	function getTableName() {
		return '#__configbox_currencies';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionList'=>10,
			'canSortBy'=>true,
			'positionForm'=>100,
		);

		$propDefs['title'] = array(
			'name'=>'title',
			'label'=>KText::_('Title'),
			'type'=>'translatable',
			'langType'=>6,
			'required'=>1,
			'positionList'=>20,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'admincurrencies',
			'canSortBy'=>true,
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'The currency\'s name as shown to customers.',
		);

		$propDefs['multiplicator'] = array(
			'name'=>'multiplicator', 'dataType' => 'decimal(10,5) unsigned',
			'label'=>KText::_('Multiplicator'),
			'type'=>'number',
			'required'=>1,
			'positionList'=>30,
			'listCellWidth'=>'70px',
			'listHideBelow'=>'sm',
			'positionForm'=>300,
			'apiTitle'=>'Exchange rate',
			'apiDescription'=>'Rate against the store\'s base currency. Prices are stored in the base currency and converted for display, so changing this re-prices the storefront but never rewrites a document.',
		);

		$propDefs['symbol'] = array(
			'name'=>'symbol',
			'label'=>KText::_('Currency Symbol'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>40,
			'listCellWidth'=>'70px',
			'listHideBelow'=>'sm',
			'positionForm'=>400,
			'apiTitle'=>'Symbol',
			'apiDescription'=>'Symbol used when formatting amounts, e.g. `€`.',
		);

		$propDefs['code'] = array(
			'name'=>'code', 'unique' => true, 'dataType' => 'varchar(10)',
			'label'=>KText::_('Currency Code'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>50,
			'listCellWidth'=>'90px',
			'listHideBelow'=>'sm',
			'positionForm'=>500,
			'apiTitle'=>'ISO code',
			'apiDescription'=>'ISO 4217 code, e.g. `EUR`. Used when a document records its currency.',
		);

		$propDefs['default'] = array(
			'name'=>'default',
			'label'=>KText::_('Default'),
			'type'=>'boolean',
			'positionList'=>60,
			'listCellWidth'=>'90px',
			'default'=>0,
			'invisible'=>true,
			'positionForm'=>600,
			'apiTitle'=>'Default currency',
			'apiDescription'=>'Whether this is the currency shown to a customer who has not chosen one.',
		);

		$propDefs['base'] = array(
			'name'=>'base',
			'label'=>KText::_('Base Currency'),
			'type'=>'boolean',
			'positionList'=>70,
			'listCellWidth'=>'90px',
			'default'=>0,
			'invisible'=>true,
			'positionForm'=>700,
			'apiTitle'=>'Base currency',
			'apiDescription'=>'Whether this is the currency prices are stored in. Exactly one currency carries it.',
		);

		$propDefs['published'] = array(
			'name'=>'published', 'dataType' => 'int',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'default'=>1,
			'positionList'=>80,
			'listCellWidth'=>'50px',
			'positionForm'=>800,
		);

		return $propDefs;
	}

	function getListingTasks() {
		$tasks = array(
				array('title'=>KText::_('Make Default'), 	'task'=>'makeDefault'),
				array('title'=>KText::_('Make Base'), 		'task'=>'makeBase'),
				array('title'=>KText::_('Add'), 			'task'=>'add',          'primary' => true),
				array('title'=>KText::_('Remove'), 			'task'=>'remove'),
		);
		return $tasks;
	}

	/**
	 * Makes the currency the base currency
	 * @param int $id Currency ID
	 * @return bool
	 */
	function makeBase($id) {

		$db = KenedoPlatform::getDb();
		$query = "UPDATE `#__configbox_currencies` SET `base` = '0'";
		$db->setQuery($query);
		$success = $db->query();
	
		if ($success) {
			$query = "UPDATE `#__configbox_currencies` SET `base` = '1' WHERE `id` = ".intval($id);
			$db->setQuery($query);
			$success = $db->query();
		}
	
		return (boolean) $success;
	
	}

	/**
	 * Makes the currency the default currency
	 * @param int $id Currency ID
	 * @return bool
	 */
	function makeDefault($id) {

		$db = KenedoPlatform::getDb();
		$query = "UPDATE `#__configbox_currencies` SET `default` = '0'";
		$db->setQuery($query);
		$success = $db->query();
	
		if ($success) {
				
			$query = "UPDATE `#__configbox_currencies` SET `default` = '1', `published` = '1' WHERE `id` = ".intval($id). ' LIMIT 1';
			$db->setQuery($query);
			$success = $db->query();
		}
	
		return (boolean) $success;
	
	}

	/**
	 * The store needs at least one currency left - a whole-batch condition that canDelete()
	 * cannot see, so it stays here.
	 *
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {

		if (is_numeric($ids)) {
			$ids = array($ids);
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
	function canDelete($id) {

		$currency = $this->getRecord($id);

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