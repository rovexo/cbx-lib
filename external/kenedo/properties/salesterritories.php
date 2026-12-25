<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A sales partner's territories, edited inside the company form.
 *
 * No column: the territories are the partner's rows in #__cbx_sales_partner_territory - the same rows
 * the map and the `sales-partner-territory` entity work with. On a record the value is the list of
 * their codes: a two-letter country code for a whole country (`AT`), an ISO 3166-2 code for a state
 * or province (`AT-7`).
 *
 * The form shows them as chips with a country / state picker to add one. Adding and removing only
 * changes the form; the set is written when the record is stored, so Cancel leaves the territories
 * as they were. Overlaps with other partners are allowed and said right away (the picker asks the
 * company controller's `territoryOverlaps` task for the set as it stands in the form).
 *
 * A write that does not carry the field (NULL) leaves the territories alone, and so does one for a
 * company that is no sales partner or a store that has territories switched off.
 *
 * @see ConfigboxCommerce2Territory
 * @see assets/javascript/properties/salesTerritories.js
 */
class KenedoPropertySalesterritories extends KenedoProperty {

	/** @var string[] Other addresses for what the field asks the server: 'regions', 'overlaps' (setTaskUrls()) */
	protected $taskUrls = array();

	/**
	 * The field asks the companies controller for a country's regions and for overlaps - a back-office screen.
	 * A form shown elsewhere (the storefront page Approvals) names its own addresses.
	 *
	 * @param string[] $urls 'regions' and 'overlaps', routed
	 */
	public function setTaskUrls(array $urls) {
		$this->taskUrls = $urls;
	}

	/**
	 * @param string $what 'regions' | 'overlaps'
	 * @return string
	 */
	public function getTaskUrl($what) {
		if (!empty($this->taskUrls[$what])) {
			return (string) $this->taskUrls[$what];
		}
		$task = ($what === 'regions') ? 'regions' : 'territoryOverlaps';
		return KLink::getRoute('index.php?option=com_configbox&controller=companies&task='.$task.'&output_mode=view_only&format=raw', false);
	}

	/** @var array[]|null partner id => codes, read once per request */
	protected static $codesByPartner;

	function getStyleSheetUrls() {
		return array(
			// The chips are the map's, too.
			KenedoPlatform::p()->getUrlAssets().'/css/sales-partner-map.css',
			KenedoPlatform::p()->getUrlAssets().'/css/properties/salesterritories.css',
		);
	}

	function getJsInitCallsOnce() {
		return array('configbox/properties/salesTerritories::initOnce');
	}

	function getJsInitCallsEach() {
		return array('configbox/properties/salesTerritories::initEach');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'array',
			'description' => 'Territory codes: a two-letter ISO country code for a whole country (AT), an ISO 3166-2 code for a state or province (AT-7, US-CA).',
			'items' => array('type' => 'string', 'pattern' => '^[A-Z]{2}(-[A-Z0-9]{1,8})?$'),
		);
	}

	/**
	 * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
	 *
	 * @return string
	 */
	public function getRequestMarkerName() {
		return $this->propertyName.'_submitted';
	}

	/**
	 * The form posts one `<name>[]` per territory and a marker, so that a form without any territory
	 * reads as "none" and a request that never showed the field as "unchanged".
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->getRequestMarkerName(), NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$data->{$this->propertyName} = self::cleanCodes(KRequest::getArray($this->propertyName, array()));
	}

	/**
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException
	 */
	function check($data) {

		$codes = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

		if ($codes === NULL || $this->applies($data) == false) {
			return true;
		}

		try {
			foreach (self::cleanCodes($codes) as $code) {
				ConfigboxCommerce2Territory::parseCode($code);
			}
		}
		catch (KenedoValidationException $e) {
			throw KenedoValidationException::forProperty($this, $e->getMessage());
		}

		return true;
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getJoinsForGetRecord() {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	public function appendDataForGetRecord(&$data) {
		$this->appendCodes($data);
	}

	public function appendDataForPostCaching(&$data) {
		$this->appendCodes($data);
	}

	/**
	 * @param object $data
	 */
	protected function appendCodes(&$data) {

		$key = $this->model->getTableKey();
		$partnerId = !empty($data->$key) ? (int) $data->$key : 0;

		if (self::$codesByPartner === null) {

			self::$codesByPartner = array();

			try {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `sales_partner_id`, `country_code`, `region_code` FROM `#__cbx_sales_partner_territory` ORDER BY `country_code`, `region_code`");

				foreach ((array) $db->loadObjectList() as $row) {
					self::$codesByPartner[(int) $row->sales_partner_id][] = ((string) $row->region_code !== '') ? (string) $row->region_code : (string) $row->country_code;
				}
			}
			catch (Exception $e) {
				// A site in the middle of an upgrade has no territory table yet.
				self::$codesByPartner = array();
			}
		}

		$data->{$this->propertyName} = isset(self::$codesByPartner[$partnerId]) ? self::$codesByPartner[$partnerId] : array();
	}

	/**
	 * Brings the partner's rows in line with the list: what is not in it goes, what is new is added,
	 * what stays keeps its row.
	 *
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$codes = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		$key = $this->model->getTableKey();
		$partnerId = !empty($data->$key) ? (int) $data->$key : 0;

		if ($codes === NULL || !$partnerId || $this->applies($data) == false || ConfigboxCommerce2Territory::isEnabled() == false) {
			return true;
		}

		ConfigboxCommerce2Territory::setTerritories($partnerId, self::cleanCodes($codes));
		self::$codesByPartner = null;

		return true;
	}

	/**
	 * @param mixed $codes A list of codes, or one string of them separated by commas
	 * @return string[] upper case, without blanks and doubles
	 */
	public static function cleanCodes($codes) {

		if (is_string($codes)) {
			$codes = explode(',', $codes);
		}

		$clean = array();

		foreach (is_array($codes) ? $codes : array() as $code) {
			$code = is_scalar($code) ? strtoupper(trim((string) $code)) : '';
			if ($code !== '' && !in_array($code, $clean, true)) {
				$clean[] = $code;
			}
		}

		return $clean;
	}

	/** The list shows the territories by name. */
	function getOutputValueFromRecordData($record) {

		$codes = isset($record->{$this->propertyName}) ? self::cleanCodes($record->{$this->propertyName}) : array();
		$labels = array();

		foreach ($codes as $code) {
			try {
				list($countryCode, $regionCode) = ConfigboxCommerce2Territory::parseCode($code);
				$labels[] = ConfigboxCommerce2Territory::getLabel($countryCode, $regionCode);
			}
			catch (Exception $e) {
				$labels[] = $code;
			}
		}

		return hsc(implode('; ', $labels));
	}

	/**
	 * Appears on records but is not a column of the model's own table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
