<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\AnswersModel as ConfigboxModelAnswers;
use Rovexo\CbxCore\Catalog\Views\Admin\AnswersView as ConfigboxViewAdminanswers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminanswers')]
class AnswersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminanswers';

	public $component = 'com_configbox';
	public $controllerName = 'adminanswers';

	/**
	 * @return ConfigboxModelAnswers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAnswers');
	}

	function getPageTitle() {
		return KText::_('Answers');
	}

}
