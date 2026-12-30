<?php

namespace Rovexo\CbxCore\Payment\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Payment\Controllers\Admin\PaymentProvidersController as ConfigboxControllerAdminpaymentproviders;
use Rovexo\CbxCore\Payment\Models\PaymentProviderModel as ConfigboxModelPaymentProvider;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentProvidersView as ConfigboxViewAdminpaymentproviders;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentProviderView as ConfigboxViewAdminpaymentprovider;

/**
 * ConfigboxControllerAdminpaymentproviders — admin CRUD controller for Commerce 2 payment providers.
 * Metadata-driven Kenedo admin controller (list + form rendered from ConfigboxModelPaymentProvider's
 * getPropertyDefinitions()). A row binds a pluggable provider (payment_providers/<key>/) to per-shop config.
 */
#[LegacyName('ConfigboxControllerAdminpaymentproviders')]
class PaymentProvidersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpaymentproviders';

	/** @return ConfigboxModelPaymentProvider */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPaymentProvider');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewAdminpaymentproviders */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminpaymentproviders');
	}

	/** @return ConfigboxViewAdminpaymentprovider */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpaymentprovider');
	}

}
