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
	 * The accent of the store's mails and PDFs - the line under the logo, the mails' buttons, the links of
	 * plain text turned into HTML, the bar beside a quoted message. The storefront's default primary colour
	 * (storefront.css, light). Written here once; a setting for it is a later decision.
	 */
	const ACCENT = '#0E5A5E';

	/**
	 * A button that survives mail clients: a table cell with the accent as background, the link inside.
	 *
	 * The cell carries the class `invitation-button`, which the frame's dark scheme (views/emailtemplate)
	 * exempts from what it does to the rest of the content: it keeps its background, and its link stays
	 * white. A bare link with a background of its own got the dark scheme's light-blue link colour on the
	 * blue - unreadable (the pricing mails' buttons until 4.0.x).
	 *
	 * @param string $url
	 * @param string $label Plain text
	 * @param string $margin CSS margin of the button's table
	 * @return string HTML
	 */
	public static function button($url, $label, $margin = '0 0 20px 0') {
		return '<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin:'.$margin.';"><tr>'
			.'<td class="invitation-button cbx-mail-button" bgcolor="'.self::ACCENT.'" style="border-radius:4px;background:'.self::ACCENT.';">'
			.'<a href="'.hsc($url).'" style="display:inline-block;padding:12px 22px;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">'.hsc($label).'</a>'
			.'</td></tr></table>';
	}

	/**
	 * The fallback link below a button - for mail clients that hide buttons or block pictures. Small, in the accent
	 * colour. Its text is $text when given (per mail: "Open in the back office"), else the address itself when it is
	 * short enough to read, else "Open the page"; a long address with tokens is no help to a reader.
	 *
	 * @param string $url
	 * @param string $margin CSS margin of the paragraph
	 * @param string|null $text Plain text of the link
	 * @return string HTML
	 */
	public static function smallLink($url, $margin = '0 0 20px 0', $text = null) {
		$text = trim((string) $text);
		if ($text === '') {
			$text = (mb_strlen((string) $url) <= self::SMALL_LINK_MAX_LENGTH) ? (string) $url : KText::_('MAIL_LINK_OPEN_PAGE', 'Open the page');
		}
		return '<p class="cbx-mail-small-link" style="margin:'.$margin.';font-size:12px;line-height:1.5;color:#454C57;word-break:break-all;">'
			.'<a href="'.hsc($url).'" style="color:'.self::ACCENT.';text-decoration:underline;">'.hsc($text).'</a></p>';
	}

	/**
	 * Up to this many characters, a button's fallback link shows its address (smallLink()).
	 */
	const SMALL_LINK_MAX_LENGTH = 60;

	/**
	 * The fallback link's text for a button into the back office (store and approver mails).
	 *
	 * @return string
	 */
	public static function getBackOfficeLinkText() {
		return KText::_('MAIL_LINK_OPEN_BACK_OFFICE', 'Open in the back office');
	}

	/**
	 * A button with its fallback link below it (button() and smallLink()) - the one main action of a mail.
	 *
	 * @param string $url
	 * @param string $label Plain text
	 * @param string|null $linkText The fallback link's text (smallLink())
	 * @return string HTML
	 */
	public static function buttonWithLink($url, $label, $linkText = null) {
		return self::button($url, $label, '0 0 8px 0').self::smallLink($url, '0 0 20px 0', $linkText);
	}

	/**
	 * Placeholders into a text of a mail ({name}, {shop_name} ...). Without a name for the reader (none, or only
	 * an e-mail address) the greeting goes without it: "Hello {name}," on the first line becomes "Hello,", in
	 * every language that puts the name before the comma ("Здравствуйте, {name}!" becomes "Здравствуйте!").
	 *
	 * @param string $text
	 * @param string[] $values placeholder => value
	 * @return string
	 */
	public static function fillPlaceholders($text, array $values) {
		$text = (string) $text;
		if (array_key_exists('{name}', $values)) {
			$name = trim((string) $values['{name}']);
			if ($name === '' || strpos($name, '@') !== false) {
				$parts = explode("\n", $text, 2);
				$parts[0] = preg_replace('#[ ,\t\x{00A0}]*\{name\}#u', '', $parts[0]);
				$text = implode("\n", $parts);
			}
		}
		return strtr($text, $values);
	}

	/**
	 * Plain text in the frame, with one main button: the text's lines that are only the button's address are
	 * taken out of it, and the button with its address written small goes where the first of them stood.
	 * For the mails written as plain text (approvals, company requests, AI agents) - the text keeps the
	 * address, so the test seams and a plain-text reading keep it too.
	 *
	 * @param string $text
	 * @param string $url   The address of the main action ('' frames the text as it is)
	 * @param string $label The button's text
	 * @param string|null $linkText The fallback link's text below the button (smallLink())
	 * @return string The whole mail document
	 */
	public static function frameTextWithButton($text, $url, $label, $linkText = null) {

		$url = trim((string) $url);

		if ($url === '') {
			return self::frameText($text);
		}

		$text = str_replace(array("\r\n", "\r"), "\n", (string) $text);
		$marker = '%%CBX_MAIL_BUTTON%%';
		$placed = false;
		$lines = array();

		foreach (explode("\n", $text) as $line) {
			$bare = trim($line);
			// The address alone on its line, or after a label that ends in a colon ("You can see it here: <url>")
			if ($bare === $url || (substr($bare, -strlen($url)) === $url && preg_match('#:\s*$#', substr($bare, 0, -strlen($url))))) {
				$before = trim(substr($bare, 0, -strlen($url)));
				if ($before !== '') {
					$lines[] = self::asSentence($before);
				}
				if (!$placed) {
					// The label just before it leads to the button now: a sentence, no colon pointing at nothing.
					$last = count($lines) - 1;
					if ($last >= 0 && $before === '' && substr(rtrim($lines[$last]), -1) === ':') {
						$lines[$last] = self::asSentence($lines[$last]);
					}
					// A paragraph of its own, so the button never sits inside a line of text.
					$lines[] = '';
					$lines[] = $marker;
					$lines[] = '';
					$placed = true;
				}
				continue;
			}
			$lines[] = $line;
		}

		$html = self::textToHtml(implode("\n", $lines));
		$button = self::buttonWithLink($url, $label, $linkText);

		if (!$placed) {
			return self::frame($html.$button);
		}

		$html = preg_replace('#<p[^>]*>'.preg_quote($marker, '#').'</p>\s*#', str_replace(array('\\', '$'), array('\\\\', '\\$'), $button), $html, 1);

		return self::frame($html);
	}

	/**
	 * A line that led to an address ("Approve or decline it here:") as a sentence above the button: the colon
	 * becomes a full stop.
	 *
	 * @param string $line
	 * @return string
	 */
	protected static function asSentence($line) {
		$line = rtrim(rtrim((string) $line), ': ');
		if ($line !== '' && !preg_match('#[.!?]$#u', $line)) {
			$line .= '.';
		}
		return $line;
	}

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
	 * An address the host made where it did not know its own (a job of the console): moved onto getSiteBase().
	 *
	 * @param string $url
	 * @return string As it is where the host knows its address; '' where nobody does
	 */
	public static function toSiteBase($url) {

		$known = self::getPlatformBase();

		if ($url === '' || (preg_match('#^https?://[^/]+#i', $known) && !self::isPlaceholderAddress($known))) {
			return $url;
		}

		$base = self::getSiteBase();

		return ($base !== '' && strpos($url, $known) === 0) ? $base.substr($url, strlen($known)) : '';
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
			return '<a href="'.$url.'" style="color:'.ConfigboxMailHelper::ACCENT.';word-break:break-all;">'.$url.'</a>'.$tail;
		}, $escaped);
	}

	/**
	 * The content in the store's e-mail frame (views/emailtemplate - override its template to change
	 * the look), with absolute addresses.
	 *
	 * @param string        $contentHtml
	 * @param string[]|null $legalLinkKeys Which of the store's legal pages the footer links (terms, privacy, withdrawal);
	 *                                     null: all it has. A business order's mails leave out withdrawal.
	 *                                     The imprint, where the store wrote one, is in every footer.
	 * @return string The whole mail document
	 */
	static function frame($contentHtml, $legalLinkKeys = null) {
		$view = KenedoView::getView('ConfigboxViewEmailtemplate');
		$view->prepareTemplateVars();
		$view->emailContent = (string) $contentHtml;
		$view->legalLinkKeys = is_array($legalLinkKeys) ? array_values($legalLinkKeys) : null;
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

	/**
	 * Shows a mail to the store's observers before it goes out. They may change every part of it, attach files, or stop
	 * it (send = false, or no recipient left).
	 *
	 * @param string $event The event, with &$mail as its only argument
	 * @param array  $mail  to (addresses), subject, html (the whole framed mail), text and what the event's page says
	 * @return array|null The mail as it is to be sent; null: it was stopped
	 */
	public static function askStore($event, array $mail) {

		$mail += array('cc' => array(), 'attachments' => array(), 'text' => '', 'send' => true);

		$asComposed = $mail;

		try {
			KenedoObserver::triggerEvent($event, array(&$mail));
		}
		catch (Throwable $e) {
			KLog::log('An observer of '.$event.' failed, the e-mail "'.$asComposed['subject'].'" goes out as it was: '.$e->getMessage(), 'error');
			$mail = $asComposed;
		}

		$mail['to'] = array_values(array_filter((array) $mail['to']));

		if (empty($mail['send']) || !$mail['to']) {
			KLog::log('The e-mail "'.$mail['subject'].'" was stopped by an observer of '.$event.'.', 'debug');
			return null;
		}

		return $mail;
	}

	/**
	 * Sends a mail to each of its recipients from the store's sender address. What fails is in the log.
	 *
	 * @param array   $mail       As askStore() answers
	 * @param array[] $dispatched Gets one entry per recipient: to, cc, subject, body, html, text, sent, kind
	 * @return bool Whether every recipient's mail went out
	 */
	public static function sendToAll(array $mail, array &$dispatched) {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$from = ($store && !empty($store->shopemailsales)) ? $store->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
		$fromName = ($store && !empty($store->shopname)) ? $store->shopname : KenedoPlatform::p()->getMailerFromName();

		if (empty($from)) {
			KLog::log('This site has no sender address configured - the e-mail "'.$mail['subject'].'" was not sent.', 'error');
		}

		$all = true;

		foreach ($mail['to'] as $to) {

			$sent = false;

			if (!empty($from)) {
				try {
					$sent = (bool) KenedoPlatform::p()->sendEmail($from, $fromName, (string) $to, (string) $mail['subject'], (string) $mail['html'], true,
						$mail['cc'] ? (array) $mail['cc'] : NULL, NULL, $mail['attachments'] ? array_values((array) $mail['attachments']) : NULL);
				}
				catch (Throwable $e) {
					KLog::log('The e-mail "'.$mail['subject'].'" to '.$to.' failed: '.$e->getMessage(), 'error');
				}
				if (!$sent) {
					KLog::log('The mailer did not accept the e-mail "'.$mail['subject'].'" to '.$to.'.', 'error');
				}
			}

			$all = $all && $sent;

			$dispatched[] = array(
				'to'      => (string) $to,
				'cc'      => (array) $mail['cc'],
				'subject' => $mail['subject'],
				'body'    => ((string) $mail['text'] !== '') ? $mail['text'] : $mail['html'],
				'html'    => $mail['html'],
				'text'    => $mail['text'],
				'sent'    => $sent,
				'kind'    => isset($mail['kind']) ? $mail['kind'] : '',
			);
		}

		return $all;
	}

}
