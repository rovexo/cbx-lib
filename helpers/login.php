<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\SignIn\AccountLinks;
use Rovexo\CbxCore\Customer\SignIn\AfterSignIn;
use Rovexo\CbxCore\Customer\SignIn\LoginPages;
use Rovexo\CbxCore\Customer\SignIn\LoginRequired;
use Rovexo\CbxCore\Customer\SignIn\PasswordSignIns;
use Rovexo\CbxCore\Customer\SignIn\SafeReturnUrls;
use Rovexo\CbxCore\Customer\SignIn\SignInCompletion;

/**
 * ConfigboxLoginHelper - where customers sign in, and the sign-in itself.
 *
 * ConfigBox has a sign-in page of its own (view user, layout login - also served as a modal, see
 * assets/javascript/loginModal.js). The store's setting `login_page` decides whether the storefront
 * sends people there or to the platform's own login page (Joomla com_users, WordPress wp-login,
 * Magento customer/account/login). Every "please sign in" link, redirect and LOGIN_REQUIRED answer of
 * ConfigBox is built here, so the setting is obeyed in one place.
 *
 * The sign-in itself (signIn()) is one code path for every platform: find the account, let the
 * platform check the password and sign in to the platform, then make ConfigBox's session act as that
 * customer. A platform's own session is therefore always signed in too.
 *
 * THE FORWARDING CLASS. The work is done by services under src/ (Rovexo\CbxCore\Customer\SignIn): each
 * method here hands its arguments on, as loosely typed as it always took them, and answers what the
 * service answers. New code asks the services (Cbx::get(PasswordSignIns::class), or by constructor inside
 * src/). A store replaces a service with a class of the same name under CbxCustom\ in its customization
 * folder. A list or an object where an address, a login, a password or an account belongs is refused
 * (a TypeError).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see docs/technical/com_configbox_login_page.md
 */
class ConfigboxLoginHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const PAGE_PLATFORM = LoginPages::HOST;
	const PAGE_CONFIGBOX = LoginPages::OWN;

	/** The code of the 403 every endpoint answers when an action needs a signed-in customer. */
	const CODE_LOGIN_REQUIRED = LoginRequired::CODE;

	/** attemptSignIn(): signed in */
	const SIGNIN_OK = PasswordSignIns::OK;

	/** attemptSignIn(): no account with that e-mail address and password */
	const SIGNIN_FAILED = PasswordSignIns::FAILED;

	/** attemptSignIn(): the password was right, the second step waits (ConfigboxAccountSecurity::getPendingSignIn()) */
	const SIGNIN_SECOND_STEP = PasswordSignIns::SECOND_STEP;

	/** attemptSignIn(): too many attempts from this address - try later */
	const SIGNIN_LIMITED = PasswordSignIns::LIMITED;

	/**
	 * attemptSignIn(): the password was right, but an administrator of the person's buying company
	 * suspended the account (ConfigboxCommerce2Mandate::suspendMember()). Said only after the password
	 * passed, so it tells nobody else whether the address has an account.
	 */
	const SIGNIN_SUSPENDED = PasswordSignIns::SUSPENDED;

	/**
	 * attemptSignIn(): the account had too many wrong passwords and is locked for a while
	 * (ConfigboxSignInLockout). Said whether the password is right or not, and the same for what names no
	 * account - so it tells nobody whether an address has an account.
	 */
	const SIGNIN_LOCKED = PasswordSignIns::LOCKED;

	/**
	 * @return string self::PAGE_CONFIGBOX or self::PAGE_PLATFORM - the store's setting, except that a
	 *                platform without a login page of its own (standalone) always uses ConfigBox's.
	 * @see LoginPages::getKind()
	 */
	public static function getLoginPage() {
		return Cbx::get(LoginPages::class)->getKind();
	}

	/**
	 * @return bool Whether customers sign in on ConfigBox's own page
	 * @see LoginPages::usesOwn()
	 */
	public static function usesOwnLoginPage() {
		return Cbx::get(LoginPages::class)->usesOwn();
	}

	/**
	 * The sign-in page the store uses, set to bring the customer back to $returnUrl afterwards.
	 *
	 * @param string $returnUrl Where to come back to: an address of this site (absolute, or a path
	 *                          from the root) or a non-SEF link (index.php?...). Anything else is
	 *                          dropped - the page then lands on its default after signing in.
	 * @return string
	 * @see LoginPages::getUrl()
	 */
	public static function getLoginUrl($returnUrl = '') {
		return Cbx::get(LoginPages::class)->getUrl((is_array($returnUrl) || is_object($returnUrl)) ? $returnUrl : (string) $returnUrl);
	}

	/**
	 * ConfigBox's own sign-in page, whatever the setting says.
	 *
	 * @param string $returnUrl An address of this site, '' for none
	 * @return string
	 * @see LoginPages::getOwnUrl()
	 */
	public static function getOwnLoginUrl($returnUrl = '') {
		return Cbx::get(LoginPages::class)->getOwnUrl((is_array($returnUrl) || is_object($returnUrl)) ? $returnUrl : (string) $returnUrl);
	}

	/**
	 * The address of this site that $candidate names, in full - or '' when it names another site or
	 * nothing usable.
	 *
	 * The result becomes a post-login redirect target, so an off-site one would be an open redirect: a
	 * link that looks like the shop's own sign-in and lands the customer on somebody else's page right
	 * after they typed a password. Accepted:
	 *  - an absolute http(s) address whose scheme, host and port are this site's
	 *  - a path from the root ("/en/cart.html") - but never "//host" or "/\host", which browsers read
	 *    as another host
	 *  - a non-SEF link ("index.php?option=...") - routed here
	 * Refused: everything else, "javascript:" and the like included, and anything with a control
	 * character or a backslash.
	 *
	 * @param string $candidate
	 * @return string
	 * @see SafeReturnUrls::toSafe()
	 */
	public static function toSafeReturnUrl($candidate) {
		return Cbx::get(SafeReturnUrls::class)->toSafe((is_array($candidate) || is_object($candidate)) ? $candidate : (string) $candidate);
	}

	/**
	 * @return string scheme://host[:port] of the storefront, '' when unknown
	 * @see SafeReturnUrls::getSiteOrigin()
	 */
	public static function getSiteOrigin() {
		return Cbx::get(SafeReturnUrls::class)->getSiteOrigin();
	}

	/**
	 * The 403 an endpoint answers when the action needs a signed-in customer. configbox/server
	 * recognises it by its code: it opens the sign-in modal and, after a sign-in, sends the request
	 * again. `meta.loginUrl` is the sign-in page for a client without the modal; it brings the
	 * visitor back to the page the request came from.
	 *
	 * @param string $detail What the visitor reads, '' for the general sentence
	 * @return ConfigboxApiResponse
	 * @see LoginRequired::getResponse()
	 */
	public static function getLoginRequiredResponse($detail = '') {
		// NULL stays NULL (an answer without a sentence, as it always was); only '' asks for the general sentence
		return Cbx::get(LoginRequired::class)->getResponse(($detail === null || is_array($detail) || is_object($detail)) ? $detail : (string) $detail);
	}

	/**
	 * Signs a customer in - into the platform AND into ConfigBox's session. One code path for every
	 * platform; the platform's seams do the host part.
	 *
	 * @param string $login    E-mail address (or the platform's login name)
	 * @param string $password
	 * @param bool   $remember Keep the customer signed in (where the platform can - supportsRememberedLogin())
	 * @return bool Whether the customer is signed in now - false also when a second step waits
	 * @see attemptSignIn() which says why not
	 * @see PasswordSignIns::signIn()
	 */
	public static function signIn($login, $password, $remember = false) {
		$signedIn = Cbx::get(PasswordSignIns::class)->signIn((is_array($login) || is_object($login)) ? $login : (string) $login, (is_array($password) || is_object($password)) ? $password : (string) $password, (bool) $remember);
		// The account was found suspended and signed out at the platform: the page is asked again, as it always was
		$page = Cbx::get(SignInCompletion::class)->takePageToAskAgain();
		if ($page !== null) {
			KenedoPlatform::p()->redirect($page);
		}
		return $signedIn;
	}

	/**
	 * Checks the e-mail address and password, and signs the customer in - or, when the account has a
	 * second factor (an authenticator app, a passkey with Joomla's multi-factor authentication ...),
	 * leaves the sign-in waiting for the second step (ConfigboxAccountSecurity::startPendingSignIn()).
	 * Nothing is signed in to the platform before that step passed: the platform would otherwise put
	 * its own second-step page in front of every request (Joomla's captive login).
	 *
	 * The e-mail address finds the ConfigBox account. Somebody who has a platform account but never
	 * used ConfigBox (an editor, a customer of the host's own shop) has no ConfigBox account yet: then
	 * the address is taken as the platform's login name, and ConfigBox's account is made on the way.
	 *
	 * @param string $login    E-mail address (or the platform's login name)
	 * @param string $password
	 * @param bool   $remember
	 * @param string $context  Where the sign-in happens: signin (the sign-in page and modal) | oauth (an agent's consent)
	 * @return string One of the SIGNIN_ constants
	 * @see PasswordSignIns::attempt()
	 */
	public static function attemptSignIn($login, $password, $remember = false, $context = 'signin') {
		$answer = Cbx::get(PasswordSignIns::class)->attempt((is_array($login) || is_object($login)) ? $login : (string) $login, (is_array($password) || is_object($password)) ? $password : (string) $password, (bool) $remember, (is_array($context) || is_object($context)) ? $context : (string) $context);
		// The account was found suspended and signed out at the platform: the page is asked again, as it always was
		$page = Cbx::get(SignInCompletion::class)->takePageToAskAgain();
		if ($page !== null) {
			KenedoPlatform::p()->redirect($page);
		}
		return $answer;
	}

	/**
	 * Finishes the sign-in that waited for its second step, once that step passed.
	 *
	 * @param bool $secondStepPassed false: the step is left to the platform's own page (a factor
	 *                               ConfigBox cannot check - see getSecondSignInStepUrl())
	 * @return bool
	 * @see SignInCompletion::completePending()
	 */
	public static function completePendingSignIn($secondStepPassed = true) {
		$signedIn = Cbx::get(SignInCompletion::class)->completePending((bool) $secondStepPassed);
		// The account was found suspended and signed out at the platform: the page is asked again, as it always was
		$page = Cbx::get(SignInCompletion::class)->takePageToAskAgain();
		if ($page !== null) {
			KenedoPlatform::p()->redirect($page);
		}
		return $signedIn;
	}

	/**
	 * Signs the account in to the platform and makes ConfigBox's session act as that customer -
	 * after the password (and the second step, where the account has one) passed, or after a
	 * passkey sign-in.
	 *
	 * @param int|string $platformUserId Without one (NULL, 0, '') nobody is signed in
	 * @param int        $cbUserId         0: ConfigBox's account is found or made from the platform's
	 * @param bool       $remember
	 * @param bool       $secondStepPassed Tells the platform not to ask for the second step again
	 * @return bool
	 * @see SignInCompletion::complete()
	 */
	public static function completeSignIn($platformUserId, $cbUserId, $remember, $secondStepPassed) {

		// No account in any spelling is no account
		if ($platformUserId === null || is_bool($platformUserId)) {
			$platformUserId = '';
		}
		elseif (is_float($platformUserId)) {
			$platformUserId = (string) $platformUserId;
		}

		// A customer that is something, but no number ("abc", 0.5): refused, before anything is
		// signed in to the platform.
		if (!is_array($cbUserId) && !is_object($cbUserId) && $cbUserId && (int) $cbUserId === 0) {
			return false;
		}

		$signedIn = Cbx::get(SignInCompletion::class)->complete(
			$platformUserId,
			(is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId,
			(bool) $remember,
			(bool) $secondStepPassed
		);
		// The account was found suspended and signed out at the platform: the page is asked again, as it always was
		$page = Cbx::get(SignInCompletion::class)->takePageToAskAgain();
		if ($page !== null) {
			KenedoPlatform::p()->redirect($page);
		}
		return $signedIn;
	}

	/**
	 * Where a customer goes right after signing in: the account security prompt when the store wants
	 * them to set up a second step (recommended or required, see
	 * ConfigboxAccountSecurity::getPromptMode()), otherwise $redirect.
	 *
	 * @param string $redirect Where they were going
	 * @return string
	 * @see AfterSignIn::getUrl()
	 */
	public static function getAfterSignInUrl($redirect) {

		if (is_array($redirect) || is_object($redirect)) {
			return Cbx::get(AfterSignIn::class)->getUrl($redirect);
		}

		$url = Cbx::get(AfterSignIn::class)->getUrl((string) $redirect);

		// Where they were going comes back as it came (NULL, a number), as it always did
		return ($url === (string) $redirect) ? $redirect : $url;
	}

	/**
	 * @return bool Whether the sign-in form offers "Keep me signed in"
	 * @see LoginPages::offersRememberedSignIn()
	 */
	public static function supportsRememberedLogin() {
		return Cbx::get(LoginPages::class)->offersRememberedSignIn();
	}

	/**
	 * The name the sign-in page greets a signed-in customer with.
	 *
	 * @return string
	 * @see AccountLinks::getSignedInName()
	 */
	public static function getSignedInName() {
		return Cbx::get(AccountLinks::class)->getSignedInName();
	}

	/**
	 * Where a signed-in customer can go: their area(s) and their account.
	 *
	 * @return array[] Each: key, title, url
	 * @see AccountLinks::getAreaLinks()
	 */
	public static function getAreaLinks() {
		return Cbx::get(AccountLinks::class)->getAreaLinks();
	}

	/**
	 * The ways to an account the store offers to somebody who has none - only those switched on, so
	 * a link never lands on a page that says "not available".
	 *
	 *  - partner:  "Become a sales partner" - the sales partner application, while sales partners are on
	 *  - customer: "Open a customer account" - the company account request where company accounts are
	 *              on request (Commerce on), otherwise the registration page; not offered while Commerce
	 *              is on and the store sells to no direct customers (`customers_enabled`)
	 *
	 * @return array[] Each: key, title, text, url
	 * @see AccountLinks::getRegisterLinks()
	 */
	public static function getRegisterLinks() {
		return Cbx::get(AccountLinks::class)->getRegisterLinks();
	}

}
