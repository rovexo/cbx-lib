<?php
defined('CB_VALID_ENTRY') or die();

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
 * platform check the password (KenedoPlatform::authenticate()) and sign in to the platform
 * (KenedoPlatform::login()), then make ConfigBox's session act as that customer. A platform's own
 * session is therefore always signed in too - the platform's seam does that part.
 *
 * Optional platform seams, read with method_exists() like getStorefrontRoute():
 *  - getPlatformLoginLinkTo($returnUrl)  the platform's login page with a way back
 *  - supportsRememberedLogin()           whether login($username, true) can keep a customer signed in
 *
 * @see docs/technical/com_configbox_login_page.md
 */
class ConfigboxLoginHelper {

	const PAGE_PLATFORM = 'platform';
	const PAGE_CONFIGBOX = 'configbox';

	/** The code of the 403 every endpoint answers when an action needs a signed-in customer. */
	const CODE_LOGIN_REQUIRED = 'LOGIN_REQUIRED';

	/**
	 * @return string self::PAGE_CONFIGBOX or self::PAGE_PLATFORM - the store's setting, except that a
	 *                platform without a login page of its own (standalone) always uses ConfigBox's.
	 */
	public static function getLoginPage() {

		if ((string) KenedoPlatform::p()->getPlatformLoginLink() === '') {
			return self::PAGE_CONFIGBOX;
		}

		$setting = (string) CbSettings::getInstance()->get('login_page');

		return ($setting === self::PAGE_CONFIGBOX) ? self::PAGE_CONFIGBOX : self::PAGE_PLATFORM;
	}

	/**
	 * @return bool Whether customers sign in on ConfigBox's own page
	 */
	public static function usesOwnLoginPage() {
		return self::getLoginPage() === self::PAGE_CONFIGBOX;
	}

	/**
	 * The sign-in page the store uses, set to bring the customer back to $returnUrl afterwards.
	 *
	 * @param string $returnUrl Where to come back to: an address of this site (absolute, or a path
	 *                          from the root) or a non-SEF link (index.php?...). Anything else is
	 *                          dropped - the page then lands on its default after signing in.
	 * @return string
	 */
	public static function getLoginUrl($returnUrl = '') {

		$return = self::toSafeReturnUrl($returnUrl);

		if (self::usesOwnLoginPage()) {
			return self::getOwnLoginUrl($return);
		}

		$platform = KenedoPlatform::p();

		if ($return !== '' && method_exists($platform, 'getPlatformLoginLinkTo')) {
			$hostLogin = (string) $platform->getPlatformLoginLinkTo($return);
			if ($hostLogin !== '') {
				return $hostLogin;
			}
		}

		return (string) $platform->getPlatformLoginLink();
	}

	/**
	 * ConfigBox's own sign-in page, whatever the setting says.
	 *
	 * @param string $returnUrl An address of this site, '' for none
	 * @return string
	 */
	public static function getOwnLoginUrl($returnUrl = '') {

		// Shareable: the address is printed into pages a full-page cache hands to everybody (Magento's
		// header Sign In) and into redirects, so it must not carry the session's form key.
		$login = KLink::getShareableRoute('index.php?option=com_configbox&view=user&layout=login');
		$return = self::toSafeReturnUrl($returnUrl);

		if ($return === '') {
			return $login;
		}

		return $login.((strpos($login, '?') === false) ? '?' : '&').'return_success='.rawurlencode($return);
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
	 */
	public static function toSafeReturnUrl($candidate) {

		$candidate = trim((string) $candidate);

		if ($candidate === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $candidate)) {
			return '';
		}

		$origin = self::getSiteOrigin();

		if ($origin === '') {
			return '';
		}

		if (strpos($candidate, 'index.php?') === 0) {
			$candidate = KLink::getRoute($candidate, false);
		}

		if (preg_match('#^https?://#i', $candidate)) {
			// Same scheme, host and port - the slash after the origin keeps "shop.example.com.evil.test" out.
			$sameSite = (strcasecmp($candidate, $origin) === 0 || stripos($candidate, $origin.'/') === 0 || stripos($candidate, $origin.'?') === 0);
			return $sameSite ? $candidate : '';
		}

		if ($candidate[0] === '/' && (strlen($candidate) === 1 || ($candidate[1] !== '/' && $candidate[1] !== '\\'))) {
			return $origin.$candidate;
		}

		return '';
	}

	/**
	 * @return string scheme://host[:port] of the storefront, '' when unknown
	 */
	public static function getSiteOrigin() {
		$base = (string) KenedoPlatform::p()->getUrlBase();
		return preg_match('#^(https?://[^/?\#]+)#i', $base, $match) ? $match[1] : '';
	}

	/**
	 * The 403 an endpoint answers when the action needs a signed-in customer. configbox/server
	 * recognises it by its code: it opens the sign-in modal and, after a sign-in, sends the request
	 * again. `meta.loginUrl` is the sign-in page for a client without the modal; it brings the
	 * visitor back to the page the request came from.
	 *
	 * @param string $detail What the visitor reads, '' for the general sentence
	 * @return ConfigboxApiResponse
	 */
	public static function getLoginRequiredResponse($detail = '') {

		if ($detail === '') {
			$detail = KText::_('LOGIN_REQUIRED_DETAIL', 'Please sign in to continue.');
		}

		$referer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';

		return ConfigboxApiResponse::forbidden(self::CODE_LOGIN_REQUIRED, $detail)
			->addMeta('loginUrl', self::getLoginUrl($referer))
			->addMeta('loginModal', true);
	}

	/** attemptSignIn(): signed in */
	const SIGNIN_OK = 'ok';

	/** attemptSignIn(): no account with that e-mail address and password */
	const SIGNIN_FAILED = 'failed';

	/** attemptSignIn(): the password was right, the second step waits (ConfigboxAccountSecurity::getPendingSignIn()) */
	const SIGNIN_SECOND_STEP = 'second_step';

	/** attemptSignIn(): too many attempts from this address - try later */
	const SIGNIN_LIMITED = 'limited';

	/**
	 * attemptSignIn(): the password was right, but an administrator of the person's buying company
	 * suspended the account (ConfigboxCommerce2Mandate::suspendMember()). Said only after the password
	 * passed, so it tells nobody else whether the address has an account.
	 */
	const SIGNIN_SUSPENDED = 'suspended';

	/**
	 * attemptSignIn(): the account had too many wrong passwords and is locked for a while
	 * (ConfigboxSignInLockout). Said whether the password is right or not, and the same for what names no
	 * account - so it tells nobody whether an address has an account.
	 */
	const SIGNIN_LOCKED = 'locked';

	/**
	 * Signs a customer in - into the platform AND into ConfigBox's session. One code path for every
	 * platform; the platform's seams do the host part.
	 *
	 * @param string $login    E-mail address (or the platform's login name)
	 * @param string $password
	 * @param bool   $remember Keep the customer signed in (where the platform can - supportsRememberedLogin())
	 * @return bool Whether the customer is signed in now - false also when a second step waits
	 * @see attemptSignIn() which says why not
	 */
	public static function signIn($login, $password, $remember = false) {
		return self::attemptSignIn($login, $password, $remember) === self::SIGNIN_OK;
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
	 * the address is taken as the platform's login name, and ConfigBox's account is made on the way
	 * (syncWithPlatformUser()).
	 *
	 * @param string $login    E-mail address (or the platform's login name)
	 * @param string $password
	 * @param bool   $remember
	 * @param string $context  Where the sign-in happens: signin (the sign-in page and modal) | oauth (an agent's consent)
	 * @return string One of the SIGNIN_ constants
	 */
	public static function attemptSignIn($login, $password, $remember = false, $context = 'signin') {

		$login = trim((string) $login);

		if ($login === '' || (string) $password === '') {
			return self::SIGNIN_FAILED;
		}

		$limit = ConfigboxRateLimitHelper::hit('signin');
		if (!$limit['allowed']) {
			return self::SIGNIN_LIMITED;
		}

		$platform = KenedoPlatform::p();
		$remember = ($remember && self::supportsRememberedLogin());

		$cbUserId = ConfigboxUserHelper::getUserIdByEmail($login);
		$user = $cbUserId ? ConfigboxUserHelper::getUser($cbUserId, NULL, false) : NULL;

		// The lock per account (ConfigboxSignInLockout): while it lasts, no password is checked at all.
		$namedAccount = ($user && $user->platform_user_id) ? $user->platform_user_id : $platform->getUserIdByUsername($login);
		$lockSubject = ConfigboxSignInLockout::getSubject($login, $namedAccount ? $namedAccount : '');
		if (ConfigboxSignInLockout::getSecondsLeft($lockSubject) > 0) {
			return self::SIGNIN_LOCKED;
		}

		if ($user && $user->platform_user_id && ConfigboxUserHelper::authenticateUser($cbUserId, $password)) {
			$platformUserId = $user->platform_user_id;
		}
		else {
			// No ConfigBox account with that address (or one not linked to the platform): the
			// platform's own account, by login name. Not the account whose password was just checked
			// above: a second check would count the wrong password twice in the platform's own lock
			// (Magento locks a customer after its number of failures).
			$checkedAccount = ($user && $user->platform_user_id) ? (string) $user->platform_user_id : '';
			$cbUserId = 0;
			$platformUserId = $platform->getUserIdByUsername($login);

			if (!$platformUserId || (string) $platformUserId === $checkedAccount || $platform->authenticate($login, $password) == false) {
				$locked = ConfigboxSignInLockout::recordFailure($lockSubject, $namedAccount ? $namedAccount : '');
				return $locked ? self::SIGNIN_LOCKED : self::SIGNIN_FAILED;
			}
		}

		// The password was right: the count of wrong ones starts over.
		ConfigboxSignInLockout::clear($lockSubject);

		ConfigboxAccountSecurity::clearPendingSignIn();

		if (ConfigboxCommerce2Mandate::isSuspendedPlatformUser($platformUserId)) {
			return self::SIGNIN_SUSPENDED;
		}

		if (ConfigboxAccountSecurity::isAvailable() && $platform->needsSecondSignInStep($platformUserId)) {
			ConfigboxAccountSecurity::startPendingSignIn($cbUserId, $platformUserId, $remember, $context);
			return self::SIGNIN_SECOND_STEP;
		}

		return self::completeSignIn($platformUserId, $cbUserId, $remember, false) ? self::SIGNIN_OK : self::SIGNIN_FAILED;
	}

	/**
	 * Finishes the sign-in that waited for its second step, once that step passed.
	 *
	 * @param bool $secondStepPassed false: the step is left to the platform's own page (a factor
	 *                               ConfigBox cannot check - see getSecondSignInStepUrl())
	 * @return bool
	 */
	public static function completePendingSignIn($secondStepPassed = true) {

		$pending = ConfigboxAccountSecurity::getPendingSignIn();

		if (!$pending) {
			return false;
		}

		ConfigboxAccountSecurity::clearPendingSignIn();

		return self::completeSignIn($pending['platformUserId'], $pending['cbUserId'], $pending['remember'], $secondStepPassed);
	}

	/**
	 * Signs the account in to the platform and makes ConfigBox's session act as that customer -
	 * after the password (and the second step, where the account has one) passed, or after a
	 * passkey sign-in.
	 *
	 * @param int|string $platformUserId
	 * @param int        $cbUserId         0: ConfigBox's account is found or made from the platform's
	 * @param bool       $remember
	 * @param bool       $secondStepPassed Tells the platform not to ask for the second step again
	 * @return bool
	 */
	public static function completeSignIn($platformUserId, $cbUserId, $remember, $secondStepPassed) {

		$platform = KenedoPlatform::p();
		$oldUserId = ConfigboxUserHelper::getUserId();

		// Every way in ends here (password, second step, passkey): a suspended account goes no further.
		if (ConfigboxCommerce2Mandate::isSuspendedPlatformUser($platformUserId)) {
			return false;
		}

		if ($platform->login($platform->getUserName($platformUserId), $remember) == false) {
			return false;
		}

		if ($secondStepPassed) {
			$platform->confirmSecondSignInStep();
		}

		if ($cbUserId) {
			ConfigboxUserHelper::setUserId($cbUserId);
		}
		else {
			$cbUserId = ConfigboxUserHelper::syncWithPlatformUser(true);
			if (!$cbUserId) {
				return false;
			}
		}

		// The order address follows the account, and the guest's carts and orders come along.
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		if ($orderId) {
			ConfigboxUserHelper::setOrderAddress($orderId);
		}

		$newUserId = ConfigboxUserHelper::getUserId();

		if ($oldUserId && $oldUserId != $newUserId) {
			ConfigboxUserHelper::moveUserOrders($oldUserId, $newUserId);
		}

		ConfigboxUserHelper::resetUserCache($newUserId);

		// The storefront shows the account's preferred currency from now on.
		ConfigboxCurrencyHelper::applyPreferredCurrency($newUserId);

		return true;
	}

	/**
	 * Where a customer goes right after signing in: the account security prompt when the store wants
	 * them to set up a second step (recommended or required, see
	 * ConfigboxAccountSecurity::getPromptMode()), otherwise $redirect.
	 *
	 * @param string $redirect Where they were going
	 * @return string
	 */
	public static function getAfterSignInUrl($redirect) {

		if (ConfigboxAccountSecurity::getPromptMode(ConfigboxUserHelper::getUserId()) === '') {
			return $redirect;
		}

		$url = self::toSafeReturnUrl(ConfigboxAccountSecurity::getPageUrl($redirect, true));

		return ($url !== '') ? $url : $redirect;
	}

	/**
	 * @return bool Whether the sign-in form offers "Keep me signed in"
	 */
	public static function supportsRememberedLogin() {
		$platform = KenedoPlatform::p();
		return method_exists($platform, 'supportsRememberedLogin') && $platform->supportsRememberedLogin();
	}

	/**
	 * The name the sign-in page greets a signed-in customer with.
	 *
	 * @return string
	 */
	public static function getSignedInName() {

		$user = ConfigboxUserHelper::getUser();

		if (!$user) {
			return '';
		}

		$name = trim($user->billing_first_name.' '.$user->billing_last_name);

		return ($name !== '') ? $name : trim((string) $user->billing_email);
	}

	/**
	 * Where a signed-in customer can go: their area(s) and their account.
	 *
	 * @return array[] Each: key, title, url
	 */
	public static function getAreaLinks() {

		$links = array();

		if (ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			$links[] = array('key' => 'partner', 'title' => KText::_('LOGIN_LINK_PARTNER_AREA', 'Partner area'), 'url' => KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink(), false));
		}

		if (ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$links[] = array('key' => 'customer', 'title' => KText::_('LOGIN_LINK_CUSTOMER_AREA', 'Customer area'), 'url' => KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink(), false));
		}
		else {
			// The account page is the customer's place where there is no customer area.
			$links[] = array('key' => 'account', 'title' => KText::_('LOGIN_LINK_ACCOUNT', 'Your account'), 'url' => KLink::getRoute('index.php?option=com_configbox&view=user', false));
		}

		return $links;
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
	 */
	public static function getRegisterLinks() {

		$links = array();

		if (ConfigboxCommerce2Partner::isEnabled()) {
			$links[] = array(
				'key' => 'partner',
				'title' => KText::_('LOGIN_REGISTER_PARTNER', 'Become a sales partner'),
				'text' => KText::_('LOGIN_REGISTER_PARTNER_TEXT', 'Sell our products to your customers.'),
				'url' => KLink::getRoute(ConfigboxCommerce2Partner::getRequestLink(), false),
			);
		}

		// A store that sells through its sales partners only offers no customer account here.
		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2CustomerArea::isEnabled() == false) {
			return $links;
		}

		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2CustomerArea::isOnRequest()) {
			$customerUrl = KLink::getRoute(ConfigboxCommerce2CustomerArea::getRequestLink(), false);
		}
		else {
			// A platform whose own registration form is where customer accounts are opened (Magento: its
			// customer/account/create, with addresses, confirmation mail and newsletter) says so with the
			// optional ownsCustomerRegistration(); ConfigBox's registration page stays the others' way.
			$platform = KenedoPlatform::p();
			$platformUrl = (method_exists($platform, 'ownsCustomerRegistration') && $platform->ownsCustomerRegistration()) ? (string) $platform->getPlatformRegisterLink() : '';
			$customerUrl = ($platformUrl !== '') ? $platformUrl : KLink::getRoute('index.php?option=com_configbox&view=user&layout=register', false);
		}

		$links[] = array(
			'key' => 'customer',
			'title' => KText::_('LOGIN_REGISTER_CUSTOMER', 'Open a customer account'),
			'text' => KText::_('LOGIN_REGISTER_CUSTOMER_TEXT', 'Order for yourself or your company.'),
			'url' => $customerUrl,
		);

		return $links;
	}

}
