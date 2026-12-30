<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\RecordController as ConfigboxControllerRecord;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\RecordView as ConfigboxViewRecord;

#[LegacyName('ConfigboxControllerRecord')]
class RecordController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'record';

	/**
	 * @return ConfigboxModelOrderrecord
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelOrderrecord');
	}

	/**
	 * @return ConfigboxViewRecord
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewRecord');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {


		$view = $this->getDefaultView();
		$orderId = $this->getDefaultModel()->getId();
		$view->orderRecord = $this->getDefaultModel()->getOrderRecord($orderId);
		$view->showProductDetails = false;
		$view->hideSkus = true;

		echo $view->getHtml();

	}
}