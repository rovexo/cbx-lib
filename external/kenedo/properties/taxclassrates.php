<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyTaxclassrates extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/taxclassrates.css');
	}

	protected $taxclasstype;

	/** The fields of a place's taxes per tax class besides rate and code: the tax's name, a second tax (3.8.404) */
	const TAX_FIELDS = array('tax_name', 'tax2_name', 'tax2_rate', 'tax2_compound');

	function getDataFromRequest( &$data ) {
		
		$tax_classes = ConfigboxPrices::getTaxClasses();
		
		foreach ($tax_classes AS $tax_class) {

			// The tax's name and the second tax (ConfigboxTaxRates)
			foreach (self::TAX_FIELDS as $field) {
				$key = $field.'_tcr_'.$tax_class['id'];
				$data->$key = (KRequest::getVar($key, NULL) === NULL) ? (($field === 'tax2_compound') ? 0 : NULL) : KRequest::getString($key, '');
			}

			$key = 'tax_rate_tcr_'.$tax_class['id'];
			
			if (KRequest::getVar($key,NULL) === NULL) {
				$data->$key = NULL;
			}
			else {
				$data->$key = KRequest::getString($key,'');
			}
			
			$key = 'tax_code_tcr_'.$tax_class['id'];
				
			if (KRequest::getVar($key, NULL) === NULL) {
				$data->$key = NULL;
			}
			else {
				$data->$key = KRequest::getString($key,'');
			}
			
		}
		
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * @return string[] A rate and a tax code per tax class: tax_rate_tcr_<id>, tax_code_tcr_<id>
	 */
	public function getApiFieldNames() {

		$names = parent::getApiFieldNames();

		foreach (ConfigboxPrices::getTaxClasses() as $taxClass) {
			$names[] = 'tax_rate_tcr_'.$taxClass['id'];
			$names[] = 'tax_code_tcr_'.$taxClass['id'];
			foreach (self::TAX_FIELDS as $field) {
				$names[] = $field.'_tcr_'.$taxClass['id'];
			}
		}

		return $names;
	}
	
	/**
	 * Refuses what is no tax rate. A text like "none" must not pass: it would be read as 0, and 0 is a rate -
	 * the place would become tax-free.
	 *
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException
	 */
	function check($data) {

		parent::check($data);

		foreach (ConfigboxPrices::getTaxClasses() as $taxClass) {

			$key = 'tax_rate_tcr_'.$taxClass['id'];
			$entered = isset($data->$key) ? trim((string) $data->$key) : '';

			if ($entered === '') {
				continue;
			}

			$rate = self::readRate($data, $taxClass['id']);

			// decimal(4,2) unsigned is what the rate is stored in
			if (!preg_match('/\d/', $entered) || $rate < 0 || $rate > 99.99) {
				throw KenedoValidationException::forProperty($this, sprintf(KText::_('TAX_RATE_NOT_A_RATE', 'The tax rate for %s has to be a number from 0 to 99.99. Leave it empty if this place has no rate of its own.'), $taxClass['title']));
			}

		}

		// A second tax: a rate from 0 to 99.999, and only beside a rate of the place's own
		foreach (ConfigboxPrices::getTaxClasses() as $taxClass) {
			$key = 'tax2_rate_tcr_'.$taxClass['id'];
			$entered = isset($data->$key) ? trim((string) $data->$key) : '';
			if ($entered === '') {
				continue;
			}
			$rate2 = self::readNumber($entered);
			if (!preg_match('/\d/', $entered) || $rate2 < 0 || $rate2 > 99.999) {
				throw KenedoValidationException::forProperty($this, sprintf(KText::_('TAX2_RATE_NOT_A_RATE', 'The second tax for %s has to be a number from 0 to 99.999, or empty for none.'), $taxClass['title']));
			}
			if (self::readRate($data, $taxClass['id']) === null) {
				throw KenedoValidationException::forProperty($this, sprintf(KText::_('TAX2_RATE_NEEDS_RATE', 'A second tax for %s needs a rate of this place\'s own beside it.'), $taxClass['title']));
			}
		}

		return true;

	}

	/**
	 * A tax class's rate as it was entered for the place.
	 *
	 * @param object $data
	 * @param int $taxClassId
	 * @return float|null NULL when there is none - the field was left empty or not sent at all
	 */
	protected static function readNumber($entered) {
		return KenedoPropertyNumber::readLocalizedNumber($entered, KText::_('DECIMAL_MARK', '.'));
	}

	protected static function readRate($data, $taxClassId) {

		$key = 'tax_rate_tcr_'.$taxClassId;

		if (!isset($data->$key) || trim((string) $data->$key) === '') {
			return null;
		}

		// In the admin's notation, every language (this used to know German only).
		return KenedoPropertyNumber::readLocalizedNumber($data->$key, KText::_('DECIMAL_MARK', '.'));

	}

	function store(&$data) {
		
		$db = KenedoPlatform::getDb();
		
		if ($data->id != 0) {

			$key = '';
			switch ($this->getPropertyDefinition('taxclasstype')) {
				case 'country':
					$key = 'country_id';
					break;
				case 'state':
					$key = 'state_id';
					break;
				case 'county':
					$key = 'county_id';
					break;
				case 'city':
					$key = 'city_id';
					break;
			}
			
			// This clears the rows before writing the new set. It is safe without a transaction of its own:
			// store(), copy() and delete() are only ever reached from the matching KenedoModel method,
			// each of which has already opened one, and KenedoDatabase nests via SAVEPOINT. A throw from
			// here therefore unwinds the delete along with everything else the model did.
			$query = "DELETE FROM `#__configbox_tax_class_rates` WHERE `".$key."` = ".intval($data->id);
			$db->setQuery($query);
			$success = $db->query();
			
			if ($success === false) {
				throw KenedoSystemException::logged('Could not store tax class rate for property '.get_class($this->model).'\\'.$this->propertyName.' because of a DB error ("'.$db->getErrorMsg().'")');
			}
			
		}
		
		$tax_classes = ConfigboxPrices::getTaxClasses();
		
		foreach ($tax_classes AS $tax_class) {

			$rate = self::readRate($data, $tax_class['id']);

			$codeFieldName = 'tax_code_tcr_'.$tax_class['id'];
			$code = isset($data->$codeFieldName) ? trim((string) $data->$codeFieldName) : '';

			// Nothing entered for this tax class: no row, the broader place's rate applies here
			if ($rate === null && $code === '') {
				continue;
			}

			$row = new stdClass();
			$row->tax_class_id = (int) $tax_class['id'];
			$row->{$this->getPropertyDefinition('taxclasstype').'_id'} = (int) $data->id;
			// NULL is "a code, but no rate of its own" - 0 is a rate
			$row->tax_rate = $rate;
			$row->tax_code = $code;

			// The tax's name and a second tax (ConfigboxTaxRates) - where the table has them (3.8.404)
			if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_tax_class_rates', 'tax2_rate')) {
				$get = function ($field) use ($data, $tax_class) {
					$key = $field.'_tcr_'.$tax_class['id'];
					return isset($data->$key) ? trim((string) $data->$key) : '';
				};
				$row->tax_name = ($get('tax_name') !== '') ? mb_substr($get('tax_name'), 0, 64) : null;
				$row->tax2_rate = ($get('tax2_rate') !== '' && $rate !== null) ? self::readNumber($get('tax2_rate')) : null;
				$row->tax2_name = ($row->tax2_rate !== null && $get('tax2_name') !== '') ? mb_substr($get('tax2_name'), 0, 64) : null;
				$row->tax2_compound = ($row->tax2_rate !== null && $get('tax2_compound')) ? 1 : 0;
			}

			$db->insertObject('#__configbox_tax_class_rates', $row);

		}

		return true;
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {

		$taxClasses = ConfigboxPrices::getTaxClasses();

		$response = array();

		foreach ($taxClasses as $taxClass) {

			$taxRateAlias = 'tcr_'.intval($taxClass['id']);

			$response[] = $taxRateAlias.".tax_rate AS ".$selectAliasPrefix."tax_rate_".$taxRateAlias;
			$response[] = $taxRateAlias.".tax_code AS ".$selectAliasPrefix."tax_code_".$taxRateAlias;
			if (self::hasSecondTax()) {
				foreach (self::TAX_FIELDS as $field) {
					$response[] = $taxRateAlias.".".$field." AS ".$selectAliasPrefix.$field."_".$taxRateAlias;
				}
			}

		}

		return $response;

	}

	public function getJoinsForGetRecord() {

		$tax_classes = ConfigboxPrices::getTaxClasses();

		$response = array();

		foreach ($tax_classes as $tax_class) {

			$tcr_alias = 'tcr_'.intval($tax_class['id']);
			$on_clause = '';

			switch ($this->getPropertyDefinition('taxclasstype')) {

				case 'country':
					$on_clause = $tcr_alias.".country_id = `".$this->model->getModelName()."`.`".$this->model->getTableKey()."`";
					break;
				case 'state':
					$on_clause = $tcr_alias.".state_id = `".$this->model->getModelName()."`.`".$this->model->getTableKey()."`";
					break;
				case 'county':
					$on_clause = $tcr_alias.".county_id = `".$this->model->getModelName()."`.`".$this->model->getTableKey()."`";
					break;
				case 'city':
					$on_clause = $tcr_alias.".city_id = `".$this->model->getModelName()."`.`".$this->model->getTableKey()."`";
					break;

			}

			$response[$tcr_alias] = "LEFT JOIN `#__configbox_tax_class_rates` AS ".$tcr_alias." ON ".$tcr_alias.".tax_class_id = ".intval($tax_class['id'])." AND ".$on_clause;

		}

		return $response;

	}
	
	/** @var bool|null */
	protected static $hasSecondTax = null;

	/**
	 * @return bool whether the rates table has the second tax's columns (3.8.404)
	 */
	protected static function hasSecondTax() {
		if (self::$hasSecondTax === null) {
			self::$hasSecondTax = ConfigboxUpdateHelper::tableFieldExists('#__configbox_tax_class_rates', 'tax2_rate');
		}
		return self::$hasSecondTax;
	}

	/**
	 * Shown when the definition names a label: the four geography forms do, so the field's tooltip -
	 * which rate applies where (the most specific place wins) - sits next to the grid.
	 */
	function doesShowAdminLabel() {
		return ((string) $this->getPropertyDefinition('label', '') !== '');
	}
	

	/**
	 * Appears on records but is not a column of the model's own table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
