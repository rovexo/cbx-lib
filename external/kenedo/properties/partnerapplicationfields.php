<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a sales partner application asks for: one row per piece of company data, with the choice
 * Required / Optional / Not asked.
 *
 * No column and no table of its own - the choices are kept by ConfigboxCommerce2Partner
 * (getApplicationFields / setApplicationFieldModes) in the Commerce 2 settings, and this type only
 * gives them a row in a form. Which rows there are is decided by the company model's properties
 * that carry an `applicationField` entry, so a field a customization adds shows up here unasked.
 *
 * On a record the value is the map the store chose: field name => required | optional | hidden.
 * A field that is not in it follows its default. A write takes the same map; names it does not
 * know and locked fields (the company name) are ignored, as they always were.
 *
 * @see ConfigboxCommerce2Partner::getApplicationFields()
 */
class KenedoPropertyPartnerapplicationfields extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/partnersettings.css');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'object',
			'description' => 'Company field name => required | optional | hidden. A field left out follows its default; the company name is always required.',
			'additionalProperties' => array('type' => 'string', 'enum' => array('required', 'optional', 'hidden')),
		);
	}

	/**
	 * The radios post `<name>[<field>] = <mode>`. Nothing posted at all means "not part of this
	 * request" and leaves the choices alone.
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$data->{$this->propertyName} = $this->cleanModes(KRequest::getArray($this->propertyName, array()));

	}

	/**
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException if a mode is not one of the three
	 */
	function check($data) {

		$modes = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

		if ($modes === NULL) {
			return true;
		}

		foreach ((array) $modes as $name => $mode) {
			if (!in_array($mode, array('required', 'optional', 'hidden'), true)) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s is not one of the allowed options.', (string) $name));
			}
		}

		return true;

	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * Writes the choices - unless they are what is in effect already, so that saving a form
	 * untouched writes nothing.
	 *
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$modes = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		// Not sent - or sent while the store does not work with sales partners, when the form hides
		// the field and what it posts is not a choice anybody made.
		if ($modes === NULL || ConfigboxCommerce2SettingsFields::isDormantPartnerSetting($this->propertyName)) {
			return true;
		}

		$modes = (array) $modes;
		$changed = false;
		$effective = array();

		foreach (ConfigboxCommerce2Partner::getApplicationFields(false) as $name => $field) {

			if ($field['locked']) {
				continue;
			}

			$effective[$name] = $field['mode'];

			if (isset($modes[$name]) && $modes[$name] !== $field['mode']) {
				$effective[$name] = $modes[$name];
				$changed = true;
			}

		}

		if ($changed) {
			ConfigboxCommerce2Partner::setApplicationFieldModes($effective);
		}

		return true;

	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	public function appendDataForGetRecord(&$data) {
		$data->{$this->propertyName} = $this->cleanModes(json_decode((string) ConfigboxCommerce2Settings::get('partner_application_fields', ''), true));
	}

	public function appendDataForPostCaching(&$data) {
		$this->appendDataForGetRecord($data);
	}

	/**
	 * @param mixed $modes
	 * @return string[] field name => mode, strings only
	 */
	protected function cleanModes($modes) {

		$clean = array();

		if (is_object($modes)) {
			$modes = get_object_vars($modes);
		}

		if (is_array($modes)) {
			foreach ($modes as $name => $mode) {
				if (is_scalar($mode)) {
					$clean[(string) $name] = (string) $mode;
				}
			}
		}

		return $clean;

	}

	/**
	 * On records, not a column of the model's table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
