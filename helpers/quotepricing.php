<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxQuotePricing - manual pricing (3.8.190): who prices quotes that wait for prices, telling
 * them, the storefront pages "Quotes" and the pricing of one quote, and the one query both quote lists
 * (storefront and back office) filter with.
 *
 * WHO MAY PRICE - the permission "Price quotes" (configbox.price_quotes, CAPABILITY). A regional
 * sales manager (RSM) who holds it prices only their own sales partners' quotes
 * (ConfigboxCommerce2ManagerScope); everybody else who holds it prices all. Super Users always may.
 *
 * WHO IS TOLD - the setting "Who prices requested quotes" (quote_pricers_mode):
 *   manager   the quote's sales partner's RSM, when they have an account that may price; else, and for
 *             quotes without a partner, the chosen accounts
 *   accounts  the chosen accounts (quote_pricers), always
 * The permission decides who may price; the setting decides who is told. A release goes through the
 * approvals model (ConfigboxApprovals::decide(TYPE_PRICE_RELEASE)) - first decision wins - and that
 * through the same release service the back office and the API use (Commerce2QuoteService::release()).
 *
 * THE INTERNAL NOTE (internal_note) is for the store's people only: it is on the back-office quote and
 * on the pricing page, never in Commerce2QuoteService::projectQuote() - which every customer- and
 * partner-facing surface reads - nor on an order, a PDF, a mail to the buyer or a webhook.
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class ConfigboxQuotePricing {

	/** The component permission (configbox.price_quotes) */
	const CAPABILITY = 'price_quotes';

	/** Commerce setting: manager | accounts */
	const SETTING_MODE = 'quote_pricers_mode';

	/** Commerce setting: JSON list of platform user ids */
	const SETTING_ACCOUNTS = 'quote_pricers';

	const MODE_MANAGER = 'manager';
	const MODE_ACCOUNTS = 'accounts';

	/** @var bool[] platform user id => may price */
	protected static $may = array();

	/** @var string[] platform user id => name */
	protected static $names = array();

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return string manager | accounts
	 */
	public static function getMode() {
		$mode = (string) ConfigboxCommerce2Settings::get(self::SETTING_MODE, self::MODE_MANAGER);
		return ($mode === self::MODE_ACCOUNTS) ? self::MODE_ACCOUNTS : self::MODE_MANAGER;
	}

	/**
	 * @return string[] mode => label
	 */
	public static function getModeChoices() {
		return array(
			self::MODE_MANAGER  => KText::_('QUOTE_PRICING_MODE_MANAGER', 'The sales partner’s regional sales manager – else the people chosen below'),
			self::MODE_ACCOUNTS => KText::_('QUOTE_PRICING_MODE_ACCOUNTS', 'The people chosen below'),
		);
	}

	/**
	 * @return int[] The chosen accounts (platform user ids)
	 */
	public static function getAccountIds() {

		$decoded = json_decode((string) ConfigboxCommerce2Settings::get(self::SETTING_ACCOUNTS, ''), true);
		$out = array();

		foreach ((is_array($decoded) ? $decoded : array()) as $id) {
			if ((int) $id > 0 && !in_array((int) $id, $out, true)) {
				$out[] = (int) $id;
			}
		}

		return $out;
	}

	/**
	 * Writes the people who price quotes. Accounts added go into the website group for quote pricing,
	 * accounts taken off leave it again where the store had put them there (as the approvers' lists,
	 * ConfigboxApprovalRecipients::placeInGroup() / releaseFromGroup()).
	 *
	 * @param int[] $ids
	 */
	public static function setAccountIds(array $ids) {

		$before = self::getAccountIds();
		$clean = array();

		foreach ($ids as $id) {
			if ((int) $id > 0 && !in_array((int) $id, $clean, true)) {
				$clean[] = (int) $id;
			}
		}

		ConfigboxCommerce2Settings::set(self::SETTING_ACCOUNTS, json_encode($clean));
		self::flushCache();

		foreach (array_diff($clean, $before) as $id) {
			ConfigboxApprovalRecipients::placeInGroup($id, 'pricers');
		}

		foreach (array_diff($before, $clean) as $id) {
			ConfigboxApprovalRecipients::releaseFromGroup($id, 'pricers');
		}

		self::flushCache();
	}

	/**
	 * @return object[] The accounts that may price quotes: id, name, email - what the picker offers
	 */
	public static function getPricerAccounts() {

		$platform = KenedoPlatform::p();

		if (!method_exists($platform, 'getPlatformUsersWithCapability')) {
			return array();
		}

		try {
			return (array) $platform->getPlatformUsersWithCapability(self::CAPABILITY);
		}
		catch (Throwable $e) {
			KLog::log('Quote pricing: the accounts that may price could not be listed. '.$e->getMessage(), 'error');
			return array();
		}
	}

	// ================================================================================================
	// Who may price
	// ================================================================================================

	/**
	 * @param int|string|null $platformUserId null: the person deciding in this request
	 * @return bool Whether the account holds the permission "Price quotes"
	 */
	public static function mayPrice($platformUserId = null) {

		// Where the back office has accounts of its own (Magento: admin users), a person signed in there
		// is asked as that admin user, as ConfigboxApprovals::mayDecideStore() does: the storefront's
		// current user is somebody else, or nobody. A regional sales manager prices there.
		if ($platformUserId === null && ConfigboxBackOfficeAccounts::areSeparate() && !ConfigboxApprovals::isActingForSomebody()) {
			$backOfficeUserId = (int) KenedoPlatform::p()->getBackOfficeUserId();
			if ($backOfficeUserId) {
				return self::backOfficeUserMayPrice($backOfficeUserId);
			}
		}

		if ($platformUserId === null) {
			$platformUserId = ConfigboxApprovals::getCurrentUserId();
		}

		if (!$platformUserId) {
			return false;
		}

		$key = (string) $platformUserId;

		if (isset(self::$may[$key])) {
			return self::$may[$key];
		}

		// Named under People who price quotes: the store chose this account to price (3.8.285). The
		// website group it is put into only shows it the pricing menu item.
		if (in_array((int) $platformUserId, self::getAccountIds(), true)) {
			return self::$may[$key] = true;
		}

		try {
			$platform = KenedoPlatform::p();
			$may = method_exists($platform, 'canPlatformUser')
				? (bool) $platform->canPlatformUser(self::CAPABILITY, $platformUserId)
				: (bool) $platform->canBackOfficeUser(self::CAPABILITY, $platformUserId);
		}
		catch (Throwable $e) {
			KLog::log('Quote pricing: the platform could not say whether user '.$key.' may price quotes, taken as no. '.$e->getMessage(), 'error');
			$may = false;
		}

		return self::$may[$key] = $may;
	}

	/**
	 * Whether an admin user of a back office with accounts of its own (Magento) holds the permission.
	 *
	 * @param int $backOfficeUserId
	 * @return bool
	 */
	public static function backOfficeUserMayPrice($backOfficeUserId) {

		$key = 'backoffice:'.(int) $backOfficeUserId;

		if (isset(self::$may[$key])) {
			return self::$may[$key];
		}

		try {
			$may = (bool) KenedoPlatform::p()->canBackOfficeUser(self::CAPABILITY, (int) $backOfficeUserId);
		}
		catch (Throwable $e) {
			KLog::log('Quote pricing: the platform could not say whether back-office user '.(int) $backOfficeUserId.' may price quotes, taken as no. '.$e->getMessage(), 'error');
			$may = false;
		}

		return self::$may[$key] = $may;
	}

	/**
	 * Whether the person deciding in this request may price this quote: the permission, and for a
	 * regional sales manager a quote of one of their own sales partners.
	 *
	 * @param object $quote A #__cbx_quote row
	 * @return bool
	 */
	public static function mayPriceQuote($quote) {

		if (!$quote || !self::mayPrice()) {
			return false;
		}

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			// The store's setting for its managers (Settings > Sales partners) still applies.
			if (ConfigboxCommerce2ManagerScope::may('release_prices') == false) {
				return false;
			}
			return (int) $quote->sales_partner_id > 0 && in_array((int) $quote->sales_partner_id, ConfigboxCommerce2ManagerScope::getVisiblePartnerIds(), true);
		}

		return true;
	}

	/**
	 * Whether the person deciding in this request may open this quote on the pricing pages: the
	 * permission, and for a regional sales manager a quote of one of their own sales partners.
	 *
	 * @param object $quote
	 * @return bool
	 */
	public static function mayViewQuote($quote) {

		if (!$quote || !self::mayPrice()) {
			return false;
		}

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			return (int) $quote->sales_partner_id > 0 && in_array((int) $quote->sales_partner_id, ConfigboxCommerce2ManagerScope::getVisiblePartnerIds(), true);
		}

		return true;
	}

	/** Forget what this request found out. */
	public static function flushCache() {
		self::$may = array();
	}

	// ================================================================================================
	// Telling them
	// ================================================================================================

	/**
	 * The people told about a quote that waits for prices.
	 *
	 * @param object|null $quote A #__cbx_quote row; null: the store's (the chosen accounts)
	 * @return object[] ConfigboxApprovalRecipients recipients, canDecide = may price
	 */
	public static function getRecipients($quote) {

		$ids = array();

		if ($quote && self::getMode() === self::MODE_MANAGER) {
			$managerUserId = self::getManagerUserIdOfQuote($quote);
			// The store's switch for its managers ("Release the prices of quotes") still applies.
			if ($managerUserId && ConfigboxCommerce2ManagerScope::isSwitchedOn('release_prices')) {
				// A regional sales manager is a back-office account: on Magento an admin user, never a customer.
				if (ConfigboxBackOfficeAccounts::areSeparate()) {
					$manager = self::backOfficeUserMayPrice($managerUserId) ? self::backOfficeRecipient($managerUserId) : null;
					if ($manager) {
						return array($manager);
					}
				}
				elseif (self::mayPrice($managerUserId)) {
					$ids[] = $managerUserId;
				}
			}
		}

		if (!$ids) {
			$ids = self::getAccountIds();
		}

		$out = array();

		foreach ($ids as $id) {
			$recipient = ConfigboxApprovalRecipients::forAccountId($id);
			if ($recipient) {
				$recipient->canDecide = self::mayPrice($id);
				$out[strtolower($recipient->email)] = $recipient;
			}
		}

		return array_values($out);
	}

	/**
	 * An admin user as a recipient of the pricing mails (ConfigboxApprovalRecipients' shape).
	 *
	 * @param int $backOfficeUserId
	 * @return object|null null for an unknown or blocked admin user
	 */
	protected static function backOfficeRecipient($backOfficeUserId) {

		$account = ConfigboxBackOfficeAccounts::getAccount((int) $backOfficeUserId);

		if (!$account || !empty($account->blocked) || (string) $account->email === '') {
			return null;
		}

		$recipient = new stdClass();
		$recipient->email = (string) $account->email;
		$recipient->name = (string) $account->name;
		$recipient->platformUserId = (int) $account->id;
		$recipient->canDecide = true;
		$recipient->language = isset($account->language) ? (string) $account->language : '';
		$recipient->zone = ConfigboxTimeZoneHelper::getZoneForEmail((string) $account->email);
		$recipient->backOffice = true;

		return $recipient;
	}

	/**
	 * @param object $quote
	 * @return int The platform account of the quote's sales partner's RSM, 0 for none
	 */
	public static function getManagerUserIdOfQuote($quote) {

		if (!(int) $quote->sales_partner_id) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT m.`platform_user_id` FROM `#__cbx_company` AS sp
			JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`
			WHERE sp.`id` = :id", array('id' => (int) $quote->sales_partner_id));

		return (int) $db->loadResult();
	}

	/**
	 * One e-mail to each person who prices a quote that now waits for prices. Quotes priced
	 * automatically are nobody's business here.
	 *
	 * @param int $quoteId
	 * @return int How many went out
	 */
	public static function notifyRequested($quoteId) {

		$quote = self::getQuoteRow($quoteId);

		if (!$quote || $quote->pricing_mode !== 'on_request' || $quote->status !== 'requested') {
			return 0;
		}

		$recipients = self::getRecipients($quote);

		if (!$recipients) {
			KLog::log('Quote '.$quote->quote_number.' waits for prices, but nobody is named to price it (Settings > Quotes > Who prices requested quotes).', 'warning');
			return 0;
		}

		return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_PRICE_RELEASE, function($recipient) use ($quoteId) {
			$mail = self::composeRequestMail($quoteId, $recipient);
			return self::send($recipient->email, $mail);
		}, $recipients);
	}

	/** The mails about a quote: to the people who price it, and to the person who asked */
	const MAIL_REQUESTED = 'requested';
	const MAIL_RELEASED  = 'released';
	const MAIL_DECLINED  = 'declined';
	const MAIL_RETURNED  = 'returned';

	/** @var array[] What was sent in this request: to, subject, html, text, sent - for test automation */
	public static $dispatched = array();

	/**
	 * The mail about a quote request, for one person - in the language and time zone notify() set.
	 *
	 * @param int    $quoteId
	 * @param object $recipient
	 * @return array kind, quoteId, subject, html (the whole framed mail), text (what it says, plain)
	 */
	public static function composeRequestMail($quoteId, $recipient) {

		$detail = self::getDetail($quoteId);
		$quote = $detail['quote'];
		$url = self::getStorefrontUrl(self::getPageLink((int) $quoteId));

		// An admin user of a back office with accounts of its own (Magento) prices in the back office's quote screen
		$platform = KenedoPlatform::p();
		if (!empty($recipient->backOffice) && method_exists($platform, 'getBackOfficeUrl')) {
			$backOfficeUrl = (string) $platform->getBackOfficeUrl('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId);
			if ($backOfficeUrl !== '') {
				$url = $backOfficeUrl;
			}
		}

		$subject = sprintf(KText::_('QUOTE_PRICING_MAIL_SUBJECT', 'Quote %s waits for your prices'), $quote->quote_number);

		$facts = array(
			KText::_('QUOTE_PRICING_FACT_QUOTE', 'Quote') => $quote->quote_number,
			KText::_('QUOTE_PRICING_FACT_CUSTOMER', 'Customer') => $detail['customerName'],
			KText::_('QUOTE_PRICING_FACT_PARTNER', 'Sales partner') => $detail['partner'] ? trim($detail['partner']->company_name.($detail['partner']->partner_code ? ' ('.$detail['partner']->partner_code.')' : '')) : '',
			KText::_('QUOTE_PRICING_FACT_MANAGER', 'Regional sales manager') => $detail['managerName'],
			KText::_('QUOTE_PRICING_FACT_REQUESTED', 'Requested') => $detail['requestedAt'] ? KenedoTimeHelper::getFormatted($detail['requestedAt']) : '',
		);

		$facts = array_filter($facts, function($value) { return (string) $value !== ''; });

		$text = sprintf(KText::_('QUOTE_PRICING_MAIL_INTRO', 'Quote %s waits for your prices.'), $quote->quote_number)."\n\n";

		foreach ($facts as $label => $value) {
			$text .= $label.': '.$value."\n";
		}

		$text .= "\n";

		foreach ($detail['lines'] as $line) {
			$text .= '- '.$line['quantity'].' x '.$line['title'].($line['code'] !== '' ? ' ('.$line['code'].')' : '')."\n";
		}

		$button = KText::_('QUOTE_PRICING_MAIL_BUTTON', 'Set the prices');
		$footer = KText::_('QUOTE_PRICING_MAIL_FOOTER', 'Others may have been told as well - whoever releases the prices first decides. The page asks you to sign in first if needed and then shows this quote.');
		$text .= "\n".$button.': '.$url."\n\n".$footer;

		return self::composeMail(self::MAIL_REQUESTED, $quote, $text, array(
			'subject'     => $subject,
			'facts'       => $facts,
			'lines'       => $detail['lines'],
			'buttonUrl'   => $url,
			'buttonLabel' => $button,
			'footer'      => $footer,
		));
	}

	/**
	 * One mail about a quote: its HTML from the view commerce2quotemail (a template per mail, overridable), in the
	 * store's e-mail frame.
	 *
	 * @param string $kind     One of the MAIL_ constants
	 * @param object $quote    The #__cbx_quote row
	 * @param string $text     The mail as plain text
	 * @param array  $viewVars What the template needs: property of ConfigboxViewCommerce2Quotemail => value
	 * @return array kind, quoteId, subject, html (the whole framed mail), text
	 */
	protected static function composeMail($kind, $quote, $text, array $viewVars) {

		$view = KenedoView::getView('ConfigboxViewCommerce2Quotemail');
		$view->kind = $kind;
		$view->quote = $quote;
		// The view is one object for the whole request: nothing of the mail before stays on it
		foreach ($viewVars + array('intro' => '', 'facts' => array(), 'lines' => array(), 'storeMessage' => '', 'nextText' => '', 'footer' => '') as $name => $value) {
			$view->$name = $value;
		}
		$view->prepareTemplateVars();

		$html = $view->getViewOutput(($kind === self::MAIL_RETURNED) ? 'declined' : $kind);

		return array(
			'kind'    => $kind,
			'quoteId' => (int) $quote->id,
			'subject' => $viewVars['subject'],
			'html'    => ConfigboxMailHelper::frame($html),
			'text'    => $text,
		);
	}

	/**
	 * @param string $to
	 * @param array  $mail As composeMail() answers
	 * @return bool
	 */
	protected static function send($to, array $mail) {

		// A store changes the recipients, the subject or the text, attaches a file - or sends nothing (send = false)
		$mail = ConfigboxMailHelper::askStore('onConfigboxCommerceBeforeQuoteMail', $mail + array('to' => array($to)));

		if (!$mail) {
			return false;
		}

		return ConfigboxMailHelper::sendToAll($mail, self::$dispatched);
	}

	/**
	 * Tells the person who asked for a quote that the store declined it or sent it back for changes -
	 * with the store's message and a button to the quote. In their language and time zone.
	 *
	 * @param int $quoteId
	 * @return bool Whether it went out
	 */
	public static function notifyBuyerOfDecline($quoteId) {

		$quote = self::getQuoteRow($quoteId);

		if (!$quote || !in_array($quote->status, array(Commerce2QuoteService::DECLINE_FINAL, Commerce2QuoteService::DECLINE_RETURN), true)) {
			return false;
		}

		$recipient = self::getBuyerRecipient($quote);

		if (!$recipient) {
			return false;
		}

		$sent = ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_PRICE_RELEASE, function($recipient) use ($quote) {
			$mail = self::composeDeclineMail($quote);
			return self::send($recipient->email, $mail);
		}, array($recipient));

		return $sent > 0;
	}

	/**
	 * Tells the person who asked for a quote that its prices are released - the total, how long the
	 * offer stands and a button to the quote. In their language and time zone. For a sales partner's
	 * quote that is the partner's person who asked (the partner is the buyer of the store's prices).
	 *
	 * Called once per release, by Commerce2QuoteService::release() - which every surface goes through
	 * (pricing page, Approvals page, back office, REST, MCP). Saving prices without releasing them tells
	 * nobody.
	 *
	 * @param int $quoteId
	 * @return bool Whether it went out
	 */
	public static function notifyBuyerOfRelease($quoteId) {

		$quote = self::getQuoteRow($quoteId);

		if (!$quote || empty($quote->released_at)) {
			return false;
		}

		$recipient = self::getBuyerRecipient($quote);

		if (!$recipient) {
			return false;
		}

		$sent = ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_PRICE_RELEASE, function($recipient) use ($quote) {
			$mail = self::composeReleaseMail($quote);
			return self::send($recipient->email, $mail);
		}, array($recipient));

		return $sent > 0;
	}

	/**
	 * The person who asked for the quote, as a recipient (their account's language and time zone when
	 * the address is their account's).
	 *
	 * @param object $quote
	 * @return object|null null when they have no e-mail address (logged)
	 */
	protected static function getBuyerRecipient($quote) {

		$party = Commerce2QuoteService::projectParty((int) $quote->author_party_id);
		$email = ($party && !empty($party['email'])) ? (string) $party['email'] : '';

		if ($email === '') {
			KLog::log('Quote '.$quote->quote_number.' is '.$quote->status.', but whoever asked for it has no e-mail address - nobody was told.', 'warning');
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $quote->author_party_id));
		$userId = (int) $db->loadResult();
		$recipient = $userId ? ConfigboxApprovalRecipients::forAccountId($userId) : null;
		if (!$recipient || strcasecmp($recipient->email, $email) !== 0) {
			$recipient = ConfigboxApprovalRecipients::forAddress($email);
		}

		return $recipient;
	}

	/**
	 * @param object $quote The row, released
	 * @return array kind, quoteId, subject, html, text
	 */
	public static function composeReleaseMail($quote) {

		$url = self::getStorefrontUrl(ConfigboxCommerce2Partner::getDocumentLinkForParty('quote', (int) $quote->id, '', (int) $quote->author_party_id));

		$subject = sprintf(KText::_('QUOTE_RELEASED_MAIL_SUBJECT', 'Your quote %s has its prices'), $quote->quote_number);
		$intro = sprintf(KText::_('QUOTE_RELEASED_MAIL_INTRO', 'We have priced your quote %s. You can look at it now and accept it.'), $quote->quote_number);

		// The amounts in the quote's own currency; the validity is a calendar day, shown as it is stored.
		$facts = array(
			KText::_('QUOTE_RELEASED_MAIL_TOTAL_NET', 'Total, net') => cbdocprice((float) $quote->total_net, $quote),
			KText::_('QUOTE_RELEASED_MAIL_TOTAL_GROSS', 'Total, including tax') => cbdocprice((float) $quote->total_gross, $quote),
		);
		if (!empty($quote->valid_until) && substr((string) $quote->valid_until, 0, 4) !== '0000') {
			$facts[KText::_('QUOTE_RELEASED_MAIL_VALID_UNTIL', 'Valid until')] = KenedoTimeHelper::getFormattedOnly((string) $quote->valid_until, 'date');
		}

		$button = KText::_('QUOTE_DECLINE_MAIL_BUTTON', 'Open the quote');

		$text = $intro."\n\n";
		foreach ($facts as $label => $value) {
			$text .= $label.': '.$value."\n";
		}
		$text .= "\n".$button.': '.$url;

		return self::composeMail(self::MAIL_RELEASED, $quote, $text, array(
			'subject'     => $subject,
			'intro'       => $intro,
			'facts'       => $facts,
			'buttonUrl'   => $url,
			'buttonLabel' => $button,
		));
	}

	/**
	 * @param object $quote The row, declined or returned
	 * @return array kind, quoteId, subject, html, text
	 */
	public static function composeDeclineMail($quote) {

		$returned = ($quote->status === Commerce2QuoteService::DECLINE_RETURN);
		$url = self::getStorefrontUrl(ConfigboxCommerce2Partner::getDocumentLinkForParty('quote', (int) $quote->id, '', (int) $quote->author_party_id));

		$subject = $returned
			? sprintf(KText::_('QUOTE_RETURNED_MAIL_SUBJECT', 'Your quote %s - please make a few changes'), $quote->quote_number)
			: sprintf(KText::_('QUOTE_DECLINED_MAIL_SUBJECT', 'Your quote request %s'), $quote->quote_number);

		$intro = $returned
			? sprintf(KText::_('QUOTE_RETURNED_MAIL_INTRO', 'We looked at your quote request %s and need a few changes before we can price it. This is what we wrote:'), $quote->quote_number)
			: sprintf(KText::_('QUOTE_DECLINED_MAIL_INTRO', 'We looked at your quote request %s and cannot offer it. This is what we wrote:'), $quote->quote_number);

		$next = $returned
			? KText::_('QUOTE_RETURNED_MAIL_NEXT', 'Open the quote and choose Amend: change what is needed and ask for prices again. The quote keeps its number.')
			: KText::_('QUOTE_DECLINED_MAIL_NEXT', 'You can copy the quote into a new request at any time and change it there.');

		$button = KText::_('QUOTE_DECLINE_MAIL_BUTTON', 'Open the quote');
		$message = (string) $quote->store_message;

		$text = $intro."\n\n".$message."\n\n".$next."\n\n".$button.': '.$url;

		return self::composeMail($returned ? self::MAIL_RETURNED : self::MAIL_DECLINED, $quote, $text, array(
			'subject'      => $subject,
			'intro'        => $intro,
			'storeMessage' => $message,
			'nextText'     => $next,
			'buttonUrl'    => $url,
			'buttonLabel'  => $button,
		));
	}

	// ================================================================================================
	// Addresses
	// ================================================================================================

	/**
	 * @param int $quoteId 0: the list
	 * @return string The storefront page, unrouted
	 */
	public static function getPageLink($quoteId = 0) {
		return 'index.php?option=com_configbox&view=quotepricing'.($quoteId ? '&layout=quote&id='.(int) $quoteId : '');
	}

	/**
	 * @param string $link
	 * @return string In full, also when asked from the back office or the command line
	 */
	public static function getStorefrontUrl($link) {
		try {
			return (string) ConfigboxAgentAccessMail::storefrontUrl($link);
		}
		catch (Throwable $e) {
			return rtrim(ConfigboxMailHelper::getSiteBase(), '/').'/'.$link;
		}
	}

	// ================================================================================================
	// One quote
	// ================================================================================================

	/**
	 * @param int $quoteId
	 * @return object|null The #__cbx_quote row
	 */
	public static function getQuoteRow($quoteId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/**
	 * Everything the pricing page shows of a quote - the store's view of it, internal note included.
	 *
	 * @param int $quoteId
	 * @return array|null quote (row), projection (projectQuote, not the buyer's view), customerName,
	 *                    customer (party row), partner (company row incl. manager_*), managerName,
	 *                    lines (id, title, code, quantity, unitNet, calculatedUnitNet, totalNet, taxRate,
	 *                    overrideReason, selections [question, answer]), revisions, declinedBy,
	 *                    requestedAt, releasedAt, releasedBy, internalNote, internalNoteBy, internalNoteAt
	 */
	public static function getDetail($quoteId) {

		$quote = self::getQuoteRow($quoteId);

		if (!$quote) {
			return null;
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $quote->customer_party_id));
		$customer = $db->loadObject();

		$partner = (int) $quote->sales_partner_id ? ConfigboxCommerce2Partner::getPartner((int) $quote->sales_partner_id) : null;

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`", array('id' => (int) $quote->id));
		$lineRows = (array) $db->loadObjectList();

		$lines = array();
		foreach ($lineRows as $row) {

			$snapshot = json_decode((string) $row->product_snapshot, true);
			$title = is_array($snapshot) ? (string) (isset($snapshot['title']) ? $snapshot['title'] : (isset($snapshot['name']) ? $snapshot['name'] : '')) : '';

			$db->setPreparedQuery("SELECT `question_snapshot`, `output_value`, `value` FROM `#__cbx_quote_line_config` WHERE `line_id` = :id AND `show_in_overviews` = 1 ORDER BY `ordering`, `id`", array('id' => (int) $row->id));
			$selections = array();
			foreach ((array) $db->loadObjectList() as $config) {
				$question = json_decode((string) $config->question_snapshot, true);
				$selections[] = array(
					'question' => is_array($question) ? (string) (isset($question['question_title']) ? $question['question_title'] : (isset($question['title']) ? $question['title'] : '')) : '',
					'answer'   => ((string) $config->output_value !== '') ? (string) $config->output_value : (string) $config->value,
				);
			}

			$lines[] = array(
				'id'                => (int) $row->id,
				'title'             => ($title !== '') ? $title : '#'.(int) $row->product_id,
				'code'              => (string) $row->configuration_code,
				'quantity'          => (int) $row->quantity,
				'calculatedUnitNet' => (float) $row->unit_price_net,
				'unitNet'           => ($row->price_override_net !== null) ? (float) $row->price_override_net : (float) $row->unit_price_net,
				// The store's own price (ConfigboxLinePrices): set, and below the list price.
				'own'               => ($row->price_override_net !== null),
				'belowList'         => ($row->price_override_net !== null && round((float) $row->price_override_net, 4) < round((float) $row->unit_price_net, 4)),
				'ownBy'             => !empty($row->approver_price_by_user_id) ? self::getUserName($row->approver_price_by_user_id) : '',
				'ownAt'             => !empty($row->approver_price_at) ? (string) $row->approver_price_at : '',
				'partnerUnitNet'    => ($row->partner_unit_price_net !== null) ? (float) $row->partner_unit_price_net : null,
				'totalNet'          => (float) $row->line_total_net,
				'taxAmount'         => (float) $row->tax_amount,
				'taxRate'           => (float) $row->tax_rate,
				'overrideReason'    => (string) $row->override_reason,
				'selections'        => $selections,
			);
		}

		return array(
			'quote'          => $quote,
			'projection'     => Commerce2QuoteService::projectQuote((int) $quote->id, false),
			'customer'       => $customer,
			'customerName'   => $customer ? (string) $customer->display_name : '',
			'partner'        => $partner,
			'managerName'    => $partner ? (string) $partner->manager_name : '',
			'lines'          => $lines,
			'revisions'      => Commerce2QuoteService::getRevisions((int) $quote->id),
			'declinedBy'     => isset($quote->declined_by_user_id) ? self::getUserName($quote->declined_by_user_id) : '',
			'requestedAt'    => isset($quote->requested_at) && $quote->requested_at ? $quote->requested_at : ($quote->pricing_mode === 'on_request' ? $quote->created_at : null),
			'releasedAt'     => $quote->released_at,
			'releasedBy'     => self::getReleaserName($quote),
			'internalNote'   => isset($quote->internal_note) ? (string) $quote->internal_note : '',
			'internalNoteBy' => isset($quote->internal_note_updated_by_user_id) ? self::getUserName($quote->internal_note_updated_by_user_id) : '',
			'internalNoteAt' => isset($quote->internal_note_updated_at) ? $quote->internal_note_updated_at : null,
		);
	}

	/**
	 * Keeps the internal note of a quote, with who wrote it and when.
	 *
	 * @param int    $quoteId
	 * @param string $note '' removes it
	 * @param int    $byUserId 0: the person deciding in this request
	 * @return bool Whether it changed
	 */
	public static function setInternalNote($quoteId, $note, $byUserId = 0) {

		$quote = self::getQuoteRow($quoteId);
		$note = trim((string) $note);

		if (!$quote || !property_exists($quote, 'internal_note') || (string) $quote->internal_note === $note) {
			return false;
		}

		$byUserId = $byUserId ? (int) $byUserId : (int) ConfigboxApprovals::getCurrentUserId();

		// updateObject() skips NULLs - written by hand so that removing it really removes it.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `internal_note` = :note, `internal_note_updated_at` = :now, `internal_note_updated_by_user_id` = :by WHERE `id` = :id", array(
			'note' => ($note !== '') ? $note : null,
			'now'  => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
			'by'   => $byUserId ? $byUserId : null,
			'id'   => (int) $quoteId,
		));
		$db->query();

		return true;
	}

	// ================================================================================================
	// Adjusting and releasing - the one way every page does it
	// ================================================================================================

	/**
	 * Why a line's stored reason for its price is not worth showing: the places it was set from, which
	 * the page says otherwise ("Own price · who"). Any other reason (an assistant's, an import's) is shown.
	 */
	const SILENT_PRICE_REASONS = array('pricing_page', 'approvals_page', 'approvals', 'admin', 'api');

	/**
	 * The unit prices a form posted (`unit_price[<line id>]`), as the release takes them: a decimal comma
	 * read as a point, an empty field left out (the line keeps what it has).
	 *
	 * @param mixed $posted KRequest::getVar('unit_price')
	 * @return string[] line id => unit net
	 */
	public static function postedUnitPrices($posted) {

		$prices = array();

		foreach ((array) $posted as $lineId => $price) {
			$price = str_replace(',', '.', trim((string) $price));
			if ($price !== '') {
				$prices[(int) $lineId] = $price;
			}
		}

		return $prices;
	}

	/**
	 * Saves the store's own line prices and the quote's discount - from the back-office quote, the
	 * storefront pricing page and the approvals page alike: who may (ConfigboxLinePrices::getStaffBlocker()),
	 * then ConfigboxLinePrices::setStorePrices(), which checks the store's setting and the quote's state
	 * again and records who set which price.
	 *
	 * @param int    $quoteId
	 * @param mixed  $postedUnitPrices KRequest::getVar('unit_price') - line id => unit net; '' or the list
	 *                                 price = back to the list price
	 * @param string|false $discountPct false: unchanged; '' none; a percentage
	 * @param bool   $backOffice       Whose rules: the back office's (true) or the storefront's
	 * @param string $reason           pricing_page | approvals_page | admin
	 * @return string The warning to show when a price is now below the list price, '' otherwise
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function savePrices($quoteId, $postedUnitPrices, $discountPct, $backOffice, $reason) {

		$blocker = ConfigboxLinePrices::getStaffBlocker(self::getQuoteRow($quoteId), $backOffice);

		if ($blocker !== '') {
			throw new KenedoValidationException($blocker);
		}

		ConfigboxLinePrices::setStorePrices($quoteId, (array) $postedUnitPrices, (int) ConfigboxApprovals::getCurrentUserId(), $discountPct, $reason);

		// Below the list price is the store's call - saved, and said.
		return ConfigboxLinePrices::getBelowListWarning($quoteId);
	}

	/**
	 * Releases the prices of a quote that waits for them - from the back-office quote, the storefront
	 * pricing page and the approvals page alike. A discount sent along is saved first (where the person may
	 * set prices); the release then takes the posted unit prices and the validity, through the approvals
	 * model (ConfigboxApprovals::decide(TYPE_PRICE_RELEASE): first decision wins).
	 *
	 * @param int          $quoteId
	 * @param mixed        $postedUnitPrices KRequest::getVar('unit_price')
	 * @param string|null  $discountPct      null: not sent
	 * @param string       $validUntil       Y-m-d, '' for the store's default validity
	 * @param bool         $backOffice
	 * @param string       $reason
	 * @return string The below-list warning, '' for none
	 * @throws ConfigboxApprovalDecidedException|KenedoValidationException
	 */
	public static function releasePrices($quoteId, $postedUnitPrices, $discountPct, $validUntil, $backOffice, $reason) {

		if ($discountPct !== null && ConfigboxLinePrices::getStaffBlocker(self::getQuoteRow($quoteId), $backOffice) === '') {
			ConfigboxLinePrices::setStorePrices($quoteId, array(), (int) ConfigboxApprovals::getCurrentUserId(), (string) $discountPct, $reason);
		}

		ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_PRICE_RELEASE, $quoteId, true, '', array(
			'unit_prices' => self::postedUnitPrices($postedUnitPrices),
			'valid_until' => trim((string) $validUntil),
			'reason'      => $reason,
		));

		return ConfigboxLinePrices::getBelowListWarning($quoteId);
	}

	/**
	 * @param int|string|null $platformUserId
	 * @return string The account's name, '' for nobody
	 */
	public static function getReleaserName($quote) {

		if (empty($quote->released_by_user_id)) {
			return '';
		}

		if (!empty($quote->released_in_back_office)) {
			$account = ConfigboxBackOfficeAccounts::getAccount((int) $quote->released_by_user_id);
			return ($account && isset($account->name)) ? (string) $account->name : '#'.(int) $quote->released_by_user_id;
		}

		return self::getUserName($quote->released_by_user_id);
	}

	/**
	 * @param int $platformUserId
	 * @return string The name of a platform account (a customer on Magento), '' for none
	 */
	public static function getUserName($platformUserId) {

		$key = (string) (int) $platformUserId;

		if (!(int) $platformUserId) {
			return '';
		}

		if (!isset(self::$names[$key])) {
			$account = ConfigboxApprovalRecipients::getAccount((int) $platformUserId);
			self::$names[$key] = $account ? (string) $account->name : '#'.$key;
		}

		return self::$names[$key];
	}

	// ================================================================================================
	// The list - one query for the storefront page and the back office's Quotes
	// ================================================================================================

	/**
	 * The filters the lists offer, with their defaults.
	 *
	 * @return array name => default
	 */
	public static function getFilterDefaults() {
		return array(
			'pricing'        => '',   // auto | on_request | '' (both)
			'from'           => '',   // partners (raised by a sales partner) | direct (direct customers) | '' (both)
			'status'         => '',
			'manager'        => 0,    // regional sales manager id
			'partner'        => 0,    // sales partner (company) id
			'customer'       => '',   // words of the customer's or company's name
			'q'              => '',   // quote number or sales partner code
			'requested_from' => '',
			'requested_to'   => '',
			'released_from'  => '',
			'released_to'    => '',
			'released_by'    => 0,
			'awaiting'       => 0,    // only quotes waiting for prices
			'overdue'        => 0,    // sent quotes past their validity
			'amount_min'     => '',
			'amount_max'     => '',
			'country'        => '',   // the sales partner's country (ISO code)
			'reference'      => '',   // part of the buyer's own reference
			'cost_center'    => '',   // part of the buyer's cost centre
		);
	}

	/**
	 * The address of the back office's Quotes with its filter panel set to exactly these filters - every
	 * other one lifted, as the panel is remembered.
	 *
	 * @param array $filters name => value (getFilterDefaults()); empty = all quotes
	 * @return string The address, before routing
	 */
	public static function getListLink(array $filters) {

		$link = 'index.php?option=com_configbox&controller=quotes';

		if (!$filters) {
			return $link.'&qp_reset=1';
		}

		return $link.'&'.http_build_query(array('qp_apply' => 1, 'qp' => $filters), '', '&');
	}

	/**
	 * @param array $input Raw (request) values
	 * @return array The filters, cleaned
	 */
	public static function cleanFilters(array $input) {

		$out = self::getFilterDefaults();

		foreach ($out as $name => $default) {

			if (!isset($input[$name])) {
				continue;
			}

			$value = is_array($input[$name]) ? '' : trim((string) $input[$name]);

			if (is_int($default)) {
				$out[$name] = (int) $value;
			}
			elseif (in_array($name, array('requested_from', 'requested_to', 'released_from', 'released_to'), true)) {
				$out[$name] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
			}
			elseif (in_array($name, array('amount_min', 'amount_max'), true)) {
				$out[$name] = is_numeric(str_replace(',', '.', $value)) ? (string) (float) str_replace(',', '.', $value) : '';
			}
			else {
				$out[$name] = mb_substr($value, 0, 100);
			}
		}

		if (!in_array($out['from'], array('', 'partners', 'direct'), true)) {
			$out['from'] = '';
		}

		if (!in_array($out['pricing'], array('', 'auto', 'on_request'), true)) {
			$out['pricing'] = '';
		}

		if ($out['status'] !== '' && !array_key_exists($out['status'], ConfigboxCommerceEnums::quoteStatus())) {
			$out['status'] = '';
		}

		$out['country'] = preg_match('/^[A-Za-z]{2}$/', $out['country']) ? strtoupper($out['country']) : '';

		return $out;
	}

	/**
	 * The quotes that match, newest request first - narrowed to their own partners' for a regional
	 * sales manager.
	 *
	 * @param array $filters cleanFilters()
	 * @param int   $limit
	 * @param int   $offset
	 * @return array rows (object[]: id, quote_number, status, pricing_mode, created_at, requested_at,
	 *               released_at, released_by_user_id, released_by (name), valid_until, total_net,
	 *               currency, customer_name, partner_id, partner_name, partner_code, manager_id,
	 *               manager_name, country_code), total (int)
	 */
	public static function find(array $filters, $limit = 50, $offset = 0) {

		$conditions = self::getConditions($filters);
		$params = $conditions['params'];
		$requested = "COALESCE(q.`requested_at`, q.`created_at`)";
		$from = self::FROM." WHERE ".implode(' AND ', $conditions['where']);

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT COUNT(*) ".$from, $params);
		$total = (int) $db->loadResult();

		$db->setPreparedQuery("SELECT q.`id`, q.`quote_number`, q.`status`, q.`pricing_mode`, q.`created_at`, ".$requested." AS `requested_at`,
				q.`released_at`, q.`released_by_user_id`, q.`released_in_back_office`, q.`valid_until`, q.`total_net`, q.`currency`, q.`revision`,
				c.`display_name` AS `customer_name`, sp.`id` AS `partner_id`, sp.`company_name` AS `partner_name`, sp.`partner_code`,
				m.`id` AS `manager_id`, m.`display_name` AS `manager_name`, sp.`country_code`
			".$from."
			ORDER BY ".$requested." DESC, q.`id` DESC
			LIMIT ".max(0, (int) $offset).", ".max(1, min(500, (int) $limit)), $params);
		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$row->released_by = self::getReleaserName($row);
		}

		return array('rows' => $rows, 'total' => $total);
	}

	/** The tables the lists' filters read */
	const FROM = "FROM `#__cbx_quote` AS q
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = q.`customer_party_id`
			LEFT JOIN `#__cbx_company` AS sp ON sp.`id` = q.`sales_partner_id`
			LEFT JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`";

	/**
	 * The filters as one SQL condition on a quote id column - for the back office's Quotes list,
	 * which is a Kenedo listing and takes plain conditions (ConfigboxModelQuote::getAccessWheres()).
	 *
	 * @param array  $filters
	 * @param string $idColumn The quote id column of the listing's query, quoted
	 * @return string '' when no filter is set
	 */
	public static function getListCondition(array $filters, $idColumn) {

		$conditions = self::getConditions($filters, false);

		if (count($conditions['where']) <= 1) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$sql = "SELECT q.`id` ".self::FROM." WHERE ".implode(' AND ', $conditions['where']);

		// The values inline, escaped - in one pass, so a value can never be read as a placeholder.
		$params = $conditions['params'];
		$sql = preg_replace_callback('/:([A-Za-z_][A-Za-z0-9_]*)/', function($match) use ($params, $db) {
			if (!array_key_exists($match[1], $params)) {
				return $match[0];
			}
			$value = $params[$match[1]];
			return (is_int($value) || is_float($value)) ? (string) $value : "'".$db->getEscaped((string) $value)."'";
		}, $sql);

		return $idColumn.' IN ('.$sql.')';
	}

	/**
	 * @param array $filters Raw or clean
	 * @param bool  $withScope Add the regional sales manager's narrowing (the Kenedo listing adds its own)
	 * @return array where (string[]), params
	 */
	protected static function getConditions(array $filters, $withScope = true) {

		$filters = self::cleanFilters($filters);
		$where = array('1 = 1');
		$params = array();

		if ($filters['pricing'] !== '') {
			$where[] = 'q.`pricing_mode` = :pricing';
			$params['pricing'] = $filters['pricing'];
		}

		if ($filters['from'] === 'partners') {
			$where[] = 'q.`sales_partner_id` IS NOT NULL';
		}
		elseif ($filters['from'] === 'direct') {
			$where[] = 'q.`sales_partner_id` IS NULL';
		}

		if ($filters['awaiting']) {
			$where[] = "q.`status` = 'requested'";
		}
		elseif ($filters['status'] !== '') {
			$where[] = 'q.`status` = :status';
			$params['status'] = $filters['status'];
		}

		if ($filters['overdue']) {
			$where[] = "(q.`status` = 'expired' OR (q.`status` IN ('draft', 'sent') AND q.`valid_until` IS NOT NULL AND q.`valid_until` < :today))";
			$params['today'] = Commerce2QuoteService::storeToday();
		}

		if ($filters['manager']) {
			$where[] = 'sp.`regional_sales_manager_id` = :manager';
			$params['manager'] = (int) $filters['manager'];
		}

		if ($filters['partner']) {
			$where[] = 'q.`sales_partner_id` = :partner';
			$params['partner'] = (int) $filters['partner'];
		}

		if ($filters['customer'] !== '') {
			$where[] = '(c.`display_name` LIKE :customer OR c.`email` LIKE :customer2)';
			$params['customer'] = '%'.$filters['customer'].'%';
			$params['customer2'] = '%'.$filters['customer'].'%';
		}

		if ($filters['q'] !== '') {
			$where[] = '(q.`quote_number` LIKE :q OR sp.`partner_code` = :code)';
			$params['q'] = '%'.$filters['q'].'%';
			$params['code'] = $filters['q'];
		}

		$requested = "COALESCE(q.`requested_at`, q.`created_at`)";

		foreach (array('requested_from' => array($requested, '>='), 'requested_to' => array($requested, '<'), 'released_from' => array('q.`released_at`', '>='), 'released_to' => array('q.`released_at`', '<')) as $name => $spec) {
			if ($filters[$name] !== '') {
				$value = ($spec[1] === '<') ? date('Y-m-d', strtotime($filters[$name].' +1 day')) : $filters[$name];
				$where[] = $spec[0].' '.$spec[1].' :'.$name;
				$params[$name] = $value.' 00:00:00';
			}
		}

		if ($filters['released_by']) {
			$where[] = 'q.`released_by_user_id` = :releasedBy';
			$params['releasedBy'] = (int) $filters['released_by'];
		}

		if ($filters['amount_min'] !== '') {
			$where[] = 'q.`total_net` >= :amountMin';
			$params['amountMin'] = (float) $filters['amount_min'];
		}

		if ($filters['amount_max'] !== '') {
			$where[] = 'q.`total_net` <= :amountMax';
			$params['amountMax'] = (float) $filters['amount_max'];
		}

		if ($filters['country'] !== '') {
			$where[] = 'sp.`country_code` = :country';
			$params['country'] = $filters['country'];
		}

		foreach (array('reference' => 'customer_reference', 'cost_center' => 'cost_center') as $name => $column) {
			if ($filters[$name] !== '') {
				$param = ($name === 'reference') ? 'reference' : 'costCenter';
				$where[] = 'q.`'.$column.'` LIKE :'.$param;
				$params[$param] = '%'.$filters[$name].'%';
			}
		}

		// A regional sales manager sees their own partners' quotes only.
		if ($withScope && ConfigboxCommerce2ManagerScope::isRestricted()) {
			$partnerIds = array_map('intval', ConfigboxCommerce2ManagerScope::getVisiblePartnerIds());
			$where[] = $partnerIds ? 'q.`sales_partner_id` IN ('.implode(',', $partnerIds).')' : '0 = 1';
		}

		return array('where' => $where, 'params' => $params);
	}

	/**
	 * The choices of the list's dropdowns.
	 *
	 * @return array managers (id => name), partners (id => name (code)), releasedBy (user id => name), countries (code => code)
	 */
	public static function getFilterChoices() {

		$db = KenedoPlatform::getDb();
		$restricted = ConfigboxCommerce2ManagerScope::isRestricted();
		$visible = $restricted ? array_map('intval', ConfigboxCommerce2ManagerScope::getVisiblePartnerIds()) : array();
		$partnerWhere = $restricted ? ($visible ? ' AND sp.`id` IN ('.implode(',', $visible).')' : ' AND 0 = 1') : '';

		$db->setQuery("SELECT `id`, `display_name` FROM `#__cbx_regional_sales_manager` ORDER BY `display_name`");
		$managers = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$managers[(int) $row->id] = (string) $row->display_name;
		}

		$db->setQuery("SELECT sp.`id`, sp.`company_name`, sp.`partner_code`, sp.`country_code` FROM `#__cbx_company` AS sp
			WHERE sp.`id` IN (SELECT DISTINCT `sales_partner_id` FROM `#__cbx_quote` WHERE `sales_partner_id` IS NOT NULL)".$partnerWhere."
			ORDER BY sp.`company_name`");
		$partners = array();
		$countries = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$partners[(int) $row->id] = trim((string) $row->company_name.($row->partner_code ? ' ('.$row->partner_code.')' : ''));
			if ((string) $row->country_code !== '') {
				$countries[(string) $row->country_code] = (string) $row->country_code;
			}
		}
		ksort($countries);

		$db->setQuery("SELECT DISTINCT `released_by_user_id` FROM `#__cbx_quote` WHERE `released_by_user_id` IS NOT NULL");
		$releasedBy = array();
		foreach ((array) $db->loadResultList() as $userId) {
			$releasedBy[(int) $userId] = self::getUserName($userId);
		}
		asort($releasedBy);

		return array('managers' => $restricted ? array() : $managers, 'partners' => $partners, 'releasedBy' => $releasedBy, 'countries' => $countries);
	}

}
