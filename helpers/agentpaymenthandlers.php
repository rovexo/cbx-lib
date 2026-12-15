<?php
defined('CB_VALID_ENTRY') or die();

/**
 * WHICH PAYMENT HANDLERS THE STORE OFFERS AI AGENTS - derived, never configured by hand.
 *
 * A payment handler is how a commerce protocol names a way to pay: the agent platform reads the
 * handlers in the store's discovery documents and checkout responses, produces a credential for one of
 * them, and completes the checkout with it. This class derives the list from the store's published,
 * configured Commerce 2 payment providers that can charge delegated credentials
 * (Commerce2DelegatedPaymentProvider) - so the settings page, /.well-known/acp.json, the ACP sessions,
 * /.well-known/ucp and the UCP checkouts all say the same, and a provider that is unpublished or loses
 * a key disappears from all of them at once.
 *
 *   ACP  dev.acp.tokenized.card    one per provider that takes the delegated payment tokens its PSP
 *                                  issues (Stripe: Shared Payment Tokens; Adyen: the ACP vault token).
 *                                  `psp` and `config.merchant_id` tell the agent where to tokenize.
 *   UCP  com.stripe.payments       Stripe's own handler (Shared Payment Tokens), for Stripe providers
 *                                  with a business profile.
 *        com.google.pay            Google Pay, tokenized for the first provider that takes Google Pay
 *                                  tokens (the gateway can only be one).
 *        <store>.network_token     a card network's agentic token (Visa Intelligent Commerce,
 *                                  Mastercard Agent Pay) with its cryptogram - only when the store
 *                                  switched it on: taking card data puts it in PCI DSS scope.
 *
 * Invoice (purchase order number) is not here: it needs no provider (ConfigboxAgentCommerceAcp::
 * invoiceHandler(), ConfigboxAgentCommerceUcp::paymentHandlers()).
 *
 * @see Commerce2DelegatedPaymentProvider, docs/technical/com_configbox_agent_commerce_protocols.md
 */
class ConfigboxAgentPaymentHandlers {

	const ACP_CARD = 'dev.acp.tokenized.card';
	const UCP_STRIPE = 'com.stripe.payments';
	const UCP_GOOGLE_PAY = 'com.google.pay';

	const ACP_HANDLER_VERSION = '2026-04-17';
	const STRIPE_HANDLER_VERSION = '2026-06-25';
	const GOOGLE_PAY_HANDLER_VERSION = '2026-01-23';

	/** @var array|null per request */
	protected static $memo = null;

	/** @return bool The store's switch: agents may pay with a credential (default on) */
	public static function isEnabled() {
		// Only an explicit 0 switches it off (an emptied setting reads '' - the default applies).
		return ((string) ConfigboxCommerce2Settings::get('agent_card_payments', '1') !== '0');
	}

	/** @return bool Whether network tokens with cryptograms are taken directly (PCI DSS scope; default off) */
	public static function acceptsNetworkTokens() {
		return ((string) ConfigboxCommerce2Settings::get('agent_network_tokens', '0') === '1');
	}

	/** @return string The store's Google Pay merchant id (Google Pay & Wallet Console) */
	public static function getGooglePayMerchantId() {
		return trim((string) ConfigboxCommerce2Settings::get('google_pay_merchant_id', ''));
	}

	public static function reset() {
		self::$memo = null;
	}

	/**
	 * @param string $protocol acp | ucp
	 * @return array[] {id, name, version, type, protocol, providerKey, providerRow, psp, title, config}
	 */
	public static function getOffered($protocol) {

		if (self::$memo === null) {
			self::$memo = self::derive();
		}

		$out = array();
		foreach (self::$memo as $entry) {
			if ($entry['protocol'] === $protocol) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * @return array[] Every handler of every protocol
	 */
	protected static function derive() {

		// Where the host runs checkout (Magento) the order is the host's: money taken through ConfigBox's
		// providers would leave it unpaid there. Agents order on invoice.
		if (!self::isEnabled() || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return array();
		}

		try {
			$rows = KenedoModel::getModel('ConfigboxModelPaymentProvider')->getEnabledProviders(true);
		}
		catch (Throwable $e) {
			KLog::log('Agent payment handlers: the payment providers could not be read: '.$e->getMessage(), 'warning');
			return array();
		}

		$out = array();
		$seenKeys = array();
		$googlePay = false;
		$networkToken = false;
		$reverse = ConfigboxAgentCommerceAcp::reverseDomain();

		foreach ($rows as $row) {

			$provider = Commerce2PaymentProviderRegistry::getProvider((string) $row->provider_key);

			if (($provider instanceof Commerce2DelegatedPaymentProvider) == false || isset($seenKeys[$row->provider_key])) {
				continue;
			}
			$seenKeys[$row->provider_key] = true;

			$settings = Commerce2PaymentService::settingsOf($row);
			$settings->set('__test_mode', (string) (int) $row->test_mode);
			$types = $provider->getDelegatedCredentialTypes($settings);
			$key = (string) $row->provider_key;
			$base = array('providerKey' => $key, 'providerRow' => $row, 'title' => (string) ($row->title ?: $provider->getTitle()));

			if (in_array(Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN, $types, true)) {

				$config = $provider->getDelegatedHandlerConfig(Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN, $settings);
				$psp = (string) ($config['psp'] ?? $key);

				$out[] = $base + array(
					'id' => 'card_'.$key, 'name' => self::ACP_CARD, 'version' => self::ACP_HANDLER_VERSION,
					'type' => Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN, 'protocol' => ConfigboxAgentCommerce::PROTOCOL_ACP,
					'psp' => $psp, 'config' => $config,
				);

				// Stripe has a UCP handler of its own for its tokens - it needs the business profile.
				if ($psp === 'stripe' && !empty($config['business_profile'])) {
					$out[] = $base + array(
						'id' => 'stripe_'.$key, 'name' => self::UCP_STRIPE, 'version' => self::STRIPE_HANDLER_VERSION,
						'type' => Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN, 'protocol' => ConfigboxAgentCommerce::PROTOCOL_UCP,
						'psp' => $psp, 'config' => array('environment' => $row->test_mode ? 'testmode' : 'livemode', 'business_profile' => (string) $config['business_profile']),
					);
				}
			}

			// One Google Pay handler: its tokens are encrypted for exactly one gateway.
			if (!$googlePay && in_array(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY, $types, true)) {
				$googlePay = true;
				$config = $provider->getDelegatedHandlerConfig(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY, $settings);
				$out[] = $base + array(
					'id' => 'gpay_'.$key, 'name' => self::UCP_GOOGLE_PAY, 'version' => self::GOOGLE_PAY_HANDLER_VERSION,
					'type' => Commerce2DelegatedCredential::TYPE_GOOGLE_PAY, 'protocol' => ConfigboxAgentCommerce::PROTOCOL_UCP,
					'psp' => (string) ($config['gateway'] ?? $key), 'config' => self::googlePayConfig($config, (bool) $row->test_mode),
				);
			}

			if (!$networkToken && self::acceptsNetworkTokens() && in_array(Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN, $types, true)) {
				$networkToken = true;
				$config = $provider->getDelegatedHandlerConfig(Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN, $settings);
				$out[] = $base + array(
					'id' => 'ntok_'.$key, 'name' => $reverse.'.network_token', 'version' => ConfigboxAgentCommerceUcp::VERSION,
					'type' => Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN, 'protocol' => ConfigboxAgentCommerce::PROTOCOL_UCP,
					'psp' => (string) ($config['psp'] ?? $key),
					'config' => array('accepted_networks' => array('visa', 'mastercard', 'amex', 'discover'), 'cryptogram_required' => true, 'environment' => $row->test_mode ? 'TEST' : 'PRODUCTION'),
				);
			}
		}

		return $out;
	}

	/**
	 * The com.google.pay handler config (Google Pay's PaymentDataRequest, snake_case; the gateway's
	 * parameters keep Google's own casing).
	 *
	 * @param array $gateway {gateway, gateway_merchant_id, parameters?}
	 * @param bool  $testMode
	 * @return array
	 */
	protected static function googlePayConfig(array $gateway, $testMode) {

		$parameters = isset($gateway['parameters']) && is_array($gateway['parameters'])
			? $gateway['parameters']
			: array('gateway' => (string) ($gateway['gateway'] ?? ''), 'gatewayMerchantId' => (string) ($gateway['gateway_merchant_id'] ?? ''));

		$store = ConfigboxStoreHelper::getStoreRecord();
		$merchantInfo = array(
			'merchant_name'   => ($store && !empty($store->shopname)) ? (string) $store->shopname : (string) parse_url(KenedoPlatform::p()->getUrlBase(), PHP_URL_HOST),
			'merchant_origin' => (string) parse_url(KenedoPlatform::p()->getUrlBase(), PHP_URL_HOST),
		);
		if (self::getGooglePayMerchantId() !== '') {
			$merchantInfo['merchant_id'] = self::getGooglePayMerchantId();
		}

		return array(
			'api_version'       => 2,
			'api_version_minor' => 0,
			'environment'       => $testMode ? 'TEST' : 'PRODUCTION',
			'merchant_info'     => $merchantInfo,
			'allowed_payment_methods' => array(array(
				'type'       => 'CARD',
				'parameters' => array(
					'allowed_auth_methods'       => array('PAN_ONLY', 'CRYPTOGRAM_3DS'),
					'allowed_card_networks'      => array('AMEX', 'DISCOVER', 'JCB', 'MASTERCARD', 'VISA'),
					'billing_address_required'   => true,
					'billing_address_parameters' => array('format' => 'FULL'),
				),
				'tokenization_specification' => array('type' => 'PAYMENT_GATEWAY', 'parameters' => $parameters),
			)),
		);
	}

	/**
	 * The handler an agent named: by id, else by name (a platform may send the handler's name).
	 *
	 * @param string     $protocol
	 * @param string     $handlerId
	 * @param array|null $instrument
	 * @return array|null
	 */
	public static function find($protocol, $handlerId, $instrument = null) {

		$offered = self::getOffered($protocol);

		foreach ($offered as $entry) {
			if ($handlerId !== '' && ($entry['id'] === $handlerId || $entry['name'] === $handlerId)) {
				return $entry;
			}
		}

		// ACP's older flat form names no handler: a token for the only card handler there is.
		if ($handlerId === '' && $protocol === ConfigboxAgentCommerce::PROTOCOL_ACP && count($offered) === 1) {
			return $offered[0];
		}

		return null;
	}

	/**
	 * Reads the credential out of the protocol's instrument.
	 *
	 * @param string $protocol
	 * @param array  $handler A find() entry
	 * @param array  $payment {instrument, billing?}
	 * @return Commerce2DelegatedCredential
	 * @throws ConfigboxAgentCommerceError invalid when the instrument lacks what the handler needs
	 */
	public static function readCredential($protocol, array $handler, array $payment) {

		$instrument = (isset($payment['instrument']) && is_array($payment['instrument'])) ? $payment['instrument'] : array();
		$credentialIn = (isset($instrument['credential']) && is_array($instrument['credential'])) ? $instrument['credential'] : array();
		$param = ($protocol === ConfigboxAgentCommerce::PROTOCOL_UCP) ? '$.payment.instruments[0].credential' : '$.payment_data.instrument.credential';

		$credential = new Commerce2DelegatedCredential();
		$credential->type = $handler['type'];
		$credential->handlerId = $handler['id'];
		$credential->protocol = $protocol;

		// ACP's older flat form: {type: vault_token, token} directly in payment_data.
		$token = isset($credentialIn['token']) ? $credentialIn['token'] : (isset($instrument['token']) ? $instrument['token'] : '');
		$credential->token = is_string($token) ? trim($token) : (is_array($token) ? json_encode($token) : '');

		$display = isset($instrument['display']) && is_array($instrument['display']) ? $instrument['display'] : array();
		$credential->brand = mb_substr((string) ($display['brand'] ?? ($instrument['brand'] ?? '')), 0, 30);
		$credential->last4 = preg_replace('/[^0-9]/', '', (string) ($display['last_digits'] ?? ($instrument['last4'] ?? '')));

		if ($handler['type'] === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN) {
			$credential->number = preg_replace('/[^0-9]/', '', (string) ($credentialIn['number'] ?? $credential->token));
			$credential->token = '';
			$credential->expMonth = str_pad((string) (int) ($credentialIn['expiry_month'] ?? ($credentialIn['exp_month'] ?? 0)), 2, '0', STR_PAD_LEFT);
			$credential->expYear = (string) (int) ($credentialIn['expiry_year'] ?? ($credentialIn['exp_year'] ?? 0));
			$credential->cryptogram = trim((string) ($credentialIn['cryptogram'] ?? ''));
			$credential->eci = preg_replace('/[^0-9]/', '', (string) ($credentialIn['eci'] ?? ($credentialIn['eci_value'] ?? '')));
			$credential->network = strtolower((string) ($credentialIn['network'] ?? $credential->brand));
			$credential->tokenRequestorId = (string) ($credentialIn['token_requestor_id'] ?? '');
			if (strlen($credential->number) < 13 || (int) $credential->expYear < 2000 || $credential->cryptogram === '') {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'A network token needs number, expiry_month, expiry_year and cryptogram.', $param);
			}
		}
		elseif ($credential->token === '') {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'missing', 'The payment instrument has no credential token.', $param);
		}

		// ACP: the allowance the agent platform's PSP scoped the token to (when the agent sends it along).
		if (isset($payment['allowance']) && is_array($payment['allowance'])) {
			$credential->allowance = $payment['allowance'];
		}

		$billing = isset($payment['billing']) && is_array($payment['billing']) ? $payment['billing'] : (isset($instrument['billing_address']) && is_array($instrument['billing_address']) ? $instrument['billing_address'] : null);
		$credential->billing = $billing;

		return $credential;
	}

	/**
	 * GET /cbx-api/acp/handlers/card(.json): the card handler's config and instrument schema.
	 *
	 * @return array
	 */
	public static function cardHandlerSpec() {
		return array(
			'name'        => self::ACP_CARD,
			'title'       => 'Card, tokenized by the store\'s payment service provider',
			'description' => 'Tokenize the buyer\'s card with the delegate_payment endpoint of the handler\'s psp, scoped to config.merchant_id, the checkout session and its total; then complete with payment_data {"handler_id": "<id>", "instrument": {"type": "card", "credential": {"type": "spt", "token": "<token>"}}, "billing_address": {...}}. The order is placed and charged at once; a declined card leaves it placed and waiting for payment (complete again with another token). Where the issuer wants 3-D Secure, the session becomes requires_escalation with continue_url, where the buyer confirms.',
			'config'      => array(
				'type'       => 'object',
				'properties' => array(
					'psp'         => array('type' => 'string'),
					'merchant_id' => array('type' => 'string', 'description' => 'The store\'s account at the PSP the token must be scoped to.'),
					'environment' => array('type' => 'string', 'enum' => array('test', 'production')),
				),
			),
			'instrument'  => array(
				'type'       => 'object',
				'required'   => array('type', 'credential'),
				'properties' => array(
					'type'       => array('const' => 'card'),
					'credential' => array(
						'type'       => 'object',
						'required'   => array('type', 'token'),
						'properties' => array('type' => array('type' => 'string', 'examples' => array('spt', 'vault_token')), 'token' => array('type' => 'string')),
					),
				),
			),
		);
	}

	/**
	 * GET /cbx-api/ucp/handlers/network_token(.json): the store's handler for card network agent tokens.
	 *
	 * @return array
	 */
	public static function networkTokenHandlerSpec() {
		return array(
			'name'        => ConfigboxAgentCommerceAcp::reverseDomain().'.network_token',
			'title'       => 'Card network agent token (Visa Intelligent Commerce, Mastercard Agent Pay)',
			'description' => 'A network token the card network issued for this agent and purchase, with its one-time cryptogram. Send one instrument: {"handler_id": "<id>", "type": "card", "display": {"brand": "visa", "last_digits": "4242"}, "credential": {"type": "network_token", "number": "<token PAN>", "expiry_month": 12, "expiry_year": 2030, "cryptogram": "<TAVV/UCAF>", "eci": "07", "network": "visa", "token_requestor_id": "<id>"}}. The store charges it through its payment service provider at once.',
			'instrument'  => array(
				'type'       => 'object',
				'required'   => array('handler_id', 'type', 'credential'),
				'properties' => array(
					'type'       => array('const' => 'card'),
					'credential' => array(
						'type'       => 'object',
						'required'   => array('type', 'number', 'expiry_month', 'expiry_year', 'cryptogram'),
						'properties' => array(
							'type'               => array('const' => 'network_token'),
							'number'             => array('type' => 'string', 'pattern' => '^[0-9]{13,19}$'),
							'expiry_month'       => array('type' => 'integer', 'minimum' => 1, 'maximum' => 12),
							'expiry_year'        => array('type' => 'integer'),
							'cryptogram'         => array('type' => 'string'),
							'eci'                => array('type' => 'string'),
							'network'            => array('type' => 'string', 'enum' => array('visa', 'mastercard', 'amex', 'discover')),
							'token_requestor_id' => array('type' => 'string'),
						),
					),
				),
			),
		);
	}

	/**
	 * For the settings page: per protocol, the handlers and the provider behind each.
	 *
	 * @return array[] {protocol, name, provider, type}
	 */
	public static function describe() {
		$out = array();
		foreach (array(ConfigboxAgentCommerce::PROTOCOL_ACP, ConfigboxAgentCommerce::PROTOCOL_UCP) as $protocol) {
			foreach (self::getOffered($protocol) as $entry) {
				$out[] = array('protocol' => $protocol, 'name' => $entry['name'], 'id' => $entry['id'], 'provider' => $entry['title'], 'type' => $entry['type'], 'psp' => $entry['psp']);
			}
		}
		return $out;
	}

	/**
	 * @param string $type Commerce2DelegatedCredential::TYPE_*
	 * @return string What it is, for people
	 */
	public static function getTypeLabel($type) {
		$labels = array(
			Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN => KText::_('AGENTPAY_TYPE_SPT', 'Delegated card token'),
			Commerce2DelegatedCredential::TYPE_GOOGLE_PAY           => KText::_('AGENTPAY_TYPE_GOOGLE_PAY', 'Google Pay'),
			Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN        => KText::_('AGENTPAY_TYPE_NETWORK_TOKEN', 'Card network agent token'),
		);
		return isset($labels[$type]) ? $labels[$type] : $type;
	}

}
