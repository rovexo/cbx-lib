<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel as ConfigboxModelWebhookDeliveries;
use Rovexo\CbxCore\Api\Views\Admin\WebhookDeliveryView as ConfigboxViewAdminwebhookdelivery;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminwebhookdelivery')]
class WebhookDeliveryView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminwebhookdelivery';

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
