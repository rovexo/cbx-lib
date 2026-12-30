<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Everything a provider is allowed to know when starting or verifying a payment.
 *
 * Built by the framework, read by providers — a provider never queries the order tables. The URLs
 * are ABSOLUTE and UNENCODED (see ConfigboxPaymentUrls for why that sentence exists).
 */
class ConfigboxPaymentContext {

	public $orderId;
	public $paymentId = 0;         // set once the payment row exists
	public $orderNumber = '';
	public $amountMinor = 0;       // integer minor units
	public $currency = '';         // ISO 4217
	public $customerName = '';
	public $customerEmail = '';
	public $languageTag = '';
	public $billingCountryCode = ''; // ISO alpha-2 of the order's billing country, '' if unknown
	public $returnUrl = '';        // payments.handleReturn incl. payment id + nonce (appended at begin())
	public $cancelUrl = '';
	public $webhookUrl = '';
	/** @var KStorage the method's provider settings */
	public $settings;

	/**
	 * @param int      $orderId
	 * @param KStorage $settings
	 * @return ConfigboxPaymentContext
	 * @throws Exception when the order does not exist
	 */
	public static function forOrder($orderId, $settings) {

		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$order = $model->getOrderRecord($orderId);
		if (!$order) {
			throw new Exception('Payments: order "'.(int) $orderId.'" not found.');
		}

		$ctx = new self();
		$ctx->orderId = (int) $orderId;
		// Classic orders have no separate number column — the id IS the order number everywhere the
		// shop shows one. The MONEY is payableAmount: order total INCLUDING delivery and the payment
		// method's own surcharge, in the order's display currency — anything else under-charges.
		$ctx->orderNumber = (string) $order->id;
		$ctx->currency = strtoupper((string) $order->currency->code);
		$ctx->amountMinor = ConfigboxPaymentUrls::toMinorUnits($order->payableAmount, $ctx->currency);

		if ($ctx->amountMinor <= 0 || $ctx->currency === '') {
			// A zero-amount payment "succeeds" at every PSP and verifies against itself — the one
			// failure mode the amount check cannot catch. Refuse to start instead.
			throw new Exception('Payments: refusing to start a payment with amount '.$ctx->amountMinor.' '.$ctx->currency.' for order '.$orderId.'.');
		}
		$ctx->customerName = trim(($order->orderAddress->billing_first_name ?? '').' '.($order->orderAddress->billing_last_name ?? ''));
		$ctx->customerEmail = (string) ($order->orderAddress->billing_email ?? '');
		$ctx->languageTag = KText::getLanguageTag();
		$ctx->settings = $settings;

		// The billing country as ISO alpha-2, for PSPs that key their market on it (Klarna's
		// purchase_country, and most EU rails). Empty when the address has none - providers that
		// need it decide their own fallback.
		if (!empty($order->orderAddress->billing_country_id)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `country_2_code` FROM `#__cbx_countries` WHERE `id` = :id",
				array('id' => (int) $order->orderAddress->billing_country_id));
			$ctx->billingCountryCode = strtoupper((string) $db->loadResult());
		}

		$ctx->returnUrl  = ConfigboxPaymentUrls::absolute('index.php?option=com_configbox&controller=paymentgateway&task=handleReturn');
		$ctx->cancelUrl  = ConfigboxPaymentUrls::absolute('index.php?option=com_configbox&controller=paymentgateway&task=handleCancel');
		// The provider's messages: on the store's public address for them, where one is set (publicWebhookUrl())
		$ctx->webhookUrl = ConfigboxPaymentUrls::sharedWebhookUrl('paymentgateway', ConfigboxPaymentUrls::absolute('index.php?option=com_configbox&controller=paymentgateway&task=webhook&output_mode=view_only'));

		return $ctx;

	}

}
