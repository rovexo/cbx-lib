<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminwebhookdelivery extends KenedoView {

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

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminWebhooks::initFormEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('WEBHOOK_DELIVERY_LABEL', 'Delivery');
	}

}
