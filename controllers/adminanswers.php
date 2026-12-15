<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminanswers extends KenedoController {

	/**
	 * @return ConfigboxModelAnswers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAnswers');
	}

	/**
	 * @return ConfigboxViewAdminanswers
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminanswers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminanswers');
	}

	/**
	 * @return ConfigboxViewAdminanswer
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminanswer');
	}

}
