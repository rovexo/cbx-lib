<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\QuestionsController as ConfigboxControllerAdminquestions;
use Rovexo\CbxCore\Catalog\Models\QuestionsModel as ConfigboxModelQuestions;
use Rovexo\CbxCore\Catalog\Views\Admin\QuestionsView as ConfigboxViewAdminquestions;
use Rovexo\CbxCore\Configurator\Views\Admin\QuestionView as ConfigboxViewAdminquestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminquestions')]
class QuestionsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminquestions';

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
