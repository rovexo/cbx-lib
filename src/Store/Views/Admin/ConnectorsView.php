<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ConnectorsModel as ConfigboxModelConnectors;
use Rovexo\CbxCore\Store\Views\Admin\ConnectorsView as ConfigboxViewAdminconnectors;

#[LegacyName('ConfigboxViewAdminconnectors')]
class ConnectorsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminconnectors';

	public $component = 'com_configbox';
	public $controllerName = 'adminconnectors';

	/**
	 * @return ConfigboxModelConnectors
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelConnectors');
	}

	function getPageTitle() {
		return KText::_('Connectors');
	}

}