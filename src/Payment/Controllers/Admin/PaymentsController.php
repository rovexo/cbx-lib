<?php

namespace Rovexo\CbxCore\Payment\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxJsonResponse;
use ConfigboxPaymentEvents;
use ConfigboxPaymentOutcome;
use ConfigboxPaymentRegistry;
use ConfigboxPaymentService;
use ConfigboxPaymentState;
use ConfigboxUserHelper;
use Exception;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Controllers\Admin\PaymentsController as ConfigboxControllerAdminpayments;

use function trim;

/**
 * The payments ledger's controller: the auto-rendered list, the timeline detail, and the manual
 * settlement channel. Every action here goes through ConfigboxPaymentService — an admin click is a
 * settlement channel like a webhook, and lands on the timeline the same way.
 */
#[LegacyName('ConfigboxControllerAdminpayments')]
class PaymentsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpayments';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Asking the provider updates the payment.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'pollProvider' => KenedoController::GUARD_FORM,
		);
	}

	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPayments');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminpayments');
	}

	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpayment');
	}

	/**
	 * The recent-events view (docs §8) — the "what just happened" screen for webhook trouble.
	 *
	 * Through wrapViewAndDisplay, not display(): a bare display() renders the view alone, so the
	 * screen came up without the ConfigBox admin menu around it and the only way back was the
	 * browser's back button.
	 */
	function eventlog() {
		$this->wrapViewAndDisplay(KenedoView::getView('ConfigboxViewAdminpaymentlog'));
	}

	/**
	 * THE LEDGER TAKES NO WRITES THROUGH THE GENERIC TASKS. A payment row exists because
	 * money-adjacent facts happened and its timeline is the audit trail, so there is no editing, no
	 * deleting and no duplicating it - getListingTasks() offers only the jump to the event log, and
	 * the model's docblock says the same.
	 *
	 * Refused HERE, because the inherited tasks work for every class that declares getTableKey(), and
	 * this one declares it (so that the listing can link to the detail page).
	 *
	 * The way a payment DOES change is markSettled / markFailed / pollProvider / addNote below -
	 * every one of them through ConfigboxPaymentService, so it lands on the timeline and the state
	 * machine gets to refuse it.
	 *
	 * @return void
	 */
	protected function refuseLedgerWrite() {
		ConfigboxApiResponse::forbidden('PAYMENT_LEDGER_READ_ONLY', KText::_('PAYMENTS_LEDGER_READ_ONLY'))->send();
	}

	public function store() { $this->refuseLedgerWrite(); }
	public function apply() { $this->refuseLedgerWrite(); }
	public function save() { $this->refuseLedgerWrite(); }
	public function copy() { $this->refuseLedgerWrite(); }
	public function delete() { $this->refuseLedgerWrite(); }
	public function remove() { $this->refuseLedgerWrite(); }
	public function ajaxDelete() { $this->refuseLedgerWrite(); }
	public function ajaxRemove() { $this->refuseLedgerWrite(); }
	public function publish($publish = true) { $this->refuseLedgerWrite(); }
	public function unpublish() { $this->refuseLedgerWrite(); }
	public function ajaxPublish($publish = true) { $this->refuseLedgerWrite(); }
	public function ajaxUnpublish() { $this->refuseLedgerWrite(); }
	public function storeOrdering() { $this->refuseLedgerWrite(); }

	function markSettled() {
		$this->applyManual(ConfigboxPaymentState::SETTLED);
	}

	function markFailed() {
		$this->applyManual(ConfigboxPaymentState::FAILED);
	}

	function addNote() {

		if ($this->abortIfNotPermitted()) { return; }

		$paymentId = KRequest::getInt('payment_id', 0);
		$note = trim(KRequest::getString('note', ''));

		try {
			$payment = ConfigboxPaymentService::getPayment($paymentId);
			if ($note !== '') {
				ConfigboxPaymentEvents::append($paymentId, $payment->order_id, 'admin', 'note', '', '',
					$note.' — '.$this->adminName());
			}
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(true));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors(array($e->getMessage())));
		}

	}

	function pollProvider() {

		if ($this->abortIfNotPermitted()) { return; }

		$paymentId = KRequest::getInt('payment_id', 0);

		try {
			$payment = ConfigboxPaymentService::getPayment($paymentId);
			$provider = ConfigboxPaymentRegistry::getProvider($payment->provider);
			$settings = ConfigboxPaymentRegistry::getSettingsForProvider($payment->provider);
			$outcome = $provider->poll($payment, $settings);
			$fresh = ConfigboxPaymentService::applyOutcome($paymentId, $outcome, 'poll');
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(true)->setCustomData('state', $fresh->state));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors(array($e->getMessage())));
		}

	}

	protected function applyManual($state) {

		if ($this->abortIfNotPermitted()) { return; }

		$paymentId = KRequest::getInt('payment_id', 0);
		$note = trim(KRequest::getString('note', ''));

		try {
			$outcome = ConfigboxPaymentOutcome::report($state, '', null, '',
				'Manual by '.$this->adminName().($note !== '' ? ': '.$note : ''));
			$fresh = ConfigboxPaymentService::applyOutcome($paymentId, $outcome, 'admin');

			if ($fresh->state !== $state) {
				$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(false)
					->setErrors(array(KText::_('The state change was refused — see the payment timeline.'))));
				return;
			}
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(true)->setCustomData('state', $fresh->state));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors(array($e->getMessage())));
		}

	}

	protected function abortIfNotPermitted() {
		// The standard admin gate every custom admin task uses (see adminorders.php).
		if ($this->isAuthorized() == false) {
			$this->abortUnauthorized();
			return true;
		}
		return false;
	}

	protected function adminName() {
		$user = ConfigboxUserHelper::getUser();
		return $user ? trim($user->firstname.' '.$user->lastname) : 'admin';
	}

}
