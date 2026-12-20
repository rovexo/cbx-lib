<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderInvoice — "Pay on invoice" (offline). The real version of the checkout's original mock:
 * placing the order settles nothing — the order is created pending/unpaid and the shop bills by invoice
 * afterwards (an operator marks it paid when the invoice clears, or a future reconciliation does).
 *
 * The simplest possible provider (extends the base for the no-op defaults) — no redirect, no card entry.
 */
class Commerce2ProviderInvoice extends Commerce2PaymentProviderBase {

	public function getKey() {
		return 'invoice';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_INVOICE_TITLE');
	}

	public function isOffline() {
		return true;
	}

	/**
	 * The order's page says how the customer pays: the store sends an invoice. A store changes the sentence with the
	 * text key COMMERCE2_PAYMENT_INVOICE_PLACED (overrides.ini).
	 *
	 * @param object $settings
	 * @return string
	 */
	public function getPaymentNote($settings) {
		return KText::_('COMMERCE2_PAYMENT_INVOICE_PLACED', 'We\'ll send an invoice with payment details after your order is confirmed.');
	}

	public function startPayment(Commerce2PaymentContext $ctx) {
		// Offline: the order is placed pending/unpaid; go straight to the confirmation page.
		return Commerce2PaymentResult::complete('pending', KText::_('COMMERCE2_PAYMENT_INVOICE_PLACED'));
	}

	public function handleCallback(Commerce2PaymentCallback $req) {
		// No webhook / return — an invoice is reconciled manually. Nothing to normalize.
		return Commerce2PaymentOutcome::pending(null, 'invoice has no callback');
	}

}
