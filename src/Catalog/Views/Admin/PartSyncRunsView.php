<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel as ConfigboxModelPartSyncRuns;
use Rovexo\CbxCore\Catalog\Views\Admin\PartSyncRunsView as ConfigboxViewAdminpartsyncruns;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminpartsyncruns')]
class PartSyncRunsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpartsyncruns';

	public $component = 'com_configbox';
	public $controllerName = 'adminpartsyncruns';

	/**
	 * @return ConfigboxModelPartSyncRuns
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartSyncRuns');
	}

	function getPageTitle() {
		return KText::_('Import runs');
	}

}
