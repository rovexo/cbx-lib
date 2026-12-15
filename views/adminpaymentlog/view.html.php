<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The recent-events screen (payments docs §8): the last N events across ALL payments, newest
 * first — the "what just happened" view when a webhook misbehaves. Read-only by nature; every
 * row links into its payment's full timeline.
 */
class ConfigboxViewAdminpaymentlog extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpayments';

	/** @var object[] The events, newest first, each with its payment's provider joined in */
	public $events = array();

	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPayments');
	}

	/**
	 * The ledger's own screens bring their own layout — they are hand-written views, not Kenedo
	 * forms, so nothing else declares this.
	 *
	 * @return string[]
	 */
	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/payments-admin.css';
		return $urls;
	}

	function display() {

		$db = KenedoPlatform::getDb();
		$db->setQuery(
			"SELECT e.*, p.`provider` AS payment_provider
			 FROM `#__configbox_payment_events` e
			 LEFT JOIN `#__configbox_payments` p ON p.`id` = e.`payment_id`
			 ORDER BY e.`id` DESC LIMIT 150");
		$this->events = (array) $db->loadObjectList();

		$this->addViewCssClasses();
		$this->renderView();

	}

}
