<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountKinds;
use Rovexo\CbxCore\Customer\AccountSecurity\CustomerHostAccounts;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorNames;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorResets;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorUses;
use Rovexo\CbxCore\Customer\AccountSecurity\PendingSignIns;
use Rovexo\CbxCore\Customer\AccountSecurity\SecondStep;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPages;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPrompt;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityStates;
use Rovexo\CbxCore\Customer\AccountSecurity\SecuritySupport;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInPolicies;

/**
 * ConfigboxAccountSecurity - the second sign-in step, passkeys and the "Account security" section.
 *
 * THE FACTORS ARE THE PLATFORM'S. An authenticator app, backup codes and passkeys are kept where the
 * host keeps them (Joomla: com_users' multi-factor authentication and plg_system_webauthn), reached
 * through the account security methods of KenedoPlatform (getSignInFactors(), checkSecondFactorCode(),
 * getPasskeySignInOptions() ...). A factor set up here is asked for by the host's login too, and one set
 * up there works here. ConfigBox adds what it decides on its own:
 *
 *   who must      the store's setting per kind of account (staff, sales partners, company accounts,
 *                 personal accounts): optional | recommended | required - getPolicyFor()
 *   the sign-in   between the password and the second step the sign-in waits in ConfigBox's session
 *                 (startPendingSignIn()); nothing is signed in to the host until the step passed -
 *                 see ConfigboxLoginHelper::attemptSignIn() / completeSignIn()
 *   limits        failed tries per pending sign-in and per account (ConfigboxRateLimitHelper)
 *   the prompt    after sign-in: "Protect your account" (getPromptMode()), dismissable unless required
 *   the reset     staff remove everything (resetFactors()): logged with who, when and why, the
 *                 customer gets an e-mail and is asked to set up again
 *
 * Its own tables (3.8.146): #__cbx_signin_security (prompt dismissed, set-up requested),
 * #__cbx_signin_security_resets (the reset log), #__cbx_signin_factor_use (last use of
 * factors the host keeps no date for). No secret is ever stored, logged or sent.
 *
 * THE FORWARDING CLASS. The work is done by services under src/ (Rovexo\CbxCore\Customer\AccountSecurity):
 * each method here hands its arguments on, as loosely typed as it always took them, and answers what the
 * service answers. New code asks the services (Cbx::get(SignInPolicies::class), or by constructor inside
 * src/). A store replaces a service with a class of the same name under CbxCustom\ in its customization
 * folder. A list or an object where a customer, an account or a text belongs is refused (a TypeError).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see docs/technical/com_configbox_account_security.md
 */
class ConfigboxAccountSecurity {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const KIND_STAFF = AccountKinds::STAFF;
	const KIND_PARTNER = AccountKinds::PARTNER;
	const KIND_COMPANY = AccountKinds::COMPANY;
	const KIND_PERSONAL = AccountKinds::PERSONAL;

	const KINDS = AccountKinds::ALL;

	const POLICY_OPTIONAL = SignInPolicies::OPTIONAL;
	const POLICY_RECOMMENDED = SignInPolicies::RECOMMENDED;
	const POLICY_REQUIRED = SignInPolicies::REQUIRED;

	/** How long a sign-in waits for its second step, in seconds */
	const PENDING_SECONDS = PendingSignIns::SECONDS;

	/** Wrong codes one pending sign-in may take before it has to start over */
	const PENDING_MAX_TRIES = PendingSignIns::MAX_TRIES;

	/** KSession key of the sign-in that waits for its second step */
	const SESSION_PENDING = PendingSignIns::SESSION_KEY;

	/** KSession key of a passkey sign-in (without password) that was started */
	const SESSION_PASSKEY_SIGNIN = PendingSignIns::PASSKEY_SESSION_KEY;

	// ================================================================================================
	// What the platform offers
	// ================================================================================================

	/**
	 * @return bool Whether the platform has an authenticator app and backup codes
	 * @see SecuritySupport::hasSecondFactor()
	 */
	public static function supportsSecondFactor() {
		return Cbx::get(SecuritySupport::class)->hasSecondFactor();
	}

	/**
	 * @return bool Whether the platform has passkeys
	 * @see SecuritySupport::hasPasskeys()
	 */
	public static function supportsPasskeys() {
		return Cbx::get(SecuritySupport::class)->hasPasskeys();
	}

	/**
	 * Whether customers have the Account page (tab "Account" in the areas, link on the account page): password,
	 * "Your data" (the data download) and, where isAvailable(), the second sign-in step and passkeys. Always: the
	 * data download must be reachable on every store.
	 *
	 * @return bool
	 * @see SecuritySupport::isAccountPageOffered()
	 */
	public static function isAccountPageOffered() {
		return Cbx::get(SecuritySupport::class)->isAccountPageOffered();
	}

	/**
	 * @return bool Whether the authenticator app or passkeys exist here: the security sections of the Account page
	 *              and the second sign-in step. The Account page itself is there either way - isAccountPageOffered().
	 * @see SecuritySupport::isAvailable()
	 */
	public static function isAvailable() {
		return Cbx::get(SecuritySupport::class)->isAvailable();
	}

	// ================================================================================================
	// Who must
	// ================================================================================================

	/**
	 * @return string[] policy => label
	 * @see SignInPolicies::getLabels()
	 */
	public static function getPolicies() {
		return Cbx::get(SignInPolicies::class)->getLabels();
	}

	/**
	 * @return string[] kind => label
	 * @see AccountKinds::getLabels()
	 */
	public static function getKindLabels() {
		return Cbx::get(AccountKinds::class)->getLabels();
	}

	/**
	 * @param string $kind One of KINDS
	 * @return string The key in ConfigboxCommerce2Settings (and the field's name on the Settings screen)
	 * @see SignInPolicies::getSettingKey()
	 */
	public static function getPolicySettingKey($kind) {
		return Cbx::get(SignInPolicies::class)->getSettingKey((is_array($kind) || is_object($kind)) ? $kind : (string) $kind);
	}

	/**
	 * @param string $kind One of KINDS
	 * @return string What the store set; staff default to recommended, everybody else to optional
	 * @see SignInPolicies::get()
	 */
	public static function getPolicy($kind) {
		return Cbx::get(SignInPolicies::class)->get((is_array($kind) || is_object($kind)) ? $kind : (string) $kind);
	}

	/**
	 * What kind of account a customer record is - the strictest that applies: somebody who works in
	 * the back office is staff, whatever else they are.
	 *
	 * @param int $cbUserId
	 * @return string One of KINDS
	 * @see AccountKinds::getOf()
	 */
	public static function getAccountKind($cbUserId) {
		return Cbx::get(AccountKinds::class)->getOf((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return string The policy for this customer's kind of account
	 * @see SignInPolicies::getFor()
	 */
	public static function getPolicyFor($cbUserId) {
		return Cbx::get(SignInPolicies::class)->getFor((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	// ================================================================================================
	// A customer's factors
	// ================================================================================================

	/**
	 * @param int $cbUserId
	 * @return array[] The platform's factors (InterfaceKenedoPlatform::getSignInFactors()), with the
	 *                 last use ConfigBox recorded where the platform keeps none
	 * @see SignInFactors::getOf()
	 */
	public static function getFactors($cbUserId) {
		return Cbx::get(SignInFactors::class)->getOf((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return bool Whether the account has an authenticator app, a passkey or another second factor
	 * @see SignInFactors::isProtected()
	 */
	public static function isProtected($cbUserId) {
		return Cbx::get(SignInFactors::class)->isProtected((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return int|string 0 for none (a guest, a temporary record)
	 * @see CustomerHostAccounts::getIdOf()
	 */
	public static function getPlatformUserId($cbUserId) {
		return Cbx::get(CustomerHostAccounts::class)->getIdOf((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * Notes that a factor was used to sign in (or was just added) - for the "last used" of factors
	 * the platform keeps no date for.
	 *
	 * @param int|string $platformUserId
	 * @param string     $factorId
	 * @param bool       $added Whether it was just added (sets the creation date, not the use)
	 * @see FactorUses::record()
	 */
	public static function recordFactorUse($platformUserId, $factorId, $added = false) {
		Cbx::get(FactorUses::class)->record(
			(is_array($platformUserId) || is_object($platformUserId)) ? $platformUserId : (string) $platformUserId,
			(is_array($factorId) || is_object($factorId)) ? $factorId : (string) $factorId,
			(bool) $added
		);
	}

	// ================================================================================================
	// The sign-in that waits for its second step
	// ================================================================================================

	/**
	 * The password was right and the account has a second factor: the sign-in waits here, in
	 * ConfigBox's session, until the second step passed. Nothing is signed in to the platform yet.
	 *
	 * @param int        $cbUserId
	 * @param int|string $platformUserId
	 * @param bool       $remember
	 * @param string     $context  Where it started: signin | oauth
	 * @see PendingSignIns::start()
	 */
	public static function startPendingSignIn($cbUserId, $platformUserId, $remember, $context = 'signin') {
		Cbx::get(PendingSignIns::class)->start(
			(is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId,
			(is_array($platformUserId) || is_object($platformUserId)) ? $platformUserId : (string) $platformUserId,
			(bool) $remember,
			(is_array($context) || is_object($context)) ? $context : (string) $context
		);
	}

	/**
	 * @return array|null cbUserId, platformUserId, remember, context, expires, tries - null when none
	 *                    waits (or it ran out of time)
	 * @see PendingSignIns::get()
	 */
	public static function getPendingSignIn() {
		return Cbx::get(PendingSignIns::class)->get();
	}

	/**
	 * @see PendingSignIns::clear()
	 */
	public static function clearPendingSignIn() {
		Cbx::get(PendingSignIns::class)->clear();
	}

	/**
	 * The ways the waiting sign-in can do its second step.
	 *
	 * @param int|string $platformUserId
	 * @return string[] Of authenticator, backup_code, passkey, elsewhere (a factor only the platform's own page checks)
	 * @see SecondStep::getMethods()
	 */
	public static function getSecondStepMethods($platformUserId) {
		return Cbx::get(SecondStep::class)->getMethods((is_int($platformUserId) || is_array($platformUserId) || is_object($platformUserId)) ? $platformUserId : (string) $platformUserId);
	}

	/**
	 * Checks the second step of the waiting sign-in.
	 *
	 * @param string $method   authenticator | backup_code | passkey
	 * @param string $value    The code, or for a passkey what the browser answered
	 * @return string ok | wrong | locked (too many tries - start again) | expired (nothing waits)
	 * @see SecondStep::check()
	 */
	public static function checkPendingSecondStep($method, $value) {
		// What is no text is no way and no code: a wrong try, counted like any other (as it always was)
		return Cbx::get(SecondStep::class)->check(is_string($method) ? $method : '', is_array($value) ? '' : (string) $value);
	}

	// ================================================================================================
	// The prompt after signing in
	// ================================================================================================

	/**
	 * Whether to show "Protect your account" to a customer who just signed in.
	 *
	 * @param int $cbUserId
	 * @return string '' (no), recommended (with "Not now"), required (no way around it)
	 * @see SecurityPrompt::getMode()
	 */
	public static function getPromptMode($cbUserId) {
		return Cbx::get(SecurityPrompt::class)->getMode((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return bool Whether the customer must set up a second step before they may use their account
	 * @see SecurityPrompt::isSetupRequired()
	 */
	public static function isSetupRequired($cbUserId) {
		return Cbx::get(SecurityPrompt::class)->isSetupRequired((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * "Not now". Refused while the store requires a second step.
	 *
	 * @param int $cbUserId
	 * @return bool
	 * @see SecurityPrompt::dismiss()
	 */
	public static function dismissPrompt($cbUserId) {
		return Cbx::get(SecurityPrompt::class)->dismiss((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The #__cbx_signin_security row
	 * @see SecurityStates::get()
	 */
	public static function getState($cbUserId) {
		return Cbx::get(SecurityStates::class)->get((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	// ================================================================================================
	// Where the section is
	// ================================================================================================

	/**
	 * @return string The link of the page of its own, before routing - it sends people with an area
	 *                on to their area's tab (ConfigboxControllerAccountsecurity::display()).
	 * @see SecurityPages::getLink()
	 */
	public static function getPageLink() {
		return Cbx::get(SecurityPages::class)->getLink();
	}

	/**
	 * The account security section of the signed-in customer: the "Account security" tab of their
	 * area, or the page of its own.
	 *
	 * @param string $returnUrl Where the prompt's "Not now" and the finished set-up go (an address of this site)
	 * @param bool   $prompt    With the "Protect your account" introduction
	 * @return string Routed
	 * @see SecurityPages::getUrl()
	 */
	public static function getPageUrl($returnUrl = '', $prompt = false) {
		return Cbx::get(SecurityPages::class)->getUrl((is_array($returnUrl) || is_object($returnUrl)) ? $returnUrl : (string) $returnUrl, (bool) $prompt);
	}

	// ================================================================================================
	// The reset from the back office
	// ================================================================================================

	/**
	 * Removes every factor of a customer's (authenticator apps, backup codes, passkeys) for somebody
	 * who lost access. Logged with who, when and why; the customer gets an e-mail and is asked to set
	 * up again at their next sign-in (required where the store requires it).
	 *
	 * @param int    $cbUserId
	 * @param string $reason   Why - required
	 * @return array ok (bool), message (string, why not), removed (string[] what was removed, by name)
	 * @see FactorResets::reset()
	 */
	public static function resetFactors($cbUserId, $reason) {
		return Cbx::get(FactorResets::class)->reset(
			(is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId,
			(is_array($reason) || is_object($reason)) ? $reason : (string) $reason
		);
	}

	/**
	 * @param int $cbUserId
	 * @return object[] The resets of this customer, newest first (created_at, reset_by_name, reason, removed)
	 * @see FactorResets::getOf()
	 */
	public static function getResets($cbUserId) {
		return Cbx::get(FactorResets::class)->getOf((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId);
	}

	/**
	 * @param string $kind authenticator | backup_codes | passkey | other
	 * @return string
	 * @see FactorNames::getKindLabel()
	 */
	public static function getFactorKindLabel($kind) {
		// TRUE named the authenticator app (it was compared loosely), and still does
		return Cbx::get(FactorNames::class)->getKindLabel(($kind === true) ? 'authenticator' : ((is_array($kind) || is_object($kind)) ? $kind : (string) $kind));
	}

	/**
	 * The name of a passkey the customer did not name: "Passkey added on <date>" in the reader's language and date
	 * format (ACCOUNT_SECURITY_PASSKEY_DEFAULT_NAME), the same on every platform.
	 *
	 * @param string $utc When it was added, 'Y-m-d H:i:s' UTC; 'NOW' for now; '' when unknown ("Passkey")
	 * @return string
	 * @see FactorNames::getDefaultPasskeyName()
	 */
	public static function getDefaultPasskeyName($utc = 'NOW') {
		return Cbx::get(FactorNames::class)->getDefaultPasskeyName((is_array($utc) || is_object($utc)) ? $utc : (string) $utc);
	}

	/**
	 * @param string $title A factor's name as the platform keeps it
	 * @return bool Whether it is a language key of a platform's extension that was never translated
	 *              (PLG_..., COM_..., MOD_..., LIB_..., TPL_..., JLIB_..., JGLOBAL_...), not a name
	 * @see FactorNames::isUntranslatedKey()
	 */
	public static function isUntranslatedKey($title) {
		return Cbx::get(FactorNames::class)->isUntranslatedKey((is_array($title) || is_object($title)) ? $title : (string) $title);
	}

	/**
	 * @param string $utc 'Y-m-d H:i:s' UTC or ''
	 * @return string The date and time for people, '' for none
	 * @see FactorNames::formatDate()
	 */
	public static function formatDate($utc) {
		return Cbx::get(FactorNames::class)->formatDate((is_array($utc) || is_object($utc)) ? $utc : (string) $utc);
	}

}

/**
 * The e-mails of account security.
 */
class ConfigboxAccountSecurityMail extends ConfigboxCommerce2PartnerMail {

	/** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
	const MAIL_TYPE = 'account_security';

	/**
	 * @param string $link A storefront page's link before routing.
	 * @return string Its absolute address, wherever it is asked from (the OAuth card, a mail).
	 */
	public static function storefrontUrl($link) {
		return self::getStorefrontUrl($link);
	}

	/**
	 * Tells a customer that staff reset their sign-in security - so somebody who did not ask for it
	 * knows at once.
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function sendResetNotice($cbUserId) {

		$user = ConfigboxUserHelper::getUser((int) $cbUserId, false, false);

		if (!$user || empty($user->billing_email)) {
			return false;
		}

		try {
			$shopData = ConfigboxStoreHelper::getStoreRecord();
			$shopName = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();
			$name = trim($user->billing_first_name.' '.$user->billing_last_name);
			$values = array('{name}' => ($name !== '') ? $name : (string) $user->billing_email, '{shop_name}' => $shopName);

			$lines = array(
				ConfigboxMailHelper::fillPlaceholders(KText::_('ACCOUNT_SECURITY_MAIL_RESET_HELLO', 'Hello {name},'), $values),
				'',
				strtr(KText::_('ACCOUNT_SECURITY_MAIL_RESET_TEXT', 'the sign-in security of your account at {shop_name} was reset by our staff: your authenticator app, backup codes and passkeys were removed. From now on you sign in with your e-mail address and password only.'), $values),
				'',
				KText::_('ACCOUNT_SECURITY_MAIL_RESET_SETUP', 'Please set up your account security again after you signed in:'),
				self::getStorefrontUrl(ConfigboxAccountSecurity::getPageLink()),
				'',
				KText::_('ACCOUNT_SECURITY_MAIL_RESET_NOT_YOU', 'If you did not ask for this, please contact us right away and change your password.'),
			);

			return self::send((string) $user->billing_email, strtr(KText::_('ACCOUNT_SECURITY_MAIL_RESET_SUBJECT', 'Your sign-in security at {shop_name} was reset'), $values), implode("\n", $lines));
		}
		catch (Exception $e) {
			KLog::log('The e-mail about the reset sign-in security of customer '.(int) $cbUserId.' could not be sent: '.$e->getMessage(), 'error');
			return false;
		}
	}

}
