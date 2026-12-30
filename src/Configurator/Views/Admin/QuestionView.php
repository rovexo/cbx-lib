<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Exception;
use Rovexo\CbxCore\Catalog\Models\QuestionsModel as ConfigboxModelQuestions;
use Rovexo\CbxCore\Configurator\Views\Admin\QuestionView as ConfigboxViewAdminquestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminquestion')]
class QuestionView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminquestion';

	public $component = 'com_configbox';
	public $controllerName = 'adminquestions';

	/**
	 * @return ConfigboxModelQuestions
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuestions');
	}

	function getPageTitle() {
		return KText::_('Question');
	}

}