<?php

namespace Rovexo\CbxCore\Payment\Views\Admin;

use ConfigboxPaymentEvents;
use ConfigboxPaymentRegistry;
use ConfigboxPaymentService;
use ConfigboxPaymentUrls;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentView as ConfigboxViewAdminpayment;

use function number_format;

/**
 * One payment, told honestly: the row, the money, the provider references, and the FULL event
 * timeline — every API call, webhook (verified and refused), state change and admin action. This
 * page is the payments logging UI; a support case is answered by reading it top to bottom.
 */
#[LegacyName('ConfigboxViewAdminpayment')]
class PaymentView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpayment';

	public $component = 'com_configbox';
	public $controllerName = 'adminpayments';

	/** @var object The #__cbx_classic_payments row */
	public $payment;

	/** @var object[] The timeline, oldest first */
	public $events = array();

	/** @var string Human amount, e.g. "EUR 118.50" */
	public $amountDisplay = '';

	/** @var bool Whether the provider supports polling (shows the Check-with-provider button) */
	public $canPoll = false;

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

	/**
	 * The action buttons (settle/fail/poll/note) are call-read-decide mutations in JS.
	 *
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminPayments::initPaymentOnce';
		return $calls;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminPayments::initPaymentEach';
		return $calls;
	}

	function display() {

		$paymentId = KRequest::getInt('id', 0);

		$this->payment = ConfigboxPaymentService::getPayment($paymentId);
		$this->events = ConfigboxPaymentEvents::getTimeline($paymentId);
		$this->amountDisplay = $this->payment->currency.' '
			.number_format(ConfigboxPaymentUrls::toMajor($this->payment->amount_minor, $this->payment->currency), 2);

		try {
			$this->canPoll = ConfigboxPaymentRegistry::getProvider($this->payment->provider)->supportsPolling();
		}
		catch (Exception $e) {
			$this->canPoll = false; // provider gone from the codebase; the ledger still shows history
		}

		$this->renderView();

	}

}
