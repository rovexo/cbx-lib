<?php

namespace Rovexo\CbxCore\Payment\Controllers;

use ConfigboxApiResponse;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Controllers\CommercePaymentsController as ConfigboxControllerCommercePayments;
use Rovexo\CbxCore\Payment\Models\CommercePaymentModel as ConfigboxModelCommercePayment;
use Rovexo\CbxCore\Payment\Views\CommercePaymentsView as ConfigboxViewCommercePayments;

/**
 * ConfigboxControllerCommercePayments — the back office's list of Commerce payments (#__cbx_payment): Commerce, Payments.
 *
 * Read-only, like the classic payments ledger (adminpayments): a payment exists because a customer paid or tried to,
 * and changes through Commerce2PaymentService only - so the generic write tasks are refused. Each row links to its
 * order, where the payment attempts are listed with the rest of the order.
 */
#[LegacyName('ConfigboxControllerCommercePayments')]
class CommercePaymentsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commercepayments';

	/** @return ConfigboxModelCommercePayment */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCommercePayment');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewCommercePayments */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewCommercePayments');
	}

	/** A payment has no page of its own: the list (its order is linked from it) */
	protected function getDefaultViewForm() {
		return $this->getDefaultViewList();
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix, this declaration makes the list ask for
	 * back-office access.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	/** The list changes no payment (see the class) */
	protected function refuseWrite() {
		ConfigboxApiResponse::forbidden('PAYMENT_READ_ONLY', KText::_('COMMERCE2_PAYMENTS_READ_ONLY', 'A payment cannot be edited, deleted or copied: it records what the customer and the provider did. Its order shows it with the rest of the order.'))->send();
	}

	public function store() { $this->refuseWrite(); }
	public function apply() { $this->refuseWrite(); }
	public function save() { $this->refuseWrite(); }
	public function copy() { $this->refuseWrite(); }
	public function delete() { $this->refuseWrite(); }
	public function remove() { $this->refuseWrite(); }
	public function ajaxDelete() { $this->refuseWrite(); }
	public function ajaxRemove() { $this->refuseWrite(); }
	public function publish($publish = true) { $this->refuseWrite(); }
	public function unpublish() { $this->refuseWrite(); }
	public function ajaxPublish($publish = true) { $this->refuseWrite(); }
	public function ajaxUnpublish() { $this->refuseWrite(); }
	public function storeOrdering() { $this->refuseWrite(); }

}
