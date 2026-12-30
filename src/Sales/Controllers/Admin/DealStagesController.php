<?php

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\Admin\DealStagesController as ConfigboxControllerAdmindealstages;
use Rovexo\CbxCore\Sales\Models\DealStagesModel as ConfigboxModelDealstages;
use Rovexo\CbxCore\Sales\Views\Admin\DealStagesView as ConfigboxViewAdmindealstages;
use Rovexo\CbxCore\Sales\Views\Admin\DealStageView as ConfigboxViewAdmindealstage;

#[LegacyName('ConfigboxControllerAdmindealstages')]
class DealStagesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admindealstages';

	/**
	 * @return ConfigboxModelDealstages
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDealstages');
	}

	/**
	 * @return ConfigboxViewAdmindealstages
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmindealstages
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmindealstages');
	}

	/**
	 * @return ConfigboxViewAdmindealstage
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmindealstage');
	}
	
}
