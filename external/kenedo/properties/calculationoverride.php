<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyCalculationOverride extends KenedoProperty {

	/**
	 * Careful, not actually used - it's just for documentation.
	 * @var string Name of the property that gets overridden with this prop
	 */
	protected $overridePropertyName;

	function getStyleSheetUrls() {
		// The override rows reuse the calculation property's markup, so we load that property's CSS too.
		return array(
			KenedoPlatform::p()->getUrlAssets().'/css/properties/calculationOverride.css',
			KenedoPlatform::p()->getUrlAssets().'/css/properties/calculation.css',
		);
	}

	function getJsInitCallsOnce() {
		// The override rows reuse the calculation property's select/join-link handlers, so we load that module too.
		return array(
			'configbox/properties/calculationOverride::initOnce',
			'configbox/properties/calculation::initOnce',
		);
	}

	/**
	 * In here we take apart the JSON we should receive and sanitize it (Force the structure we expect and normalize
	 * the price number to english decimal symbols)
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

        if (!$this->applies($data)) {
			$data->{$this->propertyName} = json_encode(array());
			return;
        }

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
				'calculation_id' => $override['calculation_id'] ? intval($override['calculation_id']) : NULL,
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

		// An empty column decodes to null, and count(null) is a TypeError (see KenedoPropertyGroupPrice).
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

		// An empty column decodes to null: no overrides (see KenedoPropertyGroupPrice::getOverrides()).
		$overrides = json_decode((string)($this->data->{$this->propertyName} ?? ''), true);
		if (!is_array($overrides)) {
			return array();
		}
		$groups = $this->getCustomerGroups();
		$calcs = $this->getCalculations();

		$overridesToKeep = array();
		foreach ($overrides as $override) {

			// This weeds out overrides for groups that do not exist anymore.
			if (empty($groups[$override['group_id']])) {
				continue;
			}

			// This weeds out overrides using calculations that do not exist anymore.
			if ($override['calculation_id'] && empty($calcs[$override['calculation_id']])) {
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
	 * The product of the question or answer being edited, read from the tables: the calculations offered are that
	 * product's, also while the product, page, question or answer is not published (ConfigboxAssignmentsHelper would
	 * know none of them then, and the picker offered the calculations of every product instead).
	 *
	 * @param object $data The record of the form
	 * @return int 0 for a record not on a page yet
	 */
	protected function getProductIdOfRecord($data) {

		$db = KenedoPlatform::getDb();

		if (!empty($data->question_id)) {
			$db->setPreparedQuery("
				SELECT p.`product_id`
				FROM `#__configbox_questions` AS q
				INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
				WHERE q.`id` = :id", array('id' => (int) $data->question_id));
			return (int) $db->loadResult();
		}

		if (!empty($data->page_id)) {
			$db->setPreparedQuery("SELECT `product_id` FROM `#__configbox_pages` WHERE `id` = :id", array('id' => (int) $data->page_id));
			return (int) $db->loadResult();
		}

		return 0;

	}

	protected function getCalculations($productId = NULL) {

		// If we got a product ID, we load only that product's calculations. Here we prepare the filter instruction
		$filter = ($productId) ? array('calculations.product_id' => $productId) : array();

		$model = KenedoModel::getModel('ConfigboxModelCalculations');
		$calcs = $model->getRecords($filter, array(), array('propertyName' => 'name', 'direction' => 'ASC'));

		$response = array();
		foreach ($calcs as $calc) {
			$response[$calc->id] = $calc;
		}
		return $response;

	}

	protected function getCalculationsDropdownOptions($productId = NULL) {

		$options = array();

		$propName = $this->getPropertyDefinition('overridePropertyName');
		$props = $this->model->getEffectivePropertyDefinitions();
		if (!empty($props[$propName]['defaultlabel'])) {
			$options[0] = $props[$propName]['defaultlabel'];
		}
		else {
			$options[0] = KText::_('No calculation');
		}

		$calcs = $this->getCalculations($productId);

		foreach ($calcs as $calc) {
			$options[$calc->id] = $calc->name;
		}

		return $options;


	}

	function copyOverrides($record, $copyIds) {

		$overrides = $record->{$this->propertyName};

		// If we got no override, no copying needed
		if ($overrides == '' || $overrides === '[]') {
			return;
		}

		$overrides = json_decode($record->{$this->propertyName}, true);

		$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');

		foreach ($overrides as &$override) {
			if ($override['calculation_id'] === NULL || $override['calculation_id'] === 0) {
				// Normalize any zeros to nulls
				$override['calculation_id'] = NULL;
				continue;
			}

			$override['calculation_id'] = $calcModel->copyAcrossProducts($override['calculation_id'], $copyIds);

		}

		$overrides = json_encode($overrides);

		$db = KenedoPlatform::getDb();

		if ($this->getPropertyDefinition('storeExternally')) {
			$tableName = $this->getPropertyDefinition('foreignTableName');
			$tableKeyCol = $this->getPropertyDefinition('foreignTableKey');
		}
		else {
			$tableName = $this->model->getTableName();
			$tableKeyCol = $this->model->getTableKey();
		}

		$columnName = $this->getTableColumnName();

		$query = "
		UPDATE `".$tableName."`
		SET `".$columnName."` = '".$db->getEscaped($overrides)."'
		WHERE `".$tableKeyCol."` = ".intval($record->{$this->model->getTableKey()})."
		";
		$db->setQuery($query);
		$db->query();

	}


	/**
	 * The serialised calculation overrides outgrew a varchar - stored as TEXT.
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'text';
	}

}
