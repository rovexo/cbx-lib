<?php

namespace Rovexo\CbxCore\Payment\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentLogView as ConfigboxViewAdminpaymentlog;

/**
 * The recent-events screen (payments docs §8): the last N events across ALL payments, newest
 * first — the "what just happened" view when a webhook misbehaves. Read-only by nature; every
 * row links into its payment's full timeline.
 */
#[LegacyName('ConfigboxViewAdminpaymentlog')]
class PaymentLogView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpaymentlog';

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
			 FROM `#__cbx_classic_payment_events` e
			 LEFT JOIN `#__cbx_classic_payments` p ON p.`id` = e.`payment_id`
			 ORDER BY e.`id` DESC LIMIT 150");
		$this->events = (array) $db->loadObjectList();

		$this->addViewCssClasses();
		$this->renderView();

	}

}
