<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderBanktransfer — advance bank transfer (offline). The buyer places the order (pending/unpaid)
 * and is shown the shop's bank details + a payment reference (the order number) on the confirmation page; an
 * operator marks the order paid once the transfer arrives.
 *
 * Demonstrates the ACTION_DISPLAY flow (offline instructions) and a provider with typed settings.
 */
class Commerce2ProviderBanktransfer extends Commerce2PaymentProviderBase {

	public function getKey() {
		return 'banktransfer';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_BANKTRANSFER_TITLE');
	}

	public function getSettingKeys() {
		return array('account_holder', 'iban', 'bic', 'bank_name', 'instructions');
	}

	public function isConfigured($settings) {
		// Need at least an IBAN (or free-text instructions) to be useful.
		return trim((string) $settings->get('iban', '')) !== '' || trim((string) $settings->get('instructions', '')) !== '';
	}

	public function isOffline() {
		return true;
	}

	public function startPayment(Commerce2PaymentContext $ctx) {

		$s = $ctx->settings;
		$rows = array();
		$add = function($labelKey, $value) use (&$rows) {
			$value = trim((string) $value);
			if ($value !== '') {
				$rows[] = '<div class="commerce2-bank-row"><span class="commerce2-bank-label">'.hsc(KText::_($labelKey)).'</span><span class="commerce2-bank-value">'.hsc($value).'</span></div>';
			}
		};

		$add('COMMERCE2_PAYMENT_BANK_HOLDER', $s->get('account_holder', ''));
		// In groups of four, as people read it (new orders: the details are kept with the order as they were)
		$add('COMMERCE2_PAYMENT_BANK_IBAN', ConfigboxPaymentUrls::formatIban($s->get('iban', '')));
		$add('COMMERCE2_PAYMENT_BANK_BIC', $s->get('bic', ''));
		$add('COMMERCE2_PAYMENT_BANK_NAME', $s->get('bank_name', ''));
		// The order number is the payment reference — critical for reconciliation.
		$add('COMMERCE2_PAYMENT_BANK_REFERENCE', $ctx->orderNumber);
		// In the order's currency, not the visitor's
		$add('COMMERCE2_LABEL_TOTAL_GROSS', cbdocprice($ctx->amount, (string) $ctx->currency));

		$html = '<div class="commerce2-bank-details">';
		$freeText = trim((string) $s->get('instructions', ''));
		if ($freeText !== '') {
			$html .= '<p class="commerce2-bank-intro">'.hsc($freeText).'</p>';
		}
		$html .= implode('', $rows).'</div>';

		return Commerce2PaymentResult::display($html, 'pending');
	}

	public function handleCallback(Commerce2PaymentCallback $req) {
		// Offline: reconciled manually (operator marks paid). No automated callback.
		return Commerce2PaymentOutcome::pending(null, 'bank transfer is reconciled manually');
	}

}
