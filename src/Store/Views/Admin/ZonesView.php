<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ZonesModel as ConfigboxModelZones;
use Rovexo\CbxCore\Store\Views\Admin\ZonesView as ConfigboxViewAdminzones;

#[LegacyName('ConfigboxViewAdminzones')]
class ZonesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminzones';

	public $component = 'com_configbox';
	public $controllerName = 'adminzones';

	/**
	 * @return ConfigboxModelZones
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelZones');
	}

	function getPageTitle() {
		return KText::_('Zones');
	}

}
