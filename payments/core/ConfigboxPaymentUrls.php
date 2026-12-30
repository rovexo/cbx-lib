<?php
defined('CB_VALID_ENTRY') or die();

/**
 * URL, money-unit and bank-detail helpers for the payments boundary.
 *
 * absolute() exists because of a bug that shipped for years: `KLink::getRoute($url, true)`'s second
 * argument means ENCODE, not "absolute" — so the old flow handed PSPs relative, entity-encoded URLs
 * (`&amp;`). Stripe refused them outright with `url_invalid`; a laxer PSP would have sent customers
 * to a half-working address after paying. URLs that leave our process go through here, always.
 */
class ConfigboxPaymentUrls {

	/** Route an internal URL and make it absolute and PLAIN. */
	public static function absolute($internalUrl) {

		$route = KLink::getRoute($internalUrl, false);

		if (strpos($route, 'http://') === 0 || strpos($route, 'https://') === 0) {
			return $route;
		}

		// SEF gives a root-relative path, SEF-off a bare index.php?… — glue defensively.
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/'.ltrim($route, '/');

	}

	/**
	 * The webhook URL for a provider in its CANONICAL form: site base (never the admin base — this
	 * gets rendered in the admin form for dashboard registration), plain query, no SEF, no
	 * language segment. Deterministic in every context, which matters twice: the admin form
	 * displays it for registration at the PSP, and a provider that signs over the URL (Square)
	 * reconstructs it — the two must be byte-identical or verification can never pass.
	 *
	 * On a host with a path of its own for such messages (Framework\Platform\LastingEndpoints) it is that path with the
	 * provider's key. Build on the result with withParams(), and name the controller here: the address has no fixed form.
	 *
	 * @param string $providerKey
	 * @param string $controller paymentgateway (the classic checkout) | commerce2payment (Commerce)
	 * @return string
	 */
	public static function canonicalWebhookUrl($providerKey, $controller = 'paymentgateway') {

		$own = self::webhookUrlOfHost($controller);
		$url = ($own !== '') ? $own.'?' : self::siteBase().'/index.php?option=com_configbox&controller='.$controller.'&task=webhook&output_mode=view_only&';

		return self::publicWebhookUrl($url.'provider_key='.rawurlencode($providerKey));

	}

	/**
	 * The webhook URL without a provider's key, at the public address for payment messages where one is set.
	 *
	 * @param string $controller paymentgateway (the classic checkout) | commerce2payment (Commerce)
	 * @param string $routedUrl  The address the host's router gives, for the hosts without a path of their own for it
	 * @return string
	 */
	public static function sharedWebhookUrl($controller, $routedUrl) {
		$own = self::webhookUrlOfHost($controller);
		return self::publicWebhookUrl(($own !== '') ? $own : $routedUrl);
	}

	/**
	 * @param string $controller
	 * @return string Absolute, without a query; '' where the host has no path of its own for messages from outside
	 */
	protected static function webhookUrlOfHost($controller) {
		$urls = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\Urls::class);
		$path = ($urls instanceof \Rovexo\CbxCore\Framework\Platform\LastingEndpoints) ? $urls->getLastingEndpointPath($controller, 'webhook') : '';
		return ($path === '') ? '' : self::siteBase().$path;
	}

	/** The setting "Public address for payment messages" (Settings, Payment Methods) */
	const PUBLIC_ADDRESS_SETTING = 'payment_public_address';

	/**
	 * The site's own address: scheme, host and the site's base path, never the admin's, no trailing slash.
	 *
	 * @return string
	 */
	public static function siteBase() {
		$base = rtrim(KenedoPlatform::p()->getUrlBase(), '/');
		if (substr($base, -14) === '/administrator') {
			$base = substr($base, 0, -14);
		}
		return $base;
	}

	/**
	 * @return string The store's public address for payment messages, '' where none is set (the site's own is used)
	 */
	public static function getPublicAddress() {
		return rtrim(trim((string) CbSettings::getInstance()->get(self::PUBLIC_ADDRESS_SETTING, '')), '/');
	}

	/**
	 * The address a payment provider sends its server-to-server messages (webhooks, notifications) to. EVERY such
	 * address ConfigBox hands to a provider or shows for registering at one goes through here - the Commerce providers'
	 * shared webhook, the canonical per-provider address of the admin forms and of Mollie, PayPal and Square, and the
	 * classic checkout's notification address.
	 *
	 * With the setting "Public address for payment messages" filled in (a relay, a tunnel, a domain in front of a
	 * site that is not reachable from the internet), its scheme, host and base path take the place of the site's own;
	 * path and query stay. Return and cancel addresses do not come through here: the customer's browser goes there,
	 * and it reaches the site as it is.
	 *
	 * Fires onCbxPaymentWebhookUrl (&$url, $siteUrl) last, so a store can change the address for its own reasons
	 * (another address per provider, a token for its relay): $url is what is handed over, $siteUrl the site's own.
	 *
	 * @param string $url The address on the site: absolute, root-relative or a bare index.php?...
	 * @return string
	 */
	public static function publicWebhookUrl($url) {

		$siteUrl = (string) $url;
		$result = $siteUrl;

		$public = self::getPublicAddress();
		if ($public !== '') {
			$rest = self::pathAfterSite($siteUrl);
			$result = $public.(($rest === '' || $rest[0] === '/' || $rest[0] === '?') ? $rest : '/'.$rest);
		}

		KenedoObserver::triggerEvent('onCbxPaymentWebhookUrl', array(&$result, $siteUrl));

		return (string) $result;

	}

	/**
	 * What follows the site's address in a URL of the site: path (below the site's base path) and query.
	 *
	 * @param string $url
	 * @return string
	 */
	protected static function pathAfterSite($url) {

		$siteBase = self::siteBase();
		$sitePath = rtrim((string) parse_url($siteBase, PHP_URL_PATH), '/');

		if ($siteBase !== '' && stripos($url, $siteBase) === 0 && in_array(substr($url, strlen($siteBase), 1), array('', '/', '?'), true)) {
			return substr($url, strlen($siteBase));
		}

		if (preg_match('#^https?://[^/?\#]+#i', $url, $match)) {
			$url = substr($url, strlen($match[0]));
		}
		elseif ($url !== '' && $url[0] !== '/') {
			return '/'.$url;
		}

		if ($sitePath !== '' && ($url === $sitePath || strpos($url, $sitePath.'/') === 0 || strpos($url, $sitePath.'?') === 0)) {
			$url = substr($url, strlen($sitePath));
		}

		return $url;

	}

	/**
	 * Checks and tidies a value for the setting "Public address for payment messages".
	 *
	 * @param string $value
	 * @param string $issue Set to what is wrong with it, '' where nothing is
	 * @return string The value to store: trimmed, without a trailing slash; '' for none
	 */
	public static function normalizePublicAddress($value, &$issue = '') {

		$issue = '';
		$value = rtrim(trim((string) $value), '/');

		if ($value === '') {
			return '';
		}

		$parts = parse_url($value);
		$scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';

		if (!$parts || !in_array($scheme, array('http', 'https'), true) || empty($parts['host']) || preg_match('#\s#', $value)) {
			$issue = KText::_('PAYMENT_PUBLIC_ADDRESS_INVALID', 'Enter a full address that starts with https:// (or http://), for example https://pay.example.com or https://example.com/shop.');
		}
		elseif (isset($parts['query']) || isset($parts['fragment']) || strpos($value, '?') !== false || strpos($value, '#') !== false) {
			$issue = KText::_('PAYMENT_PUBLIC_ADDRESS_NO_QUERY', 'Enter the address without a part after ? or #. The address of each message is added to it.');
		}
		elseif (isset($parts['user']) || isset($parts['pass'])) {
			$issue = KText::_('PAYMENT_PUBLIC_ADDRESS_NO_LOGIN', 'Enter the address without a user name or password.');
		}

		return $value;

	}

	/**
	 * The outcome vocabulary of the post-payment journey (docs §15) — the words that appear in the
	 * funnel URLs. Presentation only, NEVER evidence: the result view derives the real outcome from
	 * the payment row and canonical-redirects a URL that lies.
	 */
	public static function outcomeForState($state) {
		switch ($state) {
			case ConfigboxPaymentState::SETTLED:
			case ConfigboxPaymentState::REFUNDED:
				return 'thank-you';
			case ConfigboxPaymentState::FAILED:
			case ConfigboxPaymentState::CANCELED:
			case ConfigboxPaymentState::EXPIRED:
				return 'payment-failed';
			default: // created, pending
				return 'payment-pending';
		}
	}

	/**
	 * The payment-result route for an order — with the outcome word, so the router can build the
	 * pretty funnel path (…/thank-you/1234.html). Empty outcome = the legacy plain result URL.
	 */
	public static function resultUrl($orderId, $outcome = '') {
		$url = 'index.php?option=com_configbox&view=paymentresult&order_id='.(int) $orderId;
		if ($outcome !== '') {
			$url .= '&outcome='.$outcome;
		}
		return KLink::getRoute($url, false);
	}

	/**
	 * An IBAN as people read it: in groups of four (AT61 1904 3002 3457 3201), whatever spaces a store typed. What
	 * is copied or sent to a bank is the IBAN without spaces: ibanCompact().
	 *
	 * @param string $iban
	 * @return string
	 */
	public static function formatIban($iban) {
		return trim(chunk_split(self::ibanCompact($iban), 4, ' '));
	}

	/**
	 * @param string $iban
	 * @return string the IBAN in capitals without spaces
	 */
	public static function ibanCompact($iban) {
		return strtoupper(preg_replace('/\s+/u', '', (string) $iban));
	}

	/** Append query parameters to a URL that may or may not already carry some. */
	public static function withParams($url, $params) {
		$query = http_build_query($params);
		return $url.((strpos($url, '?') !== false) ? '&' : '?').$query;
	}

	/**
	 * Decimal major amount -> integer minor units. The zero-decimal set matters: sending Stripe
	 * JPY 5000 as 500000 charges a hundred times the price.
	 */
	public static function toMinorUnits($amount, $currency) {
		$zeroDecimal = array('JPY', 'KRW', 'VND', 'CLP', 'ISK', 'XOF', 'XAF');
		if (in_array(strtoupper($currency), $zeroDecimal, true)) {
			return (int) round((float) $amount);
		}
		return (int) round(((float) $amount) * 100);
	}

	/** Integer minor units -> display string in the shop's formatting. */
	public static function toMajor($amountMinor, $currency) {
		$zeroDecimal = array('JPY', 'KRW', 'VND', 'CLP', 'ISK', 'XOF', 'XAF');
		if (in_array(strtoupper($currency), $zeroDecimal, true)) {
			return (float) $amountMinor;
		}
		return $amountMinor / 100;
	}

	/** Decimal places of a currency's major unit — for PSPs that want string majors (Mollie). */
	public static function decimalsFor($currency) {
		$zeroDecimal = array('JPY', 'KRW', 'VND', 'CLP', 'ISK', 'XOF', 'XAF');
		return in_array(strtoupper($currency), $zeroDecimal, true) ? 0 : 2;
	}

	/** A minor amount as the exact decimal STRING a value-typed API wants ("119.00", JPY "119"). */
	public static function toMajorString($amountMinor, $currency) {
		return number_format(self::toMajor($amountMinor, $currency), self::decimalsFor($currency), '.', '');
	}

}
