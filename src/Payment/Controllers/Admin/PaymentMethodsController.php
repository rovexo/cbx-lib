<?php

namespace Rovexo\CbxCore\Payment\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Payment\Controllers\Admin\PaymentMethodsController as ConfigboxControllerAdminpaymentmethods;
use Rovexo\CbxCore\Payment\Models\PaymentMethodsModel as ConfigboxModelPaymentMethods;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentMethodsView as ConfigboxViewAdminpaymentmethods;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentMethodView as ConfigboxViewAdminpaymentmethod;

#[LegacyName('ConfigboxControllerAdminpaymentmethods')]
class PaymentMethodsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpaymentmethods';

	/**
	 * @return ConfigboxModelPaymentMethods
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPaymentMethods');
	}

	/**
	 * @return ConfigboxViewAdminpaymentmethods
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminpaymentmethods
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminpaymentmethods');
	}

	/**
	 * @return ConfigboxViewAdminpaymentmethod
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpaymentmethod');
	}

}
