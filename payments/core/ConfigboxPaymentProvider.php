<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The provider contract — the ONLY thing a PSP integration implements.
 *
 * One class per provider, in payments/providers/<key>/provider.php (or the customization dir's
 * mirror). No bridge templates, no admin PHP, no DB access: a provider declares its config fields,
 * answers begin() with what should happen next, and verifies settlement facts when asked. All state
 * lives with ConfigboxPaymentService; a provider that writes to the database is a bug.
 *
 * Money is MINOR UNITS everywhere in this subsystem. A provider converts only at its own API
 * boundary if that API wants majors (none of the shipped ones do).
 *
 * @see docs/technical/com_configbox_payments.md
 */
abstract class ConfigboxPaymentProvider {

	/** @return string Registry key, [a-z0-9_]+, stable forever (it is stored on payments). */
	abstract public function getKey();

	/** @return string Human title for admin and checkout ("Stripe", "Swiss QR-bill"). */
	abstract public function getTitle();

	/**
	 * @param KStorage $settings
	 * @return string ConfigboxPaymentFlow::REDIRECT | ONSITE | INSTRUCTIONS
	 */
	abstract public function getFlow($settings);

	/**
	 * Declarative admin form. Each field: name, type (text|secret|select|toggle|info), label,
	 * choices (selects), default, helpText, required. The payment-method form renders these — a
	 * provider never ships admin markup.
	 *
	 * `required` is ADVISORY: it renders the marker but never blocks a save — an admin parks a
	 * half-configured method deliberately, and the real enforcement is isConfigured() fail-closing
	 * the checkout offering. Declare it on exactly the fields isConfigured() checks (plus any that
	 * begin() cannot run without), so the form and the gate tell the same story.
	 *
	 * @return array[]
	 */
	abstract public function getConfigFields();

	/**
	 * Whether the method should be offered at checkout. Report the missing piece via
	 * getConfigurationProblem() rather than returning bare false when you can.
	 *
	 * @param KStorage $settings
	 * @return bool
	 */
	abstract public function isConfigured($settings);

	/** @return string '' when fine, else an admin-facing sentence naming what is missing. */
	public function getConfigurationProblem($settings) {
		return $this->isConfigured($settings) ? '' : KText::_('PAYMENTS_PROVIDER_NOT_CONFIGURED');
	}

	/**
	 * The config-form info row telling the admin which webhook URL to register at the PSP — for
	 * providers whose dashboard wants the URL configured (as opposed to those that register it
	 * per payment). The URL is THIS site's shared gateway endpoint, provider-routed; computed at
	 * render time so it is always the install's own.
	 *
	 * @return array one getConfigFields() entry
	 */
	protected function webhookUrlInfoField() {
		return array('name' => 'webhook_info', 'type' => 'info', 'label' => '',
			'helpText' => KText::sprintf('PAYMENTS_WEBHOOK_URL_INFO', ConfigboxPaymentUrls::canonicalWebhookUrl($this->getKey())));
	}

	/**
	 * The FIRST row of a provider's settings: one sentence naming WHICH of the PSP's products this
	 * integration uses and what customers pay with — so an admin never has to guess whether
	 * "Adyen" means Drop-in, Components or the hosted page, or which methods "Mollie" brings.
	 *
	 * @param string $stringKey language key of the sentence
	 * @return array one getConfigFields() entry
	 */
	protected function productInfoField($stringKey) {
		return array('name' => 'product_info', 'type' => 'info', 'label' => '',
			'helpText' => KText::_($stringKey));
	}

	public function supportsWebhook() {
		return false;
	}

	public function supportsPolling() {
		return false;
	}

	/**
	 * AMD module id for the onsite flow's page JS, or '' for providers whose flows need none.
	 * Convention: 'configbox/payments/<key>' — file assets/javascript/payments/<key>.js (component)
	 * or the same path under the customization assets for install-added providers. The module's
	 * contract (mount(container, clientConfig, hooks)) is docs/technical/com_configbox_payments.md §11.
	 *
	 * @return string
	 */
	public function getClientModuleId() {
		return '';
	}

	/**
	 * Client-side assets for the ONSITE flow (PSP JS + public config). Redirect/instructions
	 * providers return the empty default.
	 *
	 * @param KStorage $settings
	 * @return array {scripts: string[], config: array}
	 */
	public function getClientAssets($settings) {
		return array('scripts' => array(), 'config' => array());
	}

	/**
	 * Start the payment. The context carries the order, the minor amount, and ABSOLUTE plain URLs.
	 *
	 * @param ConfigboxPaymentContext $ctx
	 * @return ConfigboxPaymentStep
	 */
	abstract public function begin(ConfigboxPaymentContext $ctx);

	/**
	 * The browser came back. VERIFY against the PSP — the request is untrusted by definition.
	 *
	 * @param ConfigboxPaymentContext $ctx
	 * @param array $request query/post params as received
	 * @return ConfigboxPaymentOutcome
	 */
	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {
		return ConfigboxPaymentOutcome::none();
	}

	/**
	 * A webhook arrived on the shared endpoint. Verify authenticity FIRST (signature/HMAC/RSA),
	 * then resolve which payment it is about. Refusals are normal and logged.
	 *
	 * @param string   $rawBody
	 * @param array    $headers lower-cased header map
	 * @param KStorage $settings
	 * @return ConfigboxPaymentWebhookResult
	 */
	public function handleWebhook($rawBody, $headers, $settings) {
		return ConfigboxPaymentWebhookResult::ignored('provider has no webhook support');
	}

	/**
	 * Ask the PSP for the current truth about a pending payment (admin button + CLI sweep).
	 *
	 * @param object   $payment the #__cbx_classic_payments row
	 * @param KStorage $settings
	 * @return ConfigboxPaymentOutcome
	 */
	public function poll($payment, $settings) {
		return ConfigboxPaymentOutcome::none();
	}

}
