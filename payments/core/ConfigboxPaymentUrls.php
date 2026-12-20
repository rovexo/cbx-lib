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
	 */
	public static function canonicalWebhookUrl($providerKey) {

		$base = rtrim(KenedoPlatform::p()->getUrlBase(), '/');
		if (substr($base, -14) === '/administrator') {
			$base = substr($base, 0, -14);
		}

		return $base.'/index.php?option=com_configbox&controller=paymentgateway&task=webhook&output_mode=view_only&provider_key='.rawurlencode($providerKey);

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
