<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxPasswordSetup;
use ConfigboxRateLimitHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\PasswordSetupController as ConfigboxControllerPasswordsetup;
use Rovexo\CbxCore\Customer\Views\PasswordSetupView as ConfigboxViewPasswordsetup;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function is_string;
use function preg_match;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerPasswordsetup - the page the registration mail's link opens (ConfigboxPasswordSetup).
 *
 *   GET   the form: the account's e-mail address and the password, twice. Changes nothing - mail
 *         scanners and link previews open links and must not use one up.
 *   POST  sets the password (ConfigboxPasswordSetup::setPassword()) and signs the person in, then on to
 *         the customer account.
 *
 * A link that was used or has expired - and one nobody ever sent - gets the same page: "this link does
 * not work any more", with the platform's password reset where it has one. Rate-limited per address
 * like the invitation page (ConfigboxRateLimitHelper, `invitation`).
 */
#[LegacyName('ConfigboxControllerPasswordsetup')]
class PasswordSetupController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'passwordsetup';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewPasswordsetup
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewPasswordsetup');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {

		$view = $this->getDefaultView();

		// Never cached, never indexed: the address is a key.
		KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');
		KenedoPlatform::p()->setResponseHeader('Referrer-Policy', 'no-referrer');
		KenedoPlatform::p()->setMetaTag('robots', 'noindex, nofollow');

		$limit = ConfigboxRateLimitHelper::hit('invitation');

		if (!$limit['allowed']) {
			KenedoPlatform::p()->setResponseStatus(429);
			KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $limit['retryAfter']);
			$view->state = 'busy';
			$view->display();
			return;
		}

		$token = $this->getToken();
		$view->token = $token;

		if ($this->isPost()) {

			// Read raw (a password may hold anything); through KRequest all the same - WordPress slashes $_POST.
			$password = KRequest::getVar('password', '', 'POST');
			$password2 = KRequest::getVar('password2', '', 'POST');

			$result = ConfigboxPasswordSetup::setPassword($token, is_string($password) ? $password : '', is_string($password2) ? $password2 : '');

			if ($result['outcome'] === 'signed_in' || $result['outcome'] === 'set') {
				KenedoPlatform::p()->sendSystemMessage(KText::_('PASSWORD_SETUP_DONE', 'Your password is set.'), 'notice');
				$this->setRedirect(($result['outcome'] === 'signed_in')
					? KLink::getRoute(ConfigboxPasswordSetup::getLandingLink(), false)
					: ConfigboxCommerce2Partner::getLoginUrl(ConfigboxPasswordSetup::getLandingLink()));
				$this->redirect();
				return;
			}

			if ($result['outcome'] === 'invalid' || $result['outcome'] === 'failed') {
				$view->setup = $result['setup'];
				$view->state = 'form';
				$view->errors = $result['errors'];
				$view->failure = ($result['outcome'] === 'failed') ? KText::_('PASSWORD_SETUP_FAILED', 'Your password could not be saved. Please try again in a moment, or contact us.') : '';
				$view->display();
				return;
			}

			$view->state = 'dead';
			$view->wasLasting = ConfigboxPasswordSetup::wasLasting($token);
			$view->display();
			return;
		}

		// Without a link, for somebody who is signed in and has no password yet (the notice of the customer area)
		if ($token === '') {
			$token = ConfigboxPasswordSetup::createForCurrentUser();
			$view->token = $token;
		}

		$setup = ConfigboxPasswordSetup::getOpen($token);

		$view->setup = $setup;
		$view->state = $setup ? 'form' : 'dead';
		$view->wasLasting = (!$setup && ConfigboxPasswordSetup::wasLasting($token));
		$view->display();
	}

	/**
	 * @return string The link's token: 64 hex characters, or ''
	 */
	protected function getToken() {
		$token = strtolower(trim((string) KRequest::getString('token', '')));
		return (preg_match('/^[a-f0-9]{64}$/', $token) === 1) ? $token : '';
	}

	/**
	 * @return bool
	 */
	protected function isPost() {
		return (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
	}

}
