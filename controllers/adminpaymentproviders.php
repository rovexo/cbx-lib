<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerAdminpaymentproviders — admin CRUD controller for Commerce 2 payment providers.
 * Metadata-driven Kenedo admin controller (list + form rendered from ConfigboxModelPaymentProvider's
 * getPropertyDefinitions()). A row binds a pluggable provider (payment_providers/<key>/) to per-shop config.
 */
class ConfigboxControllerAdminpaymentproviders extends KenedoController {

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
