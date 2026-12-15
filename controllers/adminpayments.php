<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The payments ledger's controller: the auto-rendered list, the timeline detail, and the manual
 * settlement channel. Every action here goes through ConfigboxPaymentService — an admin click is a
 * settlement channel like a webhook, and lands on the timeline the same way.
 */
class ConfigboxControllerAdminpayments extends KenedoController {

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
	 * Refused HERE rather than left to fail, because until this class declared getTableKey() the
	 * inherited tasks were only broken by accident: KenedoModel::delete() built
	 * `DELETE FROM ... WHERE `` = 5`, which is a syntax error, and that was the whole protection.
	 * Declaring the key (so the listing can link to the detail page) made `&task=remove&ids=47`
	 * delete a settled payment and answer "Records deleted." The rule the ledger relies on now says
	 * so out loud.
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
