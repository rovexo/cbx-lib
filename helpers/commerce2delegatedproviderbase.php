<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A payment provider that ONLY takes AI agents' delegated payments - unless it overrides isAgentOnly() and
 * startPayment(), as PayPal does for its checkout.
 *
 * Several PSPs can charge an agent's credential server-side but have no Commerce 2 checkout integration
 * for people (their hosted pages live in the classic payments subsystem, payments/providers/, which
 * serves the classic order flow and cannot settle a Commerce 2 order). Such a provider is published like
 * any other, is never offered in the human checkout (ConfigboxModelPaymentProvider::getEnabledProviders()),
 * and declares its few settings as fields - its settings.php is one line.
 *
 * @see Commerce2DelegatedPaymentProvider
 */
abstract class Commerce2DelegatedProviderBase extends Commerce2PaymentProviderBase implements Commerce2DelegatedPaymentProvider {

	/**
	 * @return array[] name => {label: [key, English], required?: bool, type?: text|select, choices?: array, default?: string, help?: [key, English]}
	 */
	abstract protected function getFields();

	public function getSettingKeys() {
		return array_keys($this->getFields());
	}

	public function getSecretSettingKeys() {
		return array_keys(array_filter($this->getFields(), function ($field) { return !empty($field['secret']); }));
	}

	public function isConfigured($settings) {
		foreach ($this->getFields() as $name => $field) {
			if (!empty($field['required']) && trim((string) $settings->get($name, '')) === '') {
				return false;
			}
		}
		return true;
	}

	/** @return bool Never offered to people in the checkout */
	public function isAgentOnly() {
		return true;
	}

	public function startPayment(Commerce2PaymentContext $ctx) {
		return Commerce2PaymentResult::failed(KText::_('AGENTPAY_AGENT_ONLY', 'This payment method takes payments from AI agents only.'));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		return Commerce2PaymentOutcome::failed($this->getTitle().': a payment waiting for the buyer cannot be canceled through the API; it expires.');
	}

	/**
	 * The buyer is back from 3-D Secure (the store's return URL): the order's pending delegated payment,
	 * asked at the PSP (retrieveDelegated()) - never the browser's word.
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source !== Commerce2PaymentCallback::SOURCE_RETURN || !$req->orderId) {
			return Commerce2PaymentOutcome::pending(null, 'no callback for this provider');
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `order_id` = :order AND `provider_key` = :key AND `status` = 'pending' ORDER BY `id` DESC LIMIT 1",
			array('order' => (int) $req->orderId, 'key' => $this->getKey()));
		$payment = $db->loadObject();

		if (!$payment || (string) $payment->transaction_id === '') {
			return Commerce2PaymentOutcome::pending(null, 'no pending delegated payment');
		}

		$req->settings->set('__test_mode', $req->testMode ? '1' : '0');
		$outcome = $this->retrieveDelegated($payment, $req->settings, $req->params);
		if ($outcome->transactionId === null) {
			$outcome->transactionId = (string) $payment->transaction_id;
		}
		return $outcome;
	}

	/**
	 * What the PSP says about a delegated payment that waited for the buyer.
	 *
	 * @param object $payment The cbx_payment row
	 * @param object $settings
	 * @param array  $params  The return request's parameters (some PSPs send a result to redeem)
	 * @return Commerce2PaymentOutcome
	 */
	protected function retrieveDelegated($payment, $settings, array $params) {
		return Commerce2PaymentOutcome::pending((string) $payment->transaction_id, 'waiting for the provider\'s notification');
	}

	/** @return string The sentence above the settings */
	protected function getSettingsHint() {
		return KText::_('AGENTPAY_AGENT_ONLY_HINT', 'Takes payments from AI agents only (ACP, UCP) and is never shown in the checkout. Test mode uses the provider\'s sandbox.');
	}

	/**
	 * The settings form (settings.php echoes it), built like the form's own fields.
	 *
	 * @param KStorage $settings
	 * @return string
	 */
	public function renderSettings($settings) {

		$html = '<div class="commerce2-provider-settings commerce2-provider-'.hsc($this->getKey()).'">';
		$html .= '<p class="cb-provider-settings-hint">'.hsc($this->getSettingsHint()).'</p>';

		$secretState = (array) $settings->get('__secret_state', array());

		foreach ($this->getFields() as $name => $field) {
			$id = 'ps_'.$this->getKey().'_'.$name;
			if (!empty($field['secret'])) {
				$html .= Commerce2ProviderSecrets::renderField($id, $name, KText::_($field['label'][0], $field['label'][1]), $secretState[$name] ?? null, !empty($field['required']),
					!empty($field['help']) ? KText::_($field['help'][0], $field['help'][1]) : '');
				continue;
			}
			$value = (string) $settings->get($name, isset($field['default']) ? $field['default'] : '');
			$html .= '<div class="cb-field property-type-string property-name-'.hsc($name).'">';
			$html .= '<div class="property-label"><label for="'.hsc($id).'">'.hsc(KText::_($field['label'][0], $field['label'][1])).(!empty($field['required']) ? ' *' : '').'</label></div>';
			$html .= '<div class="property-body">';
			if (isset($field['type']) && $field['type'] === 'select') {
				$html .= '<select class="form-select" id="'.hsc($id).'" name="'.hsc($name).'">';
				foreach ($field['choices'] as $choice => $label) {
					$html .= '<option value="'.hsc($choice).'"'.(((string) $choice === $value) ? ' selected' : '').'>'.hsc($label).'</option>';
				}
				$html .= '</select>';
			}
			else {
				$html .= '<input class="form-control" type="text" id="'.hsc($id).'" name="'.hsc($name).'" autocomplete="off" value="'.hsc($value).'" />';
			}
			if (!empty($field['help'])) {
				$html .= '<div class="form-text">'.hsc(KText::_($field['help'][0], $field['help'][1])).'</div>';
			}
			$html .= '</div></div>';
		}

		return $html.$this->renderSettingsFooter($settings).'</div>';
	}

	/**
	 * @param KStorage $settings
	 * @return string What a provider shows below its settings, such as an address to copy
	 */
	protected function renderSettingsFooter($settings) {
		return '';
	}

	/** @return bool The provider row is in test mode (its PSP's sandbox) */
	protected static function isTest($settings) {
		return ((string) $settings->get('__test_mode', '1') !== '0');
	}

	/**
	 * JSON over HTTPS.
	 *
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected static function json($method, $url, array $headers, $payload = null) {
		$headers[] = 'Content-Type: application/json';
		$headers[] = 'Accept: application/json';
		return Commerce2DelegatedHttp::request($method, $url, $headers, ($payload === null) ? null : json_encode($payload, JSON_UNESCAPED_SLASHES));
	}

	/** @return int Minor units */
	protected static function minor($amount, $currency) {
		return Commerce2PaymentService::toMinor($amount, $currency);
	}

	/** @return string "12.30" (whole units for zero-decimal currencies) */
	protected static function major($amount, $currency) {
		return (Commerce2PaymentService::toMinor(1, $currency) === 1) ? (string) (int) round((float) $amount) : number_format((float) $amount, 2, '.', '');
	}

	/** @return Commerce2PaymentOutcome A transport failure, as a decline the agent can retry */
	protected static function unreachable(array $response, $psp) {
		return Commerce2PaymentOutcome::declined($psp.' could not be reached'.(!empty($response['error']) ? ': '.$response['error'] : '').'.', 'processing_error');
	}

	/** @return bool 2xx */
	protected static function ok(array $response) {
		return $response['status'] >= 200 && $response['status'] < 300;
	}

}
