<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Whether readable addresses reach the shop - what everything under /cbx-api/ needs: purchasing systems
 * (PunchOut, purchase orders), the AI advisor, customers' AI agents (MCP, OAuth) and the HTTP API. With
 * the host's URL rewriting off, /cbx-api/... answers the host's own 404 and every one of them fails.
 *
 * TWO WAYS TO KNOW, THE BETTER ONE FIRST.
 *
 *   1. A request: this site asks itself for /cbx-api/ and looks at who answers. ConfigBox answers a bare
 *      /cbx-api/ with its own problem document (application/problem+json) - somebody else's 404 (the
 *      host's HTML page, the web server's) means the address does not reach the shop, whatever the
 *      settings say (a setting on, but no .htaccess / nginx rule, is the common case). Any other answer
 *      (401 on a protected staging site, 503 offline, a firewall's challenge) proves nothing either way.
 *   2. The host's setting (KenedoPlatform::isUrlRewritingOn()), when the request cannot be made, gets
 *      no answer at all or an answer that proves nothing (no curl, a firewall that blocks the site's own address, a timeout): a server
 *      that cannot reach itself is not proof that visitors cannot reach it.
 *
 * A good answer is kept in the session for a few minutes: the dashboard should not ask the web server
 * on every load. A problem is asked again on every load, so a fix shows at once.
 *
 * @see docs/admin-guide/getting-started/switch-on-url-rewriting.md
 */
class ConfigboxUrlRewritingHelper {

	/** The help article, with a section per host (#joomla, #wordpress, #magento) */
	const ARTICLE = 'getting-started/switch-on-url-rewriting.md';

	const SESSION_KEY = 'cbx_url_rewriting_check';

	/** How long an answer is kept, in seconds */
	const KEEP_SECONDS = 300;

	/** How long the request may take, in seconds */
	const TIMEOUT = 4;

	/**
	 * System var: the address the check asks instead of /cbx-api/ (a path on this site). Never set in a
	 * store - the E2E suite points it at an address nobody answers to show the warning on a dev site,
	 * whose rewriting works.
	 */
	const PATH_VAR = 'url_rewriting_check_path';

	const PROBLEM_SETTING = 'setting';
	const PROBLEM_REQUEST = 'request';

	/**
	 * @param bool $fresh Ask again instead of using the kept answer
	 * @return array ok (bool), problem ('' | setting | request), how (request | setting | none), url (what was asked)
	 */
	public static function getStatus($fresh = false) {

		if (!$fresh) {
			$kept = KSession::get(self::SESSION_KEY, null);
			// Only an answer about the same address: the address asked can change (PATH_VAR).
			if (is_array($kept) && isset($kept['at']) && (time() - (int) $kept['at']) < self::KEEP_SECONDS && isset($kept['status']['url']) && $kept['status']['url'] === self::getCheckUrl()) {
				return $kept['status'];
			}
		}

		$status = self::check();
		// Only a good answer is kept: after a fix the warning goes with the next page load.
		KSession::set(self::SESSION_KEY, $status['ok'] ? array('at' => time(), 'status' => $status) : null);

		return $status;
	}

	/**
	 * @return string The address the check asks: this site's /cbx-api/v1/ (or PATH_VAR's path), which every platform's adapter routes to ConfigBox (a bare /cbx-api/ is not routed on WordPress and Magento)
	 */
	protected static function getCheckUrl() {
		$path = (string) ConfigboxSystemVars::getVar(self::PATH_VAR);
		$path = ($path !== '' && $path[0] === '/') ? $path : '/cbx-api/v1/';
		return rtrim((string) KenedoPlatform::p()->getUrlBase(), '/').$path;
	}

	/**
	 * @return array See getStatus()
	 */
	protected static function check() {

		$url = self::getCheckUrl();
		$setting = KenedoPlatform::p()->isUrlRewritingOn();

		$answer = self::ask($url);

		// ConfigBox's own answer: reached. Somebody else's "not found": not reached - that is what /cbx-api/
		// answers without rewriting. Any other answer (a password prompt on a staging site, offline mode,
		// a firewall's challenge) says nothing about rewriting: the setting decides, as without an answer.
		if ($answer !== null && stripos($answer['type'], 'application/problem+json') !== false) {
			return array('ok' => true, 'problem' => '', 'how' => 'request', 'url' => $url);
		}

		if ($answer !== null && $answer['code'] === 404) {
			return array('ok' => false, 'problem' => self::PROBLEM_REQUEST, 'how' => 'request', 'url' => $url);
		}

		if ($setting === false) {
			return array('ok' => false, 'problem' => self::PROBLEM_SETTING, 'how' => 'setting', 'url' => $url);
		}

		return array('ok' => true, 'problem' => '', 'how' => ($setting === null) ? 'none' : 'setting', 'url' => $url);
	}

	/**
	 * @param string $url
	 * @return array|null code, type (the Content-Type); null when no answer came at all
	 */
	protected static function ask($url) {

		if (!function_exists('curl_init') || strpos($url, 'http') !== 0) {
			return null;
		}

		$handle = curl_init($url);
		curl_setopt_array($handle, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_NOBODY => false,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
			// The site asks itself: a dev or intranet certificate is no reason to think the address is not routed.
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => 0,
			CURLOPT_HTTPHEADER => array('Accept: application/json'),
			CURLOPT_USERAGENT => 'ConfigBox URL check',
		));
		curl_exec($handle);
		$code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$type = (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE);

		return ($code > 0) ? array('code' => $code, 'type' => $type) : null;
	}

	/**
	 * What to do about it on this host, in the admin's words. By name: each text names the host's own settings.
	 *
	 * @return string
	 */
	public static function getFixText() {

		switch (KenedoPlatform::getName()) {
			case 'joomla':
				return KText::_('URL_REWRITING_FIX_JOOMLA', 'In the Global Configuration, on the Site tab under SEO, switch on Search Engine Friendly URLs and Use URL Rewriting. The web server needs its rule too - on Apache rename htaccess.txt to .htaccess, on nginx add Joomla\'s try_files rule.');
			case 'wordpress':
				return KText::_('URL_REWRITING_FIX_WORDPRESS', 'Under Settings > Permalinks choose any structure but Plain, for example Post name, and save. On nginx the web server needs WordPress\'s try_files rule too.');
			case 'magento2':
				return KText::_('URL_REWRITING_FIX_MAGENTO', 'Under Stores > Configuration > General > Web > Search Engine Optimization set Use Web Server Rewrites to Yes and flush the cache. The web server needs Magento\'s rewrite rules from its .htaccess or nginx.conf.sample.');
			default:
				return KText::_('URL_REWRITING_FIX_OTHER', 'Switch on the website\'s URL rewriting, so that addresses under /cbx-api/ reach the shop.');
		}
	}

	/**
	 * @return string The problem, in the admin's words
	 */
	public static function getProblemText(array $status) {

		$uses = KText::_('URL_REWRITING_USES', 'Purchasing systems, the AI advisor, your customers\' AI agents and the API all use these addresses and do not work.');

		if ($status['problem'] === self::PROBLEM_REQUEST) {
			return sprintf(KText::_('URL_REWRITING_PROBLEM_REQUEST', 'A test request to %s did not reach the shop - the website does not pass these addresses on.'), $status['url']).' '.$uses;
		}

		return KText::_('URL_REWRITING_PROBLEM_SETTING', 'The website\'s URL rewriting is switched off, so addresses under /cbx-api/ cannot be found.').' '.$uses;
	}

	/**
	 * @return string The address of the help article's section for this host (by its name)
	 */
	public static function getHelpUrl() {

		$anchors = array('joomla' => 'joomla', 'wordpress' => 'wordpress', 'magento2' => 'magento');
		$name = KenedoPlatform::getName();

		try {
			// Not encoded: the callers escape it where they print it.
			$url = KLink::getRoute('index.php?option=com_configbox&controller=adminhelp&article='.urlencode(self::ARTICLE), false);
		}
		catch (Throwable $e) {
			return '';
		}

		return $url.(isset($anchors[$name]) ? '#'.$anchors[$name] : '');
	}
}
