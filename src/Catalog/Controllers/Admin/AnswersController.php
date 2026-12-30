<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\AnswersController as ConfigboxControllerAdminanswers;
use Rovexo\CbxCore\Catalog\Models\AnswersModel as ConfigboxModelAnswers;
use Rovexo\CbxCore\Catalog\Views\Admin\AnswersView as ConfigboxViewAdminanswers;
use Rovexo\CbxCore\Catalog\Views\Admin\AnswerView as ConfigboxViewAdminanswer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminanswers')]
class AnswersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminanswers';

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
