<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPrivacyLinks - where the store's privacy policy is, for every place that links to it (the checkout, the AI
 * assistant's notice, "Your data" in the customer area, mails, AI agent platforms).
 *
 * The setting "Privacy policy page" (Settings > Data protection, `privacy_policy_source`) says which one the store
 * prefers:
 *
 *   site   the host site's own privacy page - KenedoPlatform::p()->getPrivacyPolicyUrl() (WordPress has one; an
 *          optional platform method, '' where the host names none);
 *   store  ConfigBox's privacy text (Store information, the page privacypolicy) - getStorePagePolicyUrl();
 *   url    an address of the store's own (`privacy_policy_url`).
 *
 * Not set (NULL): the site's own page when the host names one, else ConfigBox's text. When the chosen one is empty
 * (no site page, no text, no address) the next one that has something is used - site, store, url in that order -
 * and the setup checklist says so (ConfigboxSetupChecks, item privacy-page).
 *
 * Last, a store's observer: onConfigboxGetPrivacyPolicyUrl(&$url) is fired with what was found ('' when nothing) and
 * may set or replace it - a language-specific address, a CMS page.
 *
 * An external page (anything but ConfigBox's own text - isExternal()) cannot be versioned: the acceptance of an
 * order then records its address and the time (ConfigboxLegalAcceptance), and the order mail attaches no PDF of it.
 *
 * '' means "no privacy policy known": the places that link to it then leave the link out, never a dead link.
 * The class is not final and its methods are protected, so a customization can override it (see
 * docs/customization/com_configbox_overriding_controllers_and_models.md).
 */
class ConfigboxPrivacyLinks {

	const SOURCE_SITE = 'site';
	const SOURCE_STORE = 'store';
	const SOURCE_URL = 'url';

	/** @var string|null Memo for the request */
	protected static $url = null;

	/** @var string|null Memo: the source the URL came from (site, store, url), '' for none or an observer's own */
	protected static $usedSource = null;

	/**
	 * @return string The privacy policy's absolute address, or ''
	 */
	public static function getPrivacyPolicyUrl() {

		if (self::$url !== null) {
			return self::$url;
		}

		$found = static::resolve();
		$url = $found['url'];

		KenedoObserver::triggerEvent('onConfigboxGetPrivacyPolicyUrl', array(&$url));

		$url = self::isUsableUrl((string) $url) ? (string) $url : '';
		self::$usedSource = ($url !== '' && $url === $found['url']) ? $found['source'] : '';
		self::$url = $url;

		return self::$url;
	}

	/**
	 * @return bool Whether the privacy policy linked to is a page ConfigBox does not keep (the site's, an address, an
	 *              observer's) - its versions cannot be kept
	 */
	public static function isExternal() {
		$url = self::getPrivacyPolicyUrl();
		return ($url !== '' && self::$usedSource !== self::SOURCE_STORE);
	}

	/**
	 * @return string The source chosen in the settings (site, store, url) - the default where none is
	 */
	public static function getChosenSource() {
		try {
			$source = trim((string) CbSettings::getInstance()->get('privacy_policy_source', ''));
		}
		catch (Exception $e) {
			$source = '';
		}
		if (in_array($source, array(self::SOURCE_SITE, self::SOURCE_STORE, self::SOURCE_URL), true)) {
			return $source;
		}
		return (static::getSitePolicyUrl() !== '') ? self::SOURCE_SITE : self::SOURCE_STORE;
	}

	/**
	 * The chosen source, else the next one that has an address.
	 *
	 * @return array url, source ('' when none has one), fallback (bool: not the chosen one)
	 */
	protected static function resolve() {

		$chosen = static::getChosenSource();
		$order = array_unique(array_merge(array($chosen), array(self::SOURCE_SITE, self::SOURCE_STORE, self::SOURCE_URL)));

		foreach ($order as $source) {
			$url = static::getUrlOfSource($source);
			if ($url !== '') {
				return array('url' => $url, 'source' => $source, 'fallback' => ($source !== $chosen));
			}
		}

		return array('url' => '', 'source' => '', 'fallback' => true);
	}

	/**
	 * @return array|null For the setup checklist: chosen (source), used (source, '' for none) - null when the chosen one works
	 */
	public static function getFallback() {
		$found = static::resolve();
		if (!$found['fallback']) {
			return null;
		}
		return array('chosen' => static::getChosenSource(), 'used' => $found['source']);
	}

	/**
	 * What one source gives, whether it is the chosen one or not - the setup assistant's "Found: ..." under the choice.
	 *
	 * @param string $source SOURCE_ constant
	 * @return string '' when it has nothing
	 */
	public static function getSourceUrl($source) {
		return (string) static::getUrlOfSource((string) $source);
	}

	/**
	 * @param string $source
	 * @return string
	 */
	protected static function getUrlOfSource($source) {
		switch ($source) {
			case self::SOURCE_SITE:
				return static::getSitePolicyUrl();
			case self::SOURCE_STORE:
				return static::getStorePagePolicyUrl();
			case self::SOURCE_URL:
				return self::getSettingUrl();
		}
		return '';
	}

	/**
	 * Forgets the memo (tests, a settings save in the same request).
	 */
	public static function reset() {
		self::$url = null;
		self::$usedSource = null;
	}

	/**
	 * @return string The setting "Privacy policy address", when it is a usable address
	 */
	protected static function getSettingUrl() {
		try {
			$url = trim((string) CbSettings::getInstance()->get('privacy_policy_url', ''));
		}
		catch (Exception $e) {
			return '';
		}
		return self::isUsableUrl($url) ? $url : '';
	}

	/**
	 * @return string The host site's own privacy page (an optional platform method), when it is a usable address
	 */
	protected static function getSitePolicyUrl() {
		$platform = KenedoPlatform::p();
		if (!method_exists($platform, 'getPrivacyPolicyUrl')) {
			return '';
		}
		try {
			$url = trim((string) $platform->getPrivacyPolicyUrl());
		}
		catch (Throwable $e) {
			return '';
		}
		return self::isUsableUrl($url) ? $url : '';
	}

	/**
	 * The privacy notice page of the store's own Store Information (view privacypolicy), absolute - '' while the store
	 * has written no privacy notice.
	 *
	 * @return string
	 */
	protected static function getStorePagePolicyUrl() {
		try {
			$urls = ConfigboxLegalAcceptance::getOwnPageUrls(true);
		}
		catch (Exception $e) {
			return '';
		}
		return (string) ($urls['privacy'] ?? '');
	}

	/**
	 * @param string $url
	 * @return bool An absolute http(s) address
	 */
	protected static function isUsableUrl($url) {
		return ($url !== '' && preg_match('#^https?://[^\s<>"]+$#i', $url) === 1);
	}

}
