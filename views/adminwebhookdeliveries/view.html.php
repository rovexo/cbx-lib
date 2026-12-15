<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminwebhookdeliveries extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminwebhookdeliveries';

	/**
	 * @return ConfigboxModelWebhookDeliveries
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelWebhookDeliveries');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/webhooks.css';
		return $urls;
	}

	function getPageTitle() {
		return KText::_('Deliveries');
	}

}
