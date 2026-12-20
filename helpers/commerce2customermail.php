<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2CustomerMail — the e-mails around a request for a company account.
 *
 *   TO THE STORE     when somebody applies: the request, and a link to the Account requests screen.
 *                    Recipients: ConfigboxCommerce2CustomerArea::getNotifyAddresses().
 *   TO THE APPLICANT when the request came in (received), and when the store decided (approved, with
 *                    the address of the customer area - or declined), each with the store's note.
 *
 * Written as plain text and sent in the store's e-mail frame (logo, the store's address and company
 * details - ConfigboxMailHelper::frameText()). The applicant's mails are written in the language of their shop account, wherever
 * they are sent from (the decision is made in the back office, in the admin's language).
 *
 * A mail that cannot be sent never fails what triggered it: the request is filed and the decision
 * stands; the failure is logged.
 *
 * @see ConfigboxCommerce2CustomerArea::apply(), ConfigboxCommerce2CustomerArea::decide()
 */
class ConfigboxCommerce2CustomerMail {

	/** Every mail of this request, for the test seam: array(to, subject, body (the text), html (the mail sent), sent, kind). */
	public static $dispatched = array();

	/**
	 * Tells the people the store named that somebody asked for a company account.
	 *
	 * @param int $requestId
	 * @return int How many were told.
	 */
	public static function notifyStoreOfRequest($requestId) {

		try {

			$request = ConfigboxCommerce2Partner::getEmployeeById($requestId);

			if (!$request) {
				return 0;
			}

			// One e-mail per person, in their language and time zone (ConfigboxApprovalRecipients::notify()).
			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_DIRECT_CUSTOMER, function($recipient) use ($request) {

			$lines = array(
				sprintf(KText::_('COMMERCE2_CUSTOMER_NOTIFY_INTRO', '%s asks for a company account.'), $request->display_name.(!empty($request->email) ? ' <'.$request->email.'>' : '')),
				'',
			);

			$lines = array_merge($lines, self::getRequestLines($request), array(''));

			$queueUrl = self::getQueueUrl();

			if ($queueUrl !== '') {
				$lines[] = KText::_('COMMERCE2_CUSTOMER_NOTIFY_DECIDE', 'Approve or decline the request here:');
				$lines[] = $queueUrl;
			}
			else {
				$lines[] = KText::_('COMMERCE2_CUSTOMER_NOTIFY_DECIDE_NO_LINK', 'Approve or decline the request in the back office, under Account requests.');
			}

			$lines[] = '';
			$lines[] = ConfigboxApprovalRecipients::getMailFooter($recipient);

			$subject = sprintf(KText::_('COMMERCE2_CUSTOMER_NOTIFY_SUBJECT', 'Company account requested: %1$s, %2$s'), $request->display_name, $request->company_name);

			return self::send($recipient->email, $subject, implode("\n", $lines), 'store', ($queueUrl !== '') ? array($queueUrl, KText::_('MAIL_BUTTON_DECIDE', 'Approve or decline'), ConfigboxMailHelper::getBackOfficeLinkText()) : array());
			});
		}
		catch (Exception $e) {
			KLog::log('Telling the store about company account request '.(int) $requestId.' failed: '.$e->getMessage(), 'error');
			return 0;
		}
	}

	/**
	 * Tells the applicant that the request came in.
	 *
	 * @param int $requestId
	 * @return bool
	 */
	public static function sendReceived($requestId) {

		return self::toApplicant($requestId, 'received', function($request, $shopName) {

			$subject = sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_RECEIVED_SUBJECT', 'Your request for a company account at %s'), $shopName);

			$lines = array(
				sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_HELLO', 'Hello %s,'), $request->display_name),
				'',
				sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_RECEIVED_TEXT', 'we have received your request for a company account for %s.'), $request->company_name),
				KText::_('COMMERCE2_CUSTOMER_MAIL_RECEIVED_MEANWHILE', 'We will look at it and write to you as soon as it is decided. Until then you can order as a private customer.'),
				'',
				KText::_('COMMERCE2_CUSTOMER_MAIL_RECEIVED_STATE', 'You can see your request here:'),
				self::getStorefrontUrl(ConfigboxCommerce2CustomerArea::getRequestLink()),
			);

			return array($subject, $lines, array(self::getStorefrontUrl(ConfigboxCommerce2CustomerArea::getRequestLink()), KText::_('MAIL_BUTTON_VIEW_REQUEST', 'View your request')));
		});
	}

	/**
	 * Tells the applicant what the store decided - approved or declined, with the store's note.
	 *
	 * @param int $requestId
	 * @return bool
	 */
	public static function sendDecision($requestId) {

		return self::toApplicant($requestId, 'decision', function($request, $shopName) {

			$note = trim((string) $request->decision_note);

			if ($request->status === ConfigboxCommerce2Partner::STATUS_APPROVED) {

				$company = !empty($request->partner_name) ? (string) $request->partner_name : (string) $request->company_name;
				$subject = sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_APPROVED_SUBJECT', 'Your company account at %s is ready'), $shopName);

				$lines = array(
					sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_HELLO', 'Hello %s,'), $request->display_name),
					'',
					sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_APPROVED_TEXT', 'your company account for %s is set up. From now on you order for your company, and your colleagues can join you.'), $company),
				);

				if ($note !== '') {
					$lines[] = '';
					$lines[] = $note;
				}

				$lines[] = '';
				$lines[] = KText::_('COMMERCE2_CUSTOMER_MAIL_APPROVED_LINK', 'Your customer area:');
				$lines[] = self::getStorefrontUrl(ConfigboxCommerce2CustomerArea::getAreaLink());
				$button = array(self::getStorefrontUrl(ConfigboxCommerce2CustomerArea::getAreaLink()), KText::_('MAIL_BUTTON_CUSTOMER_AREA', 'Open your customer area'));
			}
			else {

				$subject = sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_REJECTED_SUBJECT', 'About your request for a company account at %s'), $shopName);

				$lines = array(
					sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_HELLO', 'Hello %s,'), $request->display_name),
					'',
					sprintf(KText::_('COMMERCE2_CUSTOMER_MAIL_REJECTED_TEXT', 'we have looked at your request for a company account for %s and cannot approve it.'), $request->company_name),
				);

				if ($note !== '') {
					$lines[] = '';
					$lines[] = $note;
				}

				$lines[] = '';
				$lines[] = KText::_('COMMERCE2_CUSTOMER_MAIL_REJECTED_STILL', 'Your customer account is not affected by this, and you can send a new request at any time.');
			}

			return array($subject, $lines, isset($button) ? $button : array());
		});
	}

	// ================================================================================================
	// Plumbing
	// ================================================================================================

	/**
	 * Writes a mail to the applicant in the language of their shop account and sends it.
	 *
	 * @param int      $requestId
	 * @param string   $kind    received | decision
	 * @param callable $compose function($request, $shopName): array(subject, lines)
	 * @return bool
	 */
	protected static function toApplicant($requestId, $kind, $compose) {

		$languageBefore = KText::getLanguageTag();

		try {

			$request = ConfigboxCommerce2Partner::getEmployeeById($requestId);

			if (!$request || trim((string) $request->email) === '') {
				KLog::log('Company account request '.(int) $requestId.' has no e-mail address - no "'.$kind.'" e-mail was sent.', 'warning');
				return false;
			}

			$language = self::getLanguageOfParty((int) $request->party_id);

			if ($language !== '' && $language !== $languageBefore) {
				KText::setLanguage($language);
			}

			$shopData = ConfigboxStoreHelper::getStoreRecord();
			$shopName = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();

			// subject, lines, and optionally the main action: array(url, label)
			$composed = call_user_func($compose, $request, $shopName);
			$subject = $composed[0];
			$lines = $composed[1];
			$button = isset($composed[2]) ? (array) $composed[2] : array();

			$lines[] = '';
			$lines[] = KText::_('COMMERCE2_CUSTOMER_MAIL_REGARDS', 'Best regards');
			$lines[] = $shopName;

			$sent = self::send((string) $request->email, $subject, implode("\n", $lines), ($kind === 'decision') ? (string) $request->status : $kind, $button);

			KText::setLanguage($languageBefore);

			return $sent;
		}
		catch (Exception $e) {
			KText::setLanguage($languageBefore);
			KLog::log('Sending the "'.$kind.'" e-mail for company account request '.(int) $requestId.' failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * What the applicant said, as lines for the store's mail.
	 *
	 * @param object $request
	 * @return string[]
	 */
	public static function getRequestLines($request) {

		$info = $request->info;
		$lines = array(KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name').': '.$request->company_name);

		foreach (ConfigboxCommerce2CustomerArea::getRequestFields(false) as $name => $field) {

			if ($name === 'company_name' || !isset($info[$name]) || trim((string) $info[$name]) === '') {
				continue;
			}

			$value = trim((string) $info[$name]);

			if ($field['input'] === 'country') {
				$value = (string) ConfigboxCountryHelper::getCountryName((int) $value);
			}
			elseif ($field['input'] === 'state') {
				$value = (string) ConfigboxCountryHelper::getStateName((int) $value);
			}
			elseif ($field['input'] === 'currency') {
				$value = ConfigboxDocumentCurrency::describe($value);
			}

			if ($value !== '') {
				$lines[] = $field['label'].': '.$value;
			}
		}

		return $lines;
	}

	/**
	 * @param int $partyId
	 * @return string The language tag of the person's shop account, '' when it has none
	 */
	public static function getLanguageOfParty($partyId) {

		$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty((int) $partyId);

		if (!$cbUserIds) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `language_tag` FROM `#__configbox_users` WHERE `id` IN (".implode(',', array_map('intval', $cbUserIds)).") AND `language_tag` != '' ORDER BY `id` LIMIT 1");

		return (string) $db->loadResult();
	}

	/**
	 * @param string $to
	 * @param string $subject
	 * @param string $body
	 * @param string $kind store | received | approved | rejected
	 * @return bool
	 */
	protected static function send($to, $subject, $body, $kind, array $button = array()) {

		$html = $button ? ConfigboxMailHelper::frameTextWithButton($body, $button[0], $button[1], isset($button[2]) ? $button[2] : null) : ConfigboxMailHelper::frameText($body);

		// A store changes the recipients, the subject or the text, attaches a file - or sends nothing (send = false)
		$mail = ConfigboxMailHelper::askStore('onConfigboxCommerceBeforeMail', array('type' => 'company_account', 'kind' => $kind, 'to' => array($to), 'subject' => $subject, 'html' => $html, 'text' => $body));

		return $mail ? ConfigboxMailHelper::sendToAll($mail, self::$dispatched) : false;
	}

	/**
	 * @return string The site's address, without a trailing slash and without the back office's own path.
	 */
	protected static function siteRoot() {
		return preg_replace('#/administrator$#', '', rtrim((string) KenedoPlatform::p()->getUrlBase(), '/'));
	}

	/**
	 * The storefront address of a page, in full. Routing in the back office produces back-office
	 * addresses, so there the host is asked for the storefront's (Joomla can), else the plain link.
	 *
	 * @param string $link Before routing
	 * @return string
	 */
	protected static function getStorefrontUrl($link) {

		$routed = '';

		if (KenedoPlatform::p()->isAdminArea()) {

			if (KenedoPlatform::getName() == 'joomla' && is_callable(array('\\Joomla\\CMS\\Router\\Route', 'link'))) {
				try {
					$candidate = (string) \Joomla\CMS\Router\Route::link('site', $link, false);
					if ($candidate !== '' && strpos($candidate, '/administrator/') === false) {
						$routed = $candidate;
					}
				}
				catch (\Throwable $e) {
					KLog::log('Could not build the storefront address of the customer area from the back office: '.$e->getMessage(), 'warning');
				}
			}

			if ($routed === '') {
				return self::siteRoot().'/'.$link;
			}
		}
		else {
			$routed = (string) KLink::getShareableRoute($link);
		}

		if (preg_match('#^https?://#i', $routed)) {
			return $routed;
		}

		$parts = parse_url(self::siteRoot());
		$host = (isset($parts['scheme']) ? $parts['scheme'] : 'https').'://'.(isset($parts['host']) ? $parts['host'] : '').(isset($parts['port']) ? ':'.$parts['port'] : '');

		return $host.'/'.ltrim($routed, '/');
	}

	/**
	 * @return string The back office's Account requests screen, set to the company account requests;
	 *                '' where this platform's back-office address is not known here.
	 */
	protected static function getQueueUrl() {

		$link = 'index.php?option=com_configbox&controller=companies&show=requests&request_type='.ConfigboxCommerce2CustomerArea::REQUEST_TYPE;

		// A platform that knows its back office's address from anywhere says so (optional method).
		if (method_exists(KenedoPlatform::p(), 'getBackOfficeUrl')) {
			return (string) KenedoPlatform::p()->getBackOfficeUrl($link);
		}

		if (KenedoPlatform::getName() !== 'joomla') {
			return '';
		}

		return self::siteRoot().'/administrator/'.$link;
	}

}
