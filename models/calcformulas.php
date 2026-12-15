<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelCalcFormulas extends KenedoModel {

	function getTableName() {
		return '#__configbox_calculation_formulas';
	}

	function getTableKey() {
		return 'id';
	}

	function getDataFromRequest() {
		$data = new stdClass;
		$data->id = KRequest::getInt('id');
		$data->calc = KRequest::getString('calc','');
		return $data;
	}

	/**
	 * Whether the request actually carries a formula.
	 *
	 * This model reads the request by hand and defines no properties, so the generic "did the caller
	 * send any of this type's fields?" check has nothing to look at. Without this it would conclude
	 * the formula was not submitted and skip storing it - which is exactly the silent data loss the
	 * check exists to prevent.
	 *
	 * @see ConfigboxModelCalculations::afterStore()
	 * @return bool
	 */
	function requestCarriesData() {
		return KRequest::getVar('calc', null) !== null;
	}

	function store($data) {

		$db = KenedoPlatform::getDb();
		$success = $db->insertObject('#__configbox_calculation_formulas', $data);

		if ($success === false) {
			throw KenedoSystemException::logged('A database error occurred while saving the calculation formula. Database error was: '.$db->getErrorMsg());
		}
		else {
			return true;
		}

	}

	function getCalculationJson($id) {

		$db = KenedoPlatform::getDb();
		$query = "SELECT `calc` FROM `#__configbox_calculation_formulas` WHERE `id` = ".intval($id);
		$db->setQuery($query);
		return $db->loadResult();

	}

	function copyAcrossProducts($sourceCalcId, $copyCalcId, $copyIds) {

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM #__configbox_calculation_formulas WHERE `id` = ".$sourceCalcId;
		$db->setQuery($query);
		$formulaData = $db->loadObject();

		$formulaData->id = $copyCalcId;
		$formulaData->calc = ConfigboxCalculation::getFormulaCopy($formulaData->calc, $copyIds);

		$db->insertObject($this->getTableName(), $formulaData, $this->getTableKey());

	}

}