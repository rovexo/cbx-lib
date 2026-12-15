<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxMailHelper - what every HTML e-mail of the store goes through: the store's frame (logo on
 * top, the store's address and company details below - views/emailtemplate), plain text turned into
 * HTML, and addresses in the HTML made absolute.
 *
 * ABSOLUTE ADDRESSES. A mail is read far away from the site: a picture or link written as
 * `/images/x.png` or `images/x.png` points nowhere in a mail client. makeUrlsAbsolute() rewrites the
 * src/href/background/poster attributes and CSS url() values that are relative, and leaves everything
 * else alone (http(s), mailto:, tel:, data:, cid:, #anchors, {placeholders}). The frame applies it to
 * every mail it wraps (ConfigboxViewEmailtemplate::getViewOutput()), so a logo or picture is right
 * whichever sender framed it. Until December 2026 only the order notifications did this, with a plain
 * search-and-replace that also rewrote the same text anywhere else in the mail, put two slashes into
 * root-relative paths and prefixed data: and mailto: addresses.
 *
 * Where the base comes from: the site's address (KenedoPlatform::getUrlBase()). A mail sent from the
 * command line or a scheduled task may have no request to take it from - or, on Joomla, a placeholder
 * host under `.invalid` (the console's `joomla.invalid`); then the store's website (Store
 * information > Website) is used, when it is a full address, and addresses already written with the
 * placeholder are moved onto it.
 *
 * @see docs/technical/com_configbox_emails.md
 */
class ConfigboxMailHelper {

	/**
	 * The site's address for mails: scheme, host and the site's own path, no trailing slash, never
	 * the back office's. '' when neither the request nor the store record tells.
	 *
	 * @return string
	 */
	static function getSiteBase() {

		$base = self::getPlatformBase();

		if (preg_match('#^https?://[^/]+#i', $base) && !self::isPlaceholderAddress($base)) {
			return $base;
		}

		$store = ConfigboxStoreHelper::getStoreRecord();
		$website = ($store && !empty($store->shopwebsite)) ? rtrim(trim((string) $store->shopwebsite), '/') : '';

		if (preg_match('#^https?://[^/]+#i', $website)) {
			return $website;
		}

		return '';
	}

	/**
	 * @return string What the platform says the site's address is, without the back office's path
	 */
	protected static function getPlatformBase() {
		return preg_replace('#/administrator$#', '', rtrim((string) KenedoPlatform::p()->getUrlBase(), '/'));
	}

	/**
	 * @param string $url
	 * @return bool Whether the address is on a host under the reserved `.invalid` top-level domain
	 */
	protected static function isPlaceholderAddress($url) {
		return (bool) preg_match('#^https?://[^/]*\.invalid(?::\d+)?(/|$)#i', (string) $url);
	}

	/**
	 * Makes the relative addresses in an HTML mail absolute: the src, href, background and poster
	 * attributes and CSS url() values (in style attributes and style blocks). Nothing else in the
	 * text is touched.
	 *
	 * @param string      $html
	 * @param string|null $base The site's address (default: getSiteBase())
	 * @return string
	 */
	static function makeUrlsAbsolute($html, $base = null) {

		$html = (string) $html;
		$base = rtrim(($base === null) ? self::getSiteBase() : (string) $base, '/');

		if ($base === '' || $html === '') {
			return $html;
		}

		// Addresses the platform wrote with its placeholder host (console runs) move onto the real one -
		// in the links and in their visible text alike. The placeholder is never a real address, so
		// replacing it wherever it stands is safe.
		$placeholder = self::getPlatformBase();
		if (self::isPlaceholderAddress($placeholder) && !self::isPlaceholderAddress($base)) {
			$html = str_replace($placeholder, $base, $html);
		}

		$fix = function($url) use ($base) {
			return self::absoluteUrl($url, $base);
		};

		$html = preg_replace_callback('#(\s(?:src|href|background|poster)\s*=\s*)(["\'])(.*?)\2#is', function($match) use ($fix) {
			return $match[1].$match[2].$fix($match[3]).$match[2];
		}, $html);

		return preg_replace_callback('#url\(\s*(&quot;|["\']?)([^"\')]*?)\1\s*\)#i', function($match) use ($fix) {
			return 'url('.$match[1].$fix($match[2]).$match[1].')';
		}, $html);
	}

	/**
	 * @param string $url  As written in the mail
	 * @param string $base Scheme, host and site path, no trailing slash
	 * @return string The same address, absolute - or unchanged when it is not a relative one
	 */
	static function absoluteUrl($url, $base) {

		$trimmed = trim((string) $url);

		// Empty, an anchor, a placeholder still to be filled, or an address with a scheme
		// (http:, https:, mailto:, tel:, data:, cid: ...) - not ours to change.
		if ($trimmed === '' || $trimmed[0] === '#' || $trimmed[0] === '{' || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $trimmed)) {
			return $url;
		}

		$origin = preg_replace('#^(https?://[^/]+).*$#i', '$1', $base);

		// Protocol-relative: give it the site's scheme, mail clients do not resolve it.
		if (strpos($trimmed, '//') === 0) {
			return preg_replace('#^(https?:).*$#i', '$1', $base).$trimmed;
		}

		if ($trimmed[0] === '/') {
			return $origin.$trimmed;
		}

		return $base.'/'.preg_replace('#^(\./)+#', '', $trimmed);
	}

	/**
	 * Plain text as mail HTML: escaped, a blank line starts a paragraph, a line break stays one, and
	 * web addresses become links.
	 *
	 * @param string $text
	 * @return string
	 */
	static function textToHtml($text) {

		$text = str_replace(array("\r\n", "\r"), "\n", trim((string) $text));

		if ($text === '') {
			return '';
		}

		$html = '';

		foreach (preg_split("/\n{2,}/", $text) as $paragraph) {

			$lines = array();

			foreach (explode("\n", $paragraph) as $line) {
				$lines[] = self::linkify(hsc($line));
			}

			$html .= '<p style="margin:0 0 16px 0;">'.implode('<br />', $lines).'</p>'."\n";
		}

		return $html;
	}

	/**
	 * Turns the web addresses in an escaped line into links.
	 *
	 * @param string $escaped A line, already HTML-escaped
	 * @return string
	 */
	protected static function linkify($escaped) {
		return preg_replace_callback('#https?://[^\s<>"\']+#i', function($match) {
			$url = $match[0];
			$tail = '';
			// Punctuation that ends the sentence is not part of the address.
			while ($url !== '' && strpos('.,;:!?)', substr($url, -1)) !== false) {
				$tail = substr($url, -1).$tail;
				$url = substr($url, 0, -1);
			}
			return '<a href="'.$url.'" style="color:#1d4ed8;word-break:break-all;">'.$url.'</a>'.$tail;
		}, $escaped);
	}

	/**
	 * The content in the store's e-mail frame (views/emailtemplate - override its template to change
	 * the look), with absolute addresses.
	 *
	 * @param string $contentHtml
	 * @return string The whole mail document
	 */
	static function frame($contentHtml) {
		$view = KenedoView::getView('ConfigboxViewEmailtemplate');
		$view->prepareTemplateVars();
		$view->emailContent = (string) $contentHtml;
		return $view->getViewOutput('default');
	}

	/**
	 * Plain text in the store's e-mail frame.
	 *
	 * @param string $text
	 * @return string The whole mail document
	 */
	static function frameText($text) {
		return self::frame(self::textToHtml($text));
	}

}
