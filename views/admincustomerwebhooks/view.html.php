<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Customer webhooks (Automation): every webhook a customer or sales partner person set up for
 * themselves, with its owner, address, events, state and last delivery - to pause, switch on again
 * or delete. @see ConfigboxCustomerWebhooks
 */
class ConfigboxViewAdmincustomerwebhooks extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admincustomerwebhooks';

	/** @var object[] ConfigboxCustomerWebhooks::getAll() */
	public $webhooks = array();

	/** @var array key => label, every event a customer webhook may hold */
	public $eventLabels = array();

	/** @var bool Whether the store lets customers have webhooks */
	public $enabled = true;

	/** @var int */
	public $max = 0;

	/** @var string The Settings screen, opened at the AI agents group */
	public $urlSettings = '';

	/** @var string The store's own webhooks */
	public $urlStoreWebhooks = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('CWH_ADMIN_TITLE', 'Customer webhooks');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/webhooks.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/admincustomerwebhooks::init';
		return $calls;
	}

	function prepareTemplateVars() {

		// Customer webhooks are always queued: without the scheduled delivery nothing reaches them.
		$this->contentAfterTitle = ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_WEBHOOKS_DELIVER);
		$this->webhooks = ConfigboxCustomerWebhooks::getAll();
		$this->enabled = ConfigboxCustomerWebhooks::isEnabled();
		$this->max = ConfigboxCustomerWebhooks::getMax();

		foreach (ConfigboxCustomerWebhooks::getEvents(true) as $key => $event) {
			$this->eventLabels[$key] = $event['label'];
		}

		$this->urlSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('agent_start');
		$this->urlStoreWebhooks = KLink::getRoute('index.php?option=com_configbox&controller=adminwebhooks', false);
	}

}
