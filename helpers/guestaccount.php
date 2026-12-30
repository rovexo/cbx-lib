<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxGuestAccount - visitors order and request quotes without signing in first; their customer account is made
 * on the way.
 *
 * THE WAY. The Commerce checkout and the quote request ask a visitor for their details (part 'guestdetails' of the
 * views commerce2checkout and commerce2exit). Opening or filling in the page makes nothing. On "Place order" or
 * "Request a quote", after everything else was checked, create() makes the account - the host's user, the customer
 * record the visitor had already (their cart stays on it) and the party quotes and orders belong to - and signs this
 * browser in. From there everything goes on as for any customer. The host's own "users may register" switch does not
 * matter: the store makes the account.
 *
 * SAVING A CART (ConfigboxControllerSaveorder) makes the account the same way, from the store's customer form.
 *
 * THE E-MAIL (ConfigboxUserHelper::sendRegistrationEmail(): the sign-in address and a link to choose a password, which
 * has no end date, never a password) goes out once, when the quote request is stored (Commerce2QuoteService::createFromCart()) or the order
 * came in (ConfigboxCommerce2OrderMail) - not for a payment that was only started. Until then it is owed
 * (mail_sent_at NULL). Somebody who left before that gets in with "Forgot your password".
 *
 * AN ADDRESS THAT HAS AN ACCOUNT is refused with "please sign in" (getIssues()): nobody is signed in to, or given
 * anything of, an account they did not sign in to.
 *
 * NOT CONFIRMED YET. Anybody can type any address. Until the person used the link or a code from an e-mail
 * (confirm()), the account gets nothing that is given by e-mail address: assertConfirmed() stands in front of adding
 * somebody to a company or a sales partner, and of the store's invitations.
 *
 * FOR A STORE (docs/customization/storefront/checkout-and-quotes.md):
 *   onConfigboxCommerceGuestAllowed(&$allowed, $purpose)             false sends visitors to the sign-in page
 *   onConfigboxCommerceBeforeGuestAccount(&$details, $purpose)       a KenedoValidationException refuses, with its message
 *   onConfigboxCommerceGuestAccountMade($cbUserId, $partyId, $purpose)
 */
class ConfigboxGuestAccount {

	const PURPOSE_ORDER = 'order';
	const PURPOSE_QUOTE = 'quote';
	/** "Save cart for later": the form is the store's customer form of Save Order, so it says which fields are needed */
	const PURPOSE_SAVE = 'save';

	/** The fields of the part 'guestdetails', as they are posted */
	const FIELDS = array('guest_email', 'guest_first_name', 'guest_last_name', 'guest_company', 'guest_phone');

	/** What a refused form gives back to the page (keepEntries()) */
	const SESSION_KEPT = 'commerce2_guest_entries';
	/** What the server found wrong at the form's fields, for the page it sends the visitor back to (keepIssues()) */
	const SESSION_ISSUES = 'commerce2_field_issues';

	/** The account was made in this visit, the next order or quote page says so (takeNotice()) */
	const SESSION_NOTICE = 'commerce2_guest_notice';

	const ISSUE_ACCOUNT_EXISTS = 'ACCOUNT_EXISTS';

	/** @var bool[] purpose => answer of isAllowed() */
	protected static $allowed = array();

	/**
	 * Whether somebody who is not signed in may go on to the checkout or the quote request. What their customer group
	 * allows is another question (ConfigboxCommerce2DirectOrder).
	 *
	 * Saving a cart is not asked about here: it needs an account on every store, and makes one.
	 *
	 * @param string $purpose PURPOSE_ORDER or PURPOSE_QUOTE
	 * @return bool
	 */
	public static function isAllowed($purpose) {

		if (!isset(self::$allowed[$purpose])) {
			$allowed = ConfigboxCommerce2Settings::isEnabled() && ConfigboxUpdateHelper::tableExists('#__cbx_guest_account');
			if ($allowed) {
				KenedoObserver::triggerEvent('onConfigboxCommerceGuestAllowed', array(&$allowed, (string) $purpose));
			}
			self::$allowed[$purpose] = (bool) $allowed;
		}

		return self::$allowed[$purpose];
	}

	/**
	 * @return string[] field => what the visitor posted, trimmed
	 */
	public static function getPosted() {

		$details = array();

		foreach (self::FIELDS as $field) {
			$details[$field] = trim(KRequest::getString($field, ''));
		}

		// With its country code, as every phone number is stored
		if ($details['guest_phone'] !== '') {
			$country = strtoupper(KRequest::getKeyword('ship_country_code', ''));
			$details['guest_phone'] = (string) ConfigboxPhoneHelper::normalize($details['guest_phone'], ($country !== '') ? $country : ConfigboxPhoneHelper::getStoreCountryCode());
		}

		return $details;
	}

	/**
	 * What is missing or wrong about a visitor's details - every field, not the first.
	 *
	 * @param string[] $details getPosted()
	 * @param string   $purpose PURPOSE_SAVE leaves the names to the customer form
	 * @return array[] field => {code, message}, empty when all is well
	 */
	public static function getIssues(array $details, $purpose = self::PURPOSE_ORDER) {

		$issues = array();
		$email = isset($details['guest_email']) ? (string) $details['guest_email'] : '';

		if ($email === '') {
			$issues['guest_email'] = array('code' => 'REQUIRED', 'message' => KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.'));
		}
		elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$issues['guest_email'] = array('code' => 'INVALID_VALUE', 'message' => KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.'));
		}
		elseif (self::hasAccount($email)) {
			$issues['guest_email'] = array('code' => self::ISSUE_ACCOUNT_EXISTS, 'message' => self::getAccountExistsMessage());
		}

		if ($purpose === self::PURPOSE_SAVE) {
			return $issues;
		}

		if (empty($details['guest_first_name'])) {
			$issues['guest_first_name'] = array('code' => 'REQUIRED', 'message' => KText::_('CUSTOMER_FIELD_FIRST_NAME_MISSING', 'Enter the first name.'));
		}

		if (empty($details['guest_last_name'])) {
			$issues['guest_last_name'] = array('code' => 'REQUIRED', 'message' => KText::_('CUSTOMER_FIELD_LAST_NAME_MISSING', 'Enter the last name.'));
		}

		return $issues;
	}

	/**
	 * @return string
	 */
	public static function getAccountExistsMessage() {
		return KText::_('COMMERCE2_GUEST_ACCOUNT_EXISTS', 'There is already a customer account with this address. Please sign in to continue.');
	}

	/**
	 * Whether the address belongs to somebody who can sign in: a customer of the shop, or a user of the host that never
	 * bought anything (an administrator).
	 *
	 * @param string $email
	 * @return bool
	 */
	public static function hasAccount($email) {

		if (ConfigboxInvitationHelper::findAccountWithoutLinking($email) !== 0) {
			return true;
		}

		$platform = KenedoPlatform::p();

		return method_exists($platform, 'getPlatformUserIdByEmail') && (bool) $platform->getPlatformUserIdByEmail(trim((string) $email));
	}

	/**
	 * Makes the visitor's account and signs this browser in. Called last, when nothing else stands against the order or
	 * the quote request.
	 *
	 * @param string[] $details getPosted()
	 * @param string   $purpose PURPOSE_ORDER, PURPOSE_QUOTE or PURPOSE_SAVE
	 * @return int The person's party; 0 with Commerce off
	 * @throws KenedoValidationException when the details are not complete, the address has an account, or the host refuses
	 */
	public static function create(array $details, $purpose) {

		KenedoObserver::triggerEvent('onConfigboxCommerceBeforeGuestAccount', array(&$details, (string) $purpose));

		$email = (string) $details['guest_email'];
		$lock = 'cbx-guest-'.md5(strtolower($email));

		// The currency the guest chose in the switcher: signing in drops it (applyPreferredCurrency()), so it is kept
		// here and becomes the new account's own - the order is in the currency the checkout showed.
		$chosenCurrencyId = ConfigboxCurrencyHelper::customersMaySwitch() ? (int) KSession::get('currency_id', 0, 'com_configbox') : 0;
		$db = KenedoPlatform::getDb();

		// Two windows or two quick clicks: the second waits, and finds the account of the first
		$db->setPreparedQuery("SELECT GET_LOCK(:name, 15)", array('name' => $lock));
		if ((int) $db->loadResult() !== 1) {
			throw new KenedoValidationException(KText::_('COMMERCE2_GUEST_ACCOUNT_FAILED', 'Your details could not be saved just now. Please try again in a moment.'));
		}

		try {
			$cbUserId = self::getAccountOfThisVisit($email);

			if (!$cbUserId) {

				$issues = self::getIssues($details, $purpose);
				if ($issues) {
					throw new KenedoValidationException(implode(' ', array_column($issues, 'message')));
				}

				$limit = ConfigboxRateLimitHelper::hit('guest_account');
				if (!$limit['allowed']) {
					throw new KenedoValidationException(KText::_('COMMERCE2_GUEST_TOO_MANY', 'Too many attempts. Please try again later, or sign in.'));
				}

				$cbUserId = self::register($details, $purpose);
			}

			if (self::signsIn() && ConfigboxUserHelper::loginUser($cbUserId) == false) {
				throw new KenedoValidationException(KText::_('COMMERCE2_GUEST_NO_SIGN_IN', 'Your customer account was created, but we could not sign you in. Please choose "Forgot your password" on the sign-in page.'));
			}
		}
		finally {
			$db->setPreparedQuery("SELECT RELEASE_LOCK(:name)", array('name' => $lock));
			$db->loadResult();
		}

		ConfigboxUserHelper::resetUserCache();

		if ($chosenCurrencyId && self::signsIn()) {
			self::keepChosenCurrency($cbUserId, $chosenCurrencyId);
		}

		$isCommerce = ConfigboxCommerce2Settings::isEnabled();
		$partyId = $isCommerce ? (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId) : 0;

		if ($isCommerce && !$partyId) {
			throw new Exception('No party could be made for the new customer '.(int) $cbUserId.'.');
		}

		if ($partyId && !empty($details['guest_phone'])) {
			$db->setPreparedQuery("UPDATE `#__cbx_party` SET `phone` = :phone WHERE `id` = :id AND (`phone` IS NULL OR `phone` = '')", array('phone' => $details['guest_phone'], 'id' => $partyId));
			$db->query();
		}

		KSession::delete(self::SESSION_KEPT);
		if ($purpose !== self::PURPOSE_SAVE) {
			KSession::set(self::SESSION_NOTICE, 1);
		}

		KenedoObserver::triggerEvent('onConfigboxCommerceGuestAccountMade', array((int) $cbUserId, $partyId, (string) $purpose));

		return $partyId;
	}

	/**
	 * The guest's currency becomes the new account's preferred one, unless the account already has one - an
	 * account's own choice wins, as on any sign-in. ConfigboxDocumentCurrency::savePreference() also shows it in the
	 * storefront again.
	 *
	 * @param int $cbUserId
	 * @param int $currencyId The switcher's choice before signing in
	 * @return void
	 */
	protected static function keepChosenCurrency($cbUserId, $currencyId) {

		if (ConfigboxDocumentCurrency::getPreferredForCbUser((int) $cbUserId)) {
			return;
		}

		try {
			ConfigboxDocumentCurrency::savePreference((int) $cbUserId, (int) $currencyId);
		}
		catch (KenedoValidationException $e) {
			// A currency disabled meanwhile: the store's default, as before
			KLog::log('Guest account '.(int) $cbUserId.': the chosen currency '.(int) $currencyId.' was not kept: '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * The account another window of this very visit made a moment ago: the visitor's own customer record, linked
	 * meanwhile, with the same address.
	 *
	 * @param string $email
	 * @return int 0 for none
	 */
	protected static function getAccountOfThisVisit($email) {

		$cbUserId = (int) ConfigboxUserHelper::getUserId();

		if (!$cbUserId) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT u.`id` FROM `#__cbx_users` AS u
			JOIN `#__cbx_guest_account` AS g ON g.`user_id` = u.`id`
			WHERE u.`id` = :id AND u.`billing_email` = :email AND g.`confirmed_at` IS NULL AND g.`created_at` > :since",
			array('id' => $cbUserId, 'email' => (string) $email, 'since' => gmdate('Y-m-d H:i:s', time() - 60)));

		return (int) $db->loadResult();
	}

	/**
	 * The host's user and the customer record behind it: the one the visitor has already, so their cart stays theirs.
	 *
	 * @param string[] $details
	 * @param string   $purpose
	 * @return int ConfigBox user id
	 * @throws KenedoValidationException
	 */
	protected static function register(array $details, $purpose) {

		$cbUserId = (int) ConfigboxUserHelper::getUserId();

		if (!$cbUserId) {
			$cbUserId = (int) ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($cbUserId);
		}

		$user = clone ConfigboxUserHelper::getUser($cbUserId, NULL, false);
		$user->billing_email = $details['guest_email'];
		$user->billing_first_name = $details['guest_first_name'];
		$user->billing_last_name = $details['guest_last_name'];

		$registration = ConfigboxUserHelper::registerPlatformUser($user, NULL, true);

		if (!$registration) {
			KLog::log('The account of a visitor could not be made: '.ConfigboxUserHelper::getError(), 'error');
			throw new KenedoValidationException(KText::_('COMMERCE2_GUEST_ACCOUNT_FAILED', 'Your details could not be saved just now. Please try again in a moment.'));
		}

		// Linked before the sign-in, which would make a second customer record otherwise
		ConfigboxUserHelper::linkUserToPlatformUser($cbUserId, $registration->platformUserId, $details['guest_first_name'], $details['guest_last_name'], $details['guest_email'], $registration->passwordEncrypted);

		$db = KenedoPlatform::getDb();

		foreach (array('billing_phone' => 'guest_phone', 'billing_company_name' => 'guest_company') as $column => $field) {
			if (!empty($details[$field])) {
				$db->setPreparedQuery("UPDATE `#__cbx_users` SET `".$column."` = :value WHERE `id` = :id", array('value' => $details[$field], 'id' => $cbUserId));
				$db->query();
			}
		}

		self::recordAccount($cbUserId, $registration->platformUserId, $purpose, (string) KText::getLanguageTag());

		ConfigboxUserHelper::resetUserCache($cbUserId);

		// An account is an account, however it was made: the same event as the registration form's (webhooks listen)
		KenedoObserver::triggerEvent('onCustomerRegistration', array(ConfigboxUserHelper::getUser($cbUserId, NULL, false)));

		return $cbUserId;
	}

	/**
	 * Notes that an account was made on the way: its access e-mail is owed, its address not confirmed. For a host that
	 * makes the account itself (an order of the host's own checkout): call this once, then sendMailOfAccount().
	 *
	 * @param int        $cbUserId
	 * @param int|string $platformUserId
	 * @param string     $source       PURPOSE_ORDER, PURPOSE_QUOTE or a word of the host's
	 * @param string     $languageTag  The language of the e-mail, '' for the shop's
	 */
	public static function recordAccount($cbUserId, $platformUserId, $source, $languageTag = '') {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_guest_account` (`user_id`, `platform_user_id`, `source`, `language_tag`, `password_mark`, `created_at`) VALUES (:user, :platform, :source, :language, :mark, :now)",
			array('user' => (int) $cbUserId, 'platform' => (string) $platformUserId, 'source' => (string) $source, 'language' => (string) $languageTag, 'mark' => ConfigboxPasswordSetup::getPasswordMark($platformUserId), 'now' => gmdate('Y-m-d H:i:s')));
		$db->query();
	}

	/**
	 * Whether the host signs the visitor in to the account that was made for them. A host that does not (its optional
	 * method signsInSilentAccounts() answers false) leaves them a visitor: the quote or order comes by e-mail.
	 *
	 * @return bool
	 */
	public static function signsIn() {
		$platform = KenedoPlatform::p();
		return method_exists($platform, 'signsInSilentAccounts') == false || (bool) $platform->signsInSilentAccounts();
	}

	/**
	 * After the quote or order on a host that does not sign in (signsIn()): this visit goes on as a new visitor's, not
	 * on the customer record that belongs to the account now.
	 */
	public static function leaveAccount() {
		if (self::signsIn() == false) {
			ConfigboxUserHelper::setUserId(0);
			ConfigboxUserHelper::resetUserCache();
		}
	}

	// ================================================================================================
	// The access e-mail
	// ================================================================================================

	/**
	 * Sends the access e-mail of a person's account, if it is still owed. Never throws: the order or quote stands.
	 *
	 * @param int $partyId Who ordered or asked for the quote
	 */
	public static function sendOwedMail($partyId) {

		if (!$partyId || ConfigboxUpdateHelper::tableExists('#__cbx_guest_account') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT g.`user_id` FROM `#__cbx_guest_account` AS g
			JOIN `#__cbx_party` AS p ON p.`platform_user_id` = g.`platform_user_id`
			WHERE p.`id` = :party AND g.`mail_sent_at` IS NULL", array('party' => (int) $partyId));
		$cbUserId = (int) $db->loadResult();

		if ($cbUserId) {
			self::sendMailOfAccount($cbUserId);
		}
	}

	/**
	 * The same for an account (recordAccount()): the sign-in address and a link without an end date to choose the
	 * password, once. Never throws.
	 *
	 * @param int $cbUserId
	 * @return bool Whether it went out now
	 */
	public static function sendMailOfAccount($cbUserId) {

		$row = null;
		$db = KenedoPlatform::getDb();

		try {

			$db->setPreparedQuery("SELECT `user_id`, `language_tag` FROM `#__cbx_guest_account` WHERE `user_id` = :user AND `mail_sent_at` IS NULL", array('user' => (int) $cbUserId));
			$row = $db->loadObject();

			if (!$row) {
				return false;
			}

			// Whoever notes it first sends it: the customer's return and the provider's message come at the same time
			$db->setPreparedQuery("UPDATE `#__cbx_guest_account` SET `mail_sent_at` = :now WHERE `user_id` = :user AND `mail_sent_at` IS NULL",
				array('now' => gmdate('Y-m-d H:i:s'), 'user' => (int) $row->user_id));
			$db->query();

			if ((int) $db->getAffectedRows() !== 1) {
				return false;
			}

			$sent = ConfigboxCommerce2OrderMail::inLanguage((string) $row->language_tag, function() use ($row) {
				return ConfigboxUserHelper::sendRegistrationEmail(ConfigboxUserHelper::getUser((int) $row->user_id, NULL, false), '', true);
			});

			if (!$sent) {
				throw new Exception('the host did not send it');
			}

			return true;
		}
		catch (Throwable $e) {
			KLog::log('The access e-mail of customer '.(int) $cbUserId.' did not go out: '.$e->getMessage(), 'error');
			if ($row) {
				// Still owed: it goes out with their next order or quote
				$db->setPreparedQuery("UPDATE `#__cbx_guest_account` SET `mail_sent_at` = NULL WHERE `user_id` = :user", array('user' => (int) $row->user_id));
				$db->query();
			}
			return false;
		}
	}

	/**
	 * The sentence of the order or quote page right after the account was made, once.
	 *
	 * @return string '' for nothing to say
	 */
	public static function takeNotice() {

		if (!KSession::get(self::SESSION_NOTICE, 0)) {
			return '';
		}

		// Said once the e-mail is out: not for a payment still under way
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `user_id` FROM `#__cbx_guest_account` WHERE `user_id` = :user AND `mail_sent_at` IS NOT NULL", array('user' => (int) ConfigboxUserHelper::getUserId()));
		if (!$db->loadResult()) {
			return '';
		}

		KSession::delete(self::SESSION_NOTICE);

		return KText::_('COMMERCE2_GUEST_ACCOUNT_MADE', 'We have set up your customer account. The access to it is on its way to you by e-mail.');
	}

	// ================================================================================================
	// Confirmed by e-mail
	// ================================================================================================

	/**
	 * The person used a link or a code from an e-mail: the address is theirs. Called with every new password that came
	 * from an e-mail; does nothing for any other account. Whatever was set up in the account before and would outlive
	 * the new password goes (endOtherAccess()).
	 *
	 * @param int|string $platformUserId
	 */
	public static function confirm($platformUserId) {

		if (!$platformUserId || ConfigboxUpdateHelper::tableExists('#__cbx_guest_account') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT g.`user_id` FROM `#__cbx_guest_account` AS g
			WHERE g.`platform_user_id` = :user AND g.`confirmed_at` IS NULL", array('user' => (string) $platformUserId));
		$row = $db->loadObject();

		if (!$row) {
			return;
		}

		self::endOtherAccess((int) $row->user_id, $platformUserId);

		$db->setPreparedQuery("UPDATE `#__cbx_guest_account` SET `confirmed_at` = :now WHERE `platform_user_id` = :user AND `confirmed_at` IS NULL",
			array('now' => gmdate('Y-m-d H:i:s'), 'user' => (string) $platformUserId));
		$db->query();

		// The link of the access e-mail has done its work, also where another e-mail's was used
		$db->setPreparedQuery("UPDATE `#__cbx_password_setup` SET `used_at` = :now WHERE `user_id` = :user AND `used_at` IS NULL", array('now' => gmdate('Y-m-d H:i:s'), 'user' => (int) $row->user_id));
		$db->query();
	}

	/**
	 * Ends what lets somebody into an account besides its password: access keys and connected assistants, authenticator
	 * apps and passkeys, and what the host has of its own (its optional method removeOtherAccess($platformUserId)).
	 * One that fails is logged and does not keep the others.
	 *
	 * @param int        $cbUserId
	 * @param int|string $platformUserId
	 */
	protected static function endOtherAccess($cbUserId, $platformUserId) {

		$db = KenedoPlatform::getDb();
		$platform = KenedoPlatform::p();

		$steps = array(
			'access keys' => function() use ($db, $cbUserId) {
				$db->setPreparedQuery("SELECT `id` FROM `#__cbx_api_tokens` WHERE `cb_user_id` = :user AND `revoked` = 0", array('user' => $cbUserId));
				foreach ((array) $db->loadResultList() as $tokenId) {
					ConfigboxApiTokenHelper::revoke((int) $tokenId);
				}
				$db->setPreparedQuery("UPDATE `#__cbx_oauth_refresh_tokens` SET `revoked` = 1 WHERE `cb_user_id` = :user", array('user' => $cbUserId));
				$db->query();
				$db->setPreparedQuery("UPDATE `#__cbx_oauth_auth_codes` SET `used` = 1 WHERE `cb_user_id` = :user", array('user' => $cbUserId));
				$db->query();
			},
			'second sign-in steps' => function() use ($platform, $platformUserId) {
				$platform->removeAllSignInFactors($platformUserId);
			},
			'the host\'s own' => function() use ($platform, $platformUserId) {
				if (method_exists($platform, 'removeOtherAccess')) {
					$platform->removeOtherAccess($platformUserId);
				}
			},
		);

		foreach ($steps as $name => $step) {
			try {
				$step();
			}
			catch (Throwable $e) {
				KLog::log('Customer '.(int) $cbUserId.' confirmed their address, but '.$name.' of before could not be ended: '.$e->getMessage(), 'error');
			}
		}
	}

	/**
	 * @param int $cbUserId
	 * @return bool false for an account made on the way whose person has not used an e-mail of ours yet
	 */
	public static function isConfirmed($cbUserId) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_guest_account') == false) {
			return true;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `user_id` FROM `#__cbx_guest_account` WHERE `user_id` = :user AND `confirmed_at` IS NULL", array('user' => (int) $cbUserId));

		return !$db->loadResult();
	}

	/**
	 * Whether the person signed in has an account without a password of their own: it was made on the way, and no
	 * password was chosen since, in whatever way.
	 *
	 * @return bool
	 */
	public static function needsPassword() {

		if (KenedoPlatform::p()->isLoggedIn() == false || ConfigboxUpdateHelper::tableExists('#__cbx_guest_account') == false) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `platform_user_id`, `password_mark` FROM `#__cbx_guest_account` WHERE `user_id` = :user AND `confirmed_at` IS NULL", array('user' => (int) ConfigboxUserHelper::getUserId()));
		$row = $db->loadObject();

		return $row && $row->password_mark !== '' && hash_equals((string) $row->password_mark, ConfigboxPasswordSetup::getPasswordMark($row->platform_user_id));
	}

	/**
	 * In front of everything an account is given because of its e-mail address.
	 *
	 * @param int $cbUserId
	 * @throws KenedoValidationException
	 */
	public static function assertConfirmed($cbUserId) {

		if (self::isConfirmed($cbUserId)) {
			return;
		}

		throw new KenedoValidationException(self::getNotConfirmedMessage());
	}

	/**
	 * @return string
	 */
	public static function getNotConfirmedMessage() {
		return KText::_('COMMERCE2_GUEST_NOT_CONFIRMED', 'This person has not confirmed their e-mail address yet. Ask them to choose a password with the link from our e-mail, or with "Forgot your password" on the sign-in page, then try again.');
	}

	// ================================================================================================
	// What was typed
	// ================================================================================================

	/**
	 * Keeps what a visitor typed while the server sends them back to a page with a message: the next checkout, cart exit
	 * or quote request page puts it back once (takeEntries()). The checkout keeps it for a signed-in customer as well
	 * ($forAccounts) - its page takes it from everybody; the cart exit's pages only from a visitor.
	 *
	 * The fields: a visitor's details, the new addresses (ship_*, bill_*), the saved addresses chosen
	 * (shipping_address_id, billing_address_id), "same as shipping", the payment method, the reference, the note and
	 * "I'm buying as".
	 *
	 * @param bool $forAccounts Keep it for a signed-in customer too
	 */
	public static function keepEntries($forAccounts = false) {

		if (KenedoPlatform::p()->isLoggedIn() && !$forAccounts) {
			return;
		}

		$entries = array();

		foreach (array_keys($_POST) as $name) {
			$value = KRequest::getVar($name, '');
			if (is_scalar($value) && preg_match('/^(guest|ship|bill)_[a-z0-9_]+$|^(same_as_billing|shipping_address_id|billing_address_id|payment_provider_id|customer_reference|buyer_note|buyer_type|buyer_company_name|buyer_vat_id|delivery_option|delivery_option_title)$/', (string) $name) === 1) {
				$entries[$name] = mb_substr((string) $value, 0, 2000);
			}
		}

		// An unticked box is not posted
		if ($entries && !isset($entries['same_as_billing'])) {
			$entries['same_as_billing'] = '0';
		}

		KSession::set(self::SESSION_KEPT, $entries);
	}

	/**
	 * Keeps what the server found wrong at the fields of the checkout or the quote request while it sends the visitor
	 * back: the page says each message at its field and brings the first one into view (configbox/fielderrors
	 * showServerIssues()), in place of a message above the form. Call it beside keepEntries().
	 *
	 * @param array[] $issues Each with field (the control's name in the form, '' for none) and message
	 */
	public static function keepIssues(array $issues) {

		$kept = array();

		foreach ($issues as $issue) {
			$message = isset($issue['message']) ? trim((string) $issue['message']) : '';
			if ($message !== '') {
				$kept[] = array('field' => isset($issue['field']) ? (string) $issue['field'] : '', 'message' => $message);
			}
		}

		KSession::set(self::SESSION_ISSUES, $kept);
	}

	/**
	 * @return array[] field, message - once; empty for nothing kept
	 */
	public static function takeIssues() {
		$issues = KSession::get(self::SESSION_ISSUES, array());
		KSession::delete(self::SESSION_ISSUES);
		return is_array($issues) ? $issues : array();
	}

	/**
	 * @return string[] field => value, once; empty for nothing kept
	 */
	public static function takeEntries() {
		$entries = KSession::get(self::SESSION_KEPT, array());
		KSession::delete(self::SESSION_KEPT);
		return is_array($entries) ? $entries : array();
	}

}
