<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminquestions extends KenedoController {

	/**
	 * @return ConfigboxModelQuestions
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuestions');
	}

	/**
	 * @return ConfigboxViewAdminquestions
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminquestions
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminquestions');
	}

	/**
	 * @return ConfigboxViewAdminquestion
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminquestion');
	}
	
}
