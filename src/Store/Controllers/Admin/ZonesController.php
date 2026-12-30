<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\ZonesController as ConfigboxControllerAdminzones;
use Rovexo\CbxCore\Store\Models\ZonesModel as ConfigboxModelZones;
use Rovexo\CbxCore\Store\Views\Admin\ZonesView as ConfigboxViewAdminzones;
use Rovexo\CbxCore\Store\Views\Admin\ZoneView as ConfigboxViewAdminzone;

#[LegacyName('ConfigboxControllerAdminzones')]
class ZonesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminzones';

	/**
	 * @return ConfigboxModelZones
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelZones');
	}

	/**
	 * @return ConfigboxViewAdminzones
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminzones
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminzones');
	}

	/**
	 * @return ConfigboxViewAdminzone
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminzone');
	}

}
