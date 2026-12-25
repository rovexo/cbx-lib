<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdmintaxexemptions extends KenedoController {

	/**
	 * Refused where ConfigBox offers no tax figures (ConfigboxTaxReport::isOffered(), not on Magento 2) - the menu
	 * leaves the screen out there, and a link or bookmark does not open it either.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return ConfigboxTaxReport::isOffered() && parent::isAuthorized($task);
	}

	/**
	 * @return ConfigboxModelTaxExemptions
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxExemptions');
	}

	/**
	 * @return ConfigboxViewAdmintaxexemptions
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmintaxexemptions
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmintaxexemptions');
	}

	/**
	 * @return ConfigboxViewAdmintaxexemption
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmintaxexemption');
	}

}
