<?php

namespace Rovexo\CbxCore\Sales\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\DealStagesModel as ConfigboxModelDealstages;
use Rovexo\CbxCore\Sales\Views\Admin\DealStagesView as ConfigboxViewAdmindealstages;

#[LegacyName('ConfigboxViewAdmindealstages')]
class DealStagesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admindealstages';

	public $component = 'com_configbox';
	public $controllerName = 'admindealstages';

	/**
	 * @return ConfigboxModelDealstages
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDealstages');
	}

	function getPageTitle() {
		return KText::_('DEAL_STAGES_TITLE', 'Deal stages');
	}

}
