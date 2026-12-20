<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyGroupPrice extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/groupPrice.css');
	}

	function getJsInitCallsOnce() {
		return array('configbox/properties/groupPrice::initOnce');
	}

	/**
	 * In here we take apart the JSON we should receive and sanitize it (Force the structure we expect and normalize
	 * the price number to english decimal symbols)
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		// No stripslashes: it was magic_quotes_gpc compensation, dead since PHP 5.4, and it ate real
		// backslashes out of the JSON. KRequest already strips conditionally when it has to.
		// @see KenedoProperty::getDataFromRequest()
		$json = KRequest::getVar($this->propertyName, '[]', 'METHOD');

		$overridesFromPost = json_decode($json, true);

		// Loop through the array from the POSTED JSON and build a fresh array structure as it's designed to be.
		$overrides = array();
		// json_decode() answers null for anything that is not valid JSON, and the field arrives from a
		// hidden input that a failed edit, an older browser or a custom template can leave malformed or
		// empty. Iterating null only raised a warning, so the value was silently stored as an empty set
		// - a price override the shop owner had entered simply vanished on save, with nothing to see.
		if (!is_array($overridesFromPost)) {
			$overridesFromPost = array();
		}

		foreach ($overridesFromPost as $override) {
			$overrides[] = array(
				'group_id' => intval($override['group_id']),
				// Read in the admin's notation (1.234,50 or 1,234.50); floatval() first cut a German 1.234,50 to 1.234.
				'price' => KenedoPropertyNumber::readLocalizedNumber(isset($override['price']) ? $override['price'] : 0, KText::_('DECIMAL_MARK', '.')),
			);
		}

		// Finally, add it to the data object
		$data->{$this->propertyName} = json_encode($overrides);

	}

	/**
	 * Simply outputs the amount of overrides (e.g. "2 overrides")
	 * @param object $record
	 * @return string
	 */
	function getOutputValueFromRecordData($record) {

		// An empty column (a record that never had overrides, or a host where the field is hidden)
		// decodes to null, and count(null) is a TypeError.
		$overrides = json_decode((string)($record->{$this->propertyName} ?? ''), true);
		$count = is_array($overrides) ? count($overrides) : 0;

		if ($count == 0) {
			return 'No overrides';
		}
		elseif ($count == 1) {
			return '1 override';
		}
		else {
			return $count . ' overrides';
		}

	}

	/**
	 * Takes the prop's JSON from the data it has and returns an array with overrides (weeds out overrides for groups
	 * that no longer exist).
	 * @return array
	 */
	public function getOverrides() {

		// An empty column decodes to null: no overrides. (Magento's answer form 500'd on it in developer
		// mode - the field is hidden there, but the form still builds it.)
		$overrides = json_decode((string)($this->data->{$this->propertyName} ?? ''), true);
		if (!is_array($overrides)) {
			return array();
		}
		$groups = $this->getCustomerGroups();

		$overridesToKeep = array();
		foreach ($overrides as $override) {
			// This weeds out overrides for groups that do not exist anymore.
			if (empty($groups[$override['group_id']])) {
				continue;
			}

			$overridesToKeep[] = $override;

		}

		return $overridesToKeep;

	}

	/**
	 * Helper function for admin template. Gives you an array with all customer group records with IDs as keys.
	 * @return object[]
	 */
	protected function getCustomerGroups() {
		$groups = KenedoModel::getModel('ConfigboxModelCustomerGroups')->getRecords(array(), array(), array('propertyName'=>'title', 'direction'=>'ASC'));
		$response = array();
		foreach ($groups as $group) {
			$response[$group->id] = $group;
		}
		return $response;
	}

	/**
	 * Helper fucntion for admin template. Gives you the label of the property that gets overridden.
	 * @return string
	 */
	protected function getOverrideLabel() {

		$propName = $this->getPropertyDefinition('overridePropertyName');
		$props = $this->model->getEffectivePropertyDefinitions();
		if (!empty($props[$propName]['label'])) {
			return $props[$propName]['label'];
		}
		else {
			return '';
		}

	}


	/**
	 * The serialised group price overrides outgrew a varchar - stored as TEXT.
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'text';
	}

}
