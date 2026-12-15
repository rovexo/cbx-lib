<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2PartnerMail — the e-mails around a sales-partner application.
 *
 *   1. TO THE STORE, when a company applies: the people named in the sales-partner settings
 *      (`partner_notify_emails`) get the application and a link to the approvals list.
 *   2. TO THE APPLICANT, when the request was filed: that it arrived, and that they will hear.
 *   3. TO THE COMPANY, when it is approved: the welcome e-mail, with the text the store wrote in the
 *      settings - per language, with placeholders. Sent automatically on approval when the store
 *      switched that on, and by hand from the partner record at any time.
 *   4. TO THE APPLICANT, when the request is declined: that it was, with what the store wrote.
 *
 * 2 and 4 have built-in texts (translated, no setting): they say what happened and nothing a store
 * would want to word differently per campaign. Without them an applicant heard nothing until an
 * approval - and never, when declined.
 *
 * All are written as plain text - the store writes the text itself, and what it typed is what arrives -
 * and sent in the store's e-mail frame (logo, the store's address and company details;
 * ConfigboxMailHelper::frameText()). The text is escaped, web addresses become links.
 *
 * A mail that cannot be sent never fails the thing that triggered it. An application is filed and a
 * decision stands whether or not the mailer worked; the failure is logged, and the partner record
 * shows that no welcome e-mail went out (`welcome_sent_at` stays empty).
 *
 * Settings (cbx_commerce2_sysvar):
 *   partner_notify_emails            addresses, separated by commas or line breaks
 *   partner_welcome_auto             1|0 - send the welcome e-mail on approval
 *   partner_welcome_subject_<tag>    per language tag, e.g. partner_welcome_subject_en-GB
 *   partner_welcome_body_<tag>
 *
 * @see ConfigboxCommerce2Partner::apply(), ConfigboxCommerce2Partner::decideEmployee()
 */
class ConfigboxCommerce2PartnerMail {

	/** Every mail of this request, for the test seam: array(to, subject, body, sent). */
	public static $dispatched = array();

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return string[] The addresses told about a new application. Empty = nobody is told. Since 3.8.162
	 *                  the recipients are accounts (ConfigboxApprovalRecipients); `partner_notify_emails`
	 *                  is what they were made from.
	 */
	public static function getNotifyAddresses() {
		return ConfigboxApprovalRecipients::getAddresses(ConfigboxApprovals::TYPE_SALES_PARTNER);
	}

	/**
	 * @param string $text Addresses separated by commas, semicolons, spaces or line breaks.
	 * @return string[] The valid ones, once each.
	 */
	public static function parseAddresses($text) {

		$addresses = array();

		foreach (preg_split('/[\s,;]+/', (string) $text) as $address) {
			$address = trim($address);
			if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
				$addresses[strtolower($address)] = $address;
			}
		}

		return array_values($addresses);
	}

	/**
	 * @param string $text
	 * @return string[] What in the text is not an e-mail address - for telling the admin what was dropped.
	 */
	public static function invalidAddresses($text) {

		$invalid = array();

		foreach (preg_split('/[\s,;]+/', (string) $text) as $address) {
			$address = trim($address);
			if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
				$invalid[] = $address;
			}
		}

		return $invalid;
	}

	/** @return bool Whether approving a company sends the welcome e-mail by itself. */
	public static function welcomeIsAutomatic() {
		return ((string) ConfigboxCommerce2Settings::get('partner_welcome_auto', '1') === '1');
	}

	/** The placeholders the welcome text may use, with what each one stands for. */
	public static function getPlaceholders() {
		return array(
			'{company}'      => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_COMPANY', 'the company\'s name'),
			'{contact_name}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_CONTACT', 'the contact person, or the company\'s name when none was given'),
			'{portal_url}'   => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_PORTAL', 'the address of the partner area in your shop'),
			'{shop_name}'    => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_SHOP', 'your shop\'s name'),
			'{commission}'   => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_COMMISSION', 'the company\'s commission percentage'),
			'{message}'      => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MESSAGE', 'your message to the company from its record'),
			'{manager_name}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MANAGER', 'the regional sales manager who looks after the company'),
			'{manager_email}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MANAGER_EMAIL', 'their e-mail address'),
			'{manager_phone}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MANAGER_PHONE', 'their phone number'),
		);
	}

	public static function getDefaultWelcomeSubject() {
		return KText::_('COMMERCE2_PARTNER_WELCOME_DEFAULT_SUBJECT', 'Welcome as a sales partner of {shop_name}');
	}

	public static function getDefaultWelcomeBody() {
		return KText::_('COMMERCE2_PARTNER_WELCOME_DEFAULT_BODY', "Hello {contact_name},\n\nwe are glad to have {company} as a sales partner.\n\nYour partner area is ready: {portal_url}\nThere you keep your customers, raise quotes and orders for them and see what you earn.\n\n{message}\n\nBest regards\n{shop_name}");
	}

	/**
	 * The welcome text in one language - what the store wrote, else the built-in text.
	 *
	 * @param string $languageTag
	 * @return string[] array(subject, body)
	 */
	public static function getWelcomeText($languageTag) {

		$subject = trim((string) ConfigboxCommerce2Settings::get('partner_welcome_subject_'.$languageTag, ''));
		$body = trim((string) ConfigboxCommerce2Settings::get('partner_welcome_body_'.$languageTag, ''));

		return array(
			($subject !== '') ? $subject : self::getDefaultWelcomeSubject(),
			($body !== '') ? $body : self::getDefaultWelcomeBody(),
		);
	}

	// ================================================================================================
	// The mails
	// ================================================================================================

	/**
	 * Tells the people the store named that somebody asked for a sales partner account.
	 *
	 * @param int $employeeId The request (cbx_company_user).
	 * @return int How many were told.
	 */
	public static function notifyStoreOfApplication($employeeId) {

		try {

			$employee = ConfigboxCommerce2Partner::getEmployeeById($employeeId);

			if (!$employee) {
				return 0;
			}

			// One e-mail per person, in their language and time zone (ConfigboxApprovalRecipients::notify()).
			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_SALES_PARTNER, function($recipient) use ($employee) {

			$lines = array(
				sprintf(KText::_('COMMERCE2_PARTNER_NOTIFY_REQUEST_INTRO', '%s asks for a sales partner account.'), $employee->display_name.(!empty($employee->email) ? ' <'.$employee->email.'>' : '')),
				'',
				KText::_('COMMERCE2_PARTNER_NOTIFY_TOLD', 'What they say about their company:'),
				KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name').': '.$employee->company_name,
			);

			foreach (ConfigboxCommerce2Partner::getApplicationFields(true) as $name => $field) {
				if (isset($employee->info[$name]) && trim((string) $employee->info[$name]) !== '') {
					$lines[] = $field['label'].': '.(($field['input'] === 'currency') ? ConfigboxDocumentCurrency::describe(trim((string) $employee->info[$name])) : trim((string) $employee->info[$name]));
				}
			}

			$lines[] = '';
			$approvalsUrl = self::getApprovalsUrl();

			if ($approvalsUrl !== '') {
				$lines[] = KText::_('COMMERCE2_PARTNER_NOTIFY_DECIDE_REQUEST', 'Approve them for one of your sales partners, or decline, here:');
				$lines[] = $approvalsUrl;
			}
			else {
				$lines[] = KText::_('COMMERCE2_PARTNER_NOTIFY_DECIDE_REQUEST_NO_LINK', 'Approve them for one of your sales partners, or decline, in the back office under Sales partners.');
			}

			$lines[] = '';
			$lines[] = ConfigboxApprovalRecipients::getMailFooter($recipient);

			$subject = sprintf(KText::_('COMMERCE2_PARTNER_NOTIFY_REQUEST_SUBJECT', 'Sales partner account requested: %1$s, %2$s'), $employee->display_name, $employee->company_name);

			return self::send($recipient->email, $subject, implode("\n", $lines));
			});

		}
		catch (Exception $e) {
			KLog::log('Telling the store about sales partner account request '.(int) $employeeId.' failed: '.$e->getMessage(), 'error');
			return 0;
		}
	}

	/**
	 * Tells the people the store named for new sales partner requests that a partner asks for a change
	 * of its company details: who, what (was -> proposed), their message, and where to decide.
	 *
	 * @param object $request ConfigboxCommerce2CompanyChange::getRequest()
	 * @param object $company #__cbx_company row
	 * @return int How many it went out to
	 */
	public static function notifyStoreOfChangeRequest($request, $company) {

		try {

			if (!$request) {
				return 0;
			}

			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_COMPANY_CHANGE, function($recipient) use ($request, $company) {

			$person = self::getPartyContact((int) $request->requested_by_party_id);
			$who = ($person['name'] !== '') ? $person['name'].(($person['email'] !== '') ? ' <'.$person['email'].'>' : '') : (string) $company->company_name;

			$lines = array(
				sprintf(KText::_('COMPANY_CHANGE_NOTIFY_INTRO', '%1$s asks to change the company details of %2$s.'), $who, $company->company_name),
				'',
			);

			if ($request->proposed) {
				$lines[] = KText::_('COMPANY_CHANGE_NOTIFY_FIELDS', 'What they want changed (now -> asked for):');
				$fields = ConfigboxCommerce2CompanyChange::getFields();
				foreach ($request->proposed as $name => $value) {
					$label = isset($fields[$name]) ? $fields[$name]['label'] : $name;
					$was = isset($request->previous[$name]) ? ConfigboxCommerce2CompanyChange::displayValue($name, $request->previous[$name]) : '';
					$lines[] = $label.': '.(($was !== '') ? $was : '-').' -> '.((trim((string) $value) !== '') ? ConfigboxCommerce2CompanyChange::displayValue($name, $value) : '-');
				}
				$lines[] = '';
			}

			if (trim((string) $request->message) !== '') {
				$lines[] = KText::_('COMPANY_CHANGE_NOTIFY_MESSAGE', 'Their message:');
				$lines[] = trim((string) $request->message);
				$lines[] = '';
			}

			$url = self::getBackOfficeLink('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $company->id);

			if ($url !== '') {
				$lines[] = KText::_('COMPANY_CHANGE_NOTIFY_DECIDE', 'Open the company to apply the change - adjusted if need be - or decline it:');
				$lines[] = $url;
			}
			else {
				$lines[] = ($company->company_type === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER)
					? KText::_('COMPANY_CHANGE_NOTIFY_DECIDE_NO_LINK_COMPANIES', 'Open the company in the back office under Companies to apply the change or decline it.')
					: KText::_('COMPANY_CHANGE_NOTIFY_DECIDE_NO_LINK', 'Open the company in the back office under Sales partners to apply the change or decline it.');
			}

			$lines[] = '';
			$lines[] = ConfigboxApprovalRecipients::getMailFooter($recipient);

			$subject = sprintf(KText::_('COMPANY_CHANGE_NOTIFY_SUBJECT', 'Change of company details requested: %s'), $company->company_name);

			return self::send($recipient->email, $subject, implode("\n", $lines));
			});
		}
		catch (Exception $e) {
			KLog::log('Telling the store about company change request '.(int) $request->id.' failed: '.$e->getMessage(), 'error');
			return 0;
		}
	}

	/**
	 * Tells the company (whoever asked, else the company's address) what became of their change
	 * request: applied - with what was saved - or declined, with the store's note. A sales partner is
	 * pointed to its partner area, a direct customer's company to its customer area.
	 *
	 * @param object $request ConfigboxCommerce2CompanyChange::getRequest(), decided
	 * @param object $company #__cbx_company row
	 * @return bool Whether it went out
	 */
	public static function notifyPartnerOfChangeDecision($request, $company) {

		try {

			$person = self::getPartyContact((int) $request->requested_by_party_id);
			$to = ($person['email'] !== '') ? $person['email'] : trim((string) $company->company_email);

			if ($to === '') {
				KLog::log('Company change request '.(int) $request->id.' has nobody to tell - no e-mail address.', 'warning');
				return false;
			}

			$shopData = ConfigboxStoreHelper::getStoreRecord();
			$shopName = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();
			$applied = ($request->status === ConfigboxCommerce2CompanyChange::STATUS_APPLIED);

			$lines = array(
				sprintf(KText::_('COMPANY_CHANGE_DECIDED_HELLO', 'Hello %s,'), ($person['name'] !== '') ? $person['name'] : $company->company_name),
				'',
				$applied
					? sprintf(KText::_('COMPANY_CHANGE_APPLIED_TEXT', 'we have updated the company details of %s as you asked.'), $company->company_name)
					: sprintf(KText::_('COMPANY_CHANGE_DECLINED_TEXT', 'we have looked at your request to change the company details of %s and have not changed them.'), $company->company_name),
				'',
			);

			if ($applied && $request->applied) {
				$fields = ConfigboxCommerce2CompanyChange::getFields();
				foreach ($request->applied as $name => $value) {
					$lines[] = (isset($fields[$name]) ? $fields[$name]['label'] : $name).': '.((trim((string) $value) !== '') ? ConfigboxCommerce2CompanyChange::displayValue($name, $value) : '-');
				}
				$lines[] = '';
			}

			if (trim((string) $request->decision_note) !== '') {
				$lines[] = trim((string) $request->decision_note);
				$lines[] = '';
			}

			if ($company->company_type === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) {
				$lines[] = KText::_('COMPANY_CHANGE_DECIDED_AREA_CUSTOMER', 'Your company details are on the Company tab of your customer area:');
				$lines[] = self::getStorefrontUrl(ConfigboxCommerce2CustomerArea::getAreaLink('company'));
			}
			else {
				$lines[] = KText::_('COMPANY_CHANGE_DECIDED_AREA', 'Your company details are on the Company tab of your partner area:');
				$lines[] = self::getStorefrontUrl(ConfigboxCommerce2Partner::getAreaLink('company'));
			}
			$lines[] = '';
			$lines[] = KText::_('COMPANY_CHANGE_DECIDED_REGARDS', 'Best regards');
			$lines[] = $shopName;

			$subject = sprintf($applied
				? KText::_('COMPANY_CHANGE_APPLIED_SUBJECT', 'Your company details at %s were updated')
				: KText::_('COMPANY_CHANGE_DECLINED_SUBJECT', 'About your requested change of company details at %s'), $shopName);

			return self::send($to, $subject, implode("\n", $lines));
		}
		catch (Exception $e) {
			KLog::log('Telling the company about company change request '.(int) $request->id.' failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * @param int $partyId
	 * @return string[] name, email ('' when unknown)
	 */
	protected static function getPartyContact($partyId) {

		if (!$partyId) {
			return array('name' => '', 'email' => '');
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT p.`display_name`,
				COALESCE(NULLIF(p.`email`, ''), (SELECT u.`billing_email` FROM `#__configbox_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`
			FROM `#__cbx_party` AS p WHERE p.`id` = ?", array((int) $partyId));
		$row = $db->loadObject();

		return array(
			'name'  => $row ? trim((string) $row->display_name) : '',
			'email' => $row ? trim((string) $row->email) : '',
		);
	}

	/**
	 * A back-office address, from wherever the mail is sent (see getApprovalsUrl()).
	 *
	 * @param string $link
	 * @return string '' when this platform's back-office address is not known here
	 */
	protected static function getBackOfficeLink($link) {

		if (method_exists(KenedoPlatform::p(), 'getBackOfficeUrl')) {
			return (string) KenedoPlatform::p()->getBackOfficeUrl($link);
		}

		if (KenedoPlatform::getName() !== 'joomla') {
			return '';
		}

		return self::siteRoot().'/administrator/'.$link;
	}

	/**
	 * Tells the applicant that the request arrived. Says nothing about how or when it is decided
	 * beyond "we will write": that is the store's, and a promise the software cannot keep for it.
	 *
	 * @param int $employeeId The request (cbx_company_user).
	 * @return bool Whether it went out.
	 */
	public static function confirmApplicationToApplicant($employeeId) {

		return self::sendToApplicant(
			$employeeId,
			KText::_('COMMERCE2_PARTNER_RECEIVED_SUBJECT', 'Your request for a sales partner account at {shop_name}'),
			KText::_('COMMERCE2_PARTNER_RECEIVED_BODY', "Hello {contact_name},\n\nwe have received your request for a sales partner account for {company}.\n\nWe will look at it and write to you as soon as it is decided. Until then there is nothing you need to do.\n\nYou can see your request here: {request_url}\n\nBest regards\n{shop_name}"),
			'confirmation of the request'
		);
	}

	/**
	 * Tells the applicant that the request was declined, with the store's message to them when it
	 * wrote one. Their customer account is what it was; the mail says so.
	 *
	 * @param int $employeeId The request (cbx_company_user), already set to rejected.
	 * @return bool Whether it went out.
	 */
	public static function sendDeclineToApplicant($employeeId) {

		return self::sendToApplicant(
			$employeeId,
			KText::_('COMMERCE2_PARTNER_DECLINED_SUBJECT', 'About your request for a sales partner account at {shop_name}'),
			KText::_('COMMERCE2_PARTNER_DECLINED_BODY', "Hello {contact_name},\n\nwe have looked at your request for a sales partner account for {company} and cannot approve it.\n\n{message}\n\nYour customer account is not affected by this.\n\nBest regards\n{shop_name}"),
			'decline notice'
		);
	}

	/**
	 * One e-mail to the person who asked, about their request - before there is a company to speak of.
	 *
	 * @param int    $employeeId
	 * @param string $subject With placeholders {shop_name}, {company}, {contact_name}.
	 * @param string $body    The same, plus {request_url} and {message} (the store's note to the person).
	 * @param string $what    What this mail is, for the log.
	 * @return bool
	 */
	protected static function sendToApplicant($employeeId, $subject, $body, $what) {

		try {

			$employee = ConfigboxCommerce2Partner::getEmployeeById($employeeId);

			if (!$employee || empty($employee->email)) {
				KLog::log('Sales partner account request '.(int) $employeeId.' has no e-mail address - no '.$what.' was sent.', 'warning');
				return false;
			}

			$shopData = ConfigboxStoreHelper::getStoreRecord();

			$values = array(
				'{shop_name}'    => ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName(),
				'{company}'      => (string) $employee->company_name,
				'{contact_name}' => (trim((string) $employee->display_name) !== '') ? (string) $employee->display_name : (string) $employee->company_name,
				'{request_url}'  => self::getStorefrontUrl(ConfigboxCommerce2Partner::getRequestLink()),
				'{message}'      => trim((string) $employee->decision_note),
			);

			// A placeholder that stands for nothing leaves no hole in the text.
			return self::send($employee->email, strtr($subject, $values), trim(preg_replace("/\n{3,}/", "\n\n", strtr($body, $values))));

		}
		catch (Exception $e) {
			KLog::log('Sending the '.$what.' for sales partner account request '.(int) $employeeId.' failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * Sends the welcome e-mail to one employee - the person the store just approved.
	 *
	 * @param int $employeeId
	 * @return string[] The address it went to. Empty when they have none, or the mailer failed.
	 */
	public static function sendWelcomeToEmployee($employeeId) {

		try {

			$employee = ConfigboxCommerce2Partner::getEmployeeById($employeeId);
			$partner = ($employee && $employee->company_id) ? ConfigboxCommerce2Partner::getPartner((int) $employee->company_id) : null;

			if (!$partner || empty($employee->email)) {
				KLog::log('Sales partner employee '.(int) $employeeId.' has no company or no e-mail address - no welcome e-mail was sent.', 'warning');
				return array();
			}

			list($subject, $body) = self::getWelcomeText(KText::getLanguageTag());

			$values = self::getPlaceholderValues($partner);
			// The mail talks to the person, and carries what the store wrote to THEM.
			$values['{contact_name}'] = (trim((string) $employee->display_name) !== '') ? (string) $employee->display_name : $values['{contact_name}'];
			$values['{message}'] = trim((string) $employee->decision_note);

			$subject = strtr($subject, $values);
			$body = trim(preg_replace("/\n{3,}/", "\n\n", strtr($body, $values)));

			if (!self::send($employee->email, $subject, $body)) {
				return array();
			}

			$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_company_user` SET `welcome_sent_at` = :now WHERE `id` = :id", array('now' => $now, 'id' => (int) $employee->id));
			$db->query();
			$db->setPreparedQuery("UPDATE `#__cbx_company` SET `welcome_sent_at` = :now WHERE `id` = :id", array('now' => $now, 'id' => (int) $partner->id));
			$db->query();
			ConfigboxCommerce2Partner::flushCache();

			return array((string) $employee->email);

		}
		catch (Exception $e) {
			KLog::log('Sending the welcome e-mail to sales partner employee '.(int) $employeeId.' failed: '.$e->getMessage(), 'error');
			return array();
		}
	}

	/**
	 * Sends the welcome e-mail to the whole company (the back office's "send it again"): to each of
	 * its employees who has an address, and to the company's own address.
	 *
	 * @param int         $partnerId
	 * @param string|null $subject What the store wrote for this one mail instead of the prepared subject.
	 * @param string|null $body    The same for the text.
	 * @param string[]    $cc      Addresses that get a copy. The copy travels
	 *                             with the first e-mail, so each of them gets it once.
	 * @return string[] The addresses it went to. Empty when there was nobody to send it to, or the mailer failed.
	 */
	public static function sendWelcome($partnerId, $subject = null, $body = null, array $cc = array()) {

		try {

			$partner = ConfigboxCommerce2Partner::getPartner($partnerId);

			if (!$partner) {
				return array();
			}

			$draft = self::getWelcomeDraft($partnerId);
			$recipients = $draft['recipients'];

			if (!$recipients) {
				KLog::log('Sales partner '.(int) $partnerId.' has no e-mail address - no welcome e-mail was sent.', 'warning');
				return array();
			}

			$subject = (trim((string) $subject) !== '') ? trim((string) $subject) : $draft['subject'];
			$body = (trim((string) $body) !== '') ? trim(str_replace("\r\n", "\n", (string) $body)) : $draft['body'];

			$sentTo = array();

			// Whoever gets the mail anyway needs no copy of it.
			$known = array_map('strtolower', $recipients);
			$cc = array_values(array_filter($cc, function($address) use ($known) {
				return !in_array(strtolower($address), $known, true);
			}));

			foreach ($recipients as $recipient) {
				if (self::send($recipient, $subject, $body, $cc)) {
					$sentTo[] = $recipient;
					$sentTo = array_merge($sentTo, $cc);
					$cc = array();
				}
			}

			if ($sentTo) {
				$update = new stdClass();
				$update->id = (int) $partner->id;
				$update->welcome_sent_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
				KenedoPlatform::getDb()->updateObject('#__cbx_company', $update, 'id');
			}

			return $sentTo;

		}
		catch (Exception $e) {
			KLog::log('Sending the welcome e-mail to sales partner '.(int) $partnerId.' failed: '.$e->getMessage(), 'error');
			return array();
		}
	}

	/**
	 * The welcome e-mail as it would go to a company right now: who gets it, and the prepared subject
	 * and text with the placeholders filled in. The back office shows it for editing before sending.
	 *
	 * @param int $partnerId
	 * @return array recipients (string[]), subject, body
	 */
	public static function getWelcomeDraft($partnerId) {

		$draft = array('recipients' => array(), 'subject' => '', 'body' => '');

		$partner = ConfigboxCommerce2Partner::getPartner($partnerId);

		if (!$partner) {
			return $draft;
		}

		$recipients = array();

		foreach (ConfigboxCommerce2Partner::getPeople($partnerId) as $person) {
			if (!empty($person->email)) {
				$recipients[strtolower($person->email)] = $person->email;
			}
		}

		if (!empty($partner->company_email)) {
			$recipients[strtolower($partner->company_email)] = $partner->company_email;
		}

		list($subject, $body) = self::getWelcomeText(KText::getLanguageTag());
		$values = self::getPlaceholderValues($partner);

		$draft['recipients'] = array_values($recipients);
		$draft['subject'] = strtr($subject, $values);
		// A placeholder that stands for nothing leaves no hole in the text.
		$draft['body'] = trim(preg_replace("/\n{3,}/", "\n\n", strtr($body, $values)));

		return $draft;
	}

	/**
	 * @param object $partner
	 * @return string[] placeholder => value
	 */
	public static function getPlaceholderValues($partner) {

		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$rates = Commerce2CommissionService::resolveRates($partner, 0);

		return array(
			'{company}'      => (string) $partner->company_name,
			'{contact_name}' => (isset($partner->contact_name) && trim((string) $partner->contact_name) !== '') ? (string) $partner->contact_name : (string) $partner->company_name,
			'{portal_url}'   => self::getPortalUrl(),
			'{shop_name}'    => ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName(),
			'{commission}'   => rtrim(rtrim(number_format((float) $rates['commissionPercent'], 2, '.', ''), '0'), '.').' %',
			'{message}'      => trim((string) $partner->decision_note),
			'{manager_name}' => isset($partner->manager_name) ? trim((string) $partner->manager_name) : '',
			'{manager_email}' => isset($partner->manager_email) ? trim((string) $partner->manager_email) : '',
			'{manager_phone}' => isset($partner->manager_phone) ? trim((string) $partner->manager_phone) : '',
		);
	}

	// ================================================================================================
	// Plumbing
	// ================================================================================================

	/**
	 * The partner area's address, for a mail. Routing in the back office produces back-office
	 * addresses, so a mail sent from there asks the host for the storefront's address of the page
	 * (Joomla can route for the site from the back office) and falls back to the plain one.
	 *
	 * @return string
	 */
	protected static function getPortalUrl() {
		return self::getStorefrontUrl(ConfigboxCommerce2Partner::getAreaLink());
	}

	/**
	 * A storefront page's address, for a mail - wherever the mail is sent from (see getPortalUrl()).
	 *
	 * @param string $link The page's link before routing.
	 * @return string
	 */
	protected static function getStorefrontUrl($link) {

		if (KenedoPlatform::p()->isAdminArea()) {

			if (KenedoPlatform::getName() == 'joomla' && is_callable(array('\\Joomla\\CMS\\Router\\Route', 'link'))) {
				try {
					$routed = (string) \Joomla\CMS\Router\Route::link('site', $link, false);
					if ($routed !== '' && strpos($routed, '/administrator/') === false) {
						return self::absoluteUrl($routed, false);
					}
				}
				catch (\Throwable $e) {
					KLog::log('Could not build the storefront address of the partner area from the back office: '.$e->getMessage(), 'warning');
				}
			}

			return self::siteRoot().'/'.$link;
		}

		return self::absoluteUrl(KLink::getShareableRoute($link), false);
	}

	/**
	 * @param string   $to
	 * @param string   $subject
	 * @param string   $body
	 * @param string[] $cc
	 * @return bool
	 */
	protected static function send($to, $subject, $body, array $cc = array()) {

		// Same sender resolution the registration and invoice mails use.
		$shopData = ConfigboxStoreHelper::getStoreRecord();

		$fromEmail = ($shopData && !empty($shopData->shopemailsales)) ? $shopData->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
		$fromName = ($shopData && !empty($shopData->shopname)) ? $shopData->shopname : KenedoPlatform::p()->getMailerFromName();

		$sent = false;
		$html = '';

		if (empty($fromEmail)) {
			KLog::log('This site has no sender address configured - the sales-partner e-mail "'.$subject.'" was not sent.', 'error');
		}
		else {
			$html = ConfigboxMailHelper::frameText($body);
			$sent = (bool) KenedoPlatform::p()->sendEmail($fromEmail, $fromName, $to, $subject, $html, true, $cc ? $cc : NULL);
			if (!$sent) {
				KLog::log('The mailer did not accept the sales-partner e-mail "'.$subject.'" to '.$to.'.', 'error');
			}
		}

		// body: the text as written; html: what was sent
		self::$dispatched[] = array('to' => $to, 'cc' => $cc, 'subject' => $subject, 'body' => $body, 'html' => $html, 'sent' => $sent);

		return $sent;
	}

	/**
	 * @return string The site's address, without a trailing slash and without the back office's own path.
	 */
	protected static function siteRoot() {
		return preg_replace('#/administrator$#', '', rtrim((string) KenedoPlatform::p()->getUrlBase(), '/'));
	}

	/**
	 * The back office's approvals list. A routed URL is no use here: the application is filed on the
	 * storefront, where routing produces storefront addresses. Known for Joomla; elsewhere the mail
	 * says where to look instead of linking somewhere wrong.
	 *
	 * @return string '' when this platform's back-office address is not known here
	 */
	protected static function getApprovalsUrl() {

		$link = 'index.php?option=com_configbox&controller=companies&show=requests';

		// A platform that knows its back office's address from anywhere says so (optional method).
		if (method_exists(KenedoPlatform::p(), 'getBackOfficeUrl')) {
			return (string) KenedoPlatform::p()->getBackOfficeUrl($link);
		}

		if (KenedoPlatform::getName() !== 'joomla') {
			return '';
		}

		return self::siteRoot().'/administrator/'.$link;
	}

	/**
	 * @param string $url   A storefront URL, possibly relative.
	 * @param bool   $admin Unused; kept for callers.
	 * @return string
	 */
	protected static function absoluteUrl($url, $admin) {

		$url = (string) $url;

		if (preg_match('#^https?://#i', $url)) {
			return $url;
		}

		// A routed URL carries the site's path already: put it on the host alone.
		$parts = parse_url(self::siteRoot());
		$host = (isset($parts['scheme']) ? $parts['scheme'] : 'https').'://'.(isset($parts['host']) ? $parts['host'] : '').(isset($parts['port']) ? ':'.$parts['port'] : '');

		return $host.'/'.ltrim($url, '/');
	}

}
