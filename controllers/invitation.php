<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerInvitation — the page an invitation's link opens.
 *
 * One address, two things:
 *   GET   shows the welcome page - the store, the company, the person's e-mail address, and the
 *         "choose a password" form. It changes nothing that matters (the invitation is noted as
 *         opened): mail scanners and link previews open links, and must not use one up.
 *   POST  accepts the invitation (ConfigboxInvitationHelper::accept()): account, password, company,
 *         sign-in - then on to the partner area or the customer account.
 *
 * A link that was used, has expired or was withdrawn - and a link nobody ever sent - all get the same
 * page: "this link does not work any more, ask for a new invitation". It says nothing about whether
 * an address has an account.
 *
 * Open to everybody by nature; rate-limited per address (ConfigboxRateLimitHelper, `invitation`).
 *
 * The address is readable: .../invitation/<token>, the word in the visitor's language
 * (ConfigboxCommerce2Partner::PATH_WORDS). The token travels in the path, which Joomla's language
 * filter leaves alone on a POST - the form posts to the very address it was opened at.
 */
class ConfigboxControllerInvitation extends KenedoController {

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewInvitation
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewInvitation');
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

		if ($this->isPost()) {
			$this->accept($view, $token);
			return;
		}

		$invitation = ConfigboxInvitationHelper::getByToken($token);

		if (!ConfigboxInvitationHelper::isOpen($invitation)) {
			$view->state = 'dead';
			$view->display();
			return;
		}

		ConfigboxInvitationHelper::markOpened($invitation);

		// A supervisor invited somebody who has an account: they accept with it, signed in.
		if (ConfigboxInvitationHelper::acceptsWithAccount($invitation)) {
			$view->invitation = $invitation;
			$view->token = $token;
			$view->state = 'join';
			$view->display();
			return;
		}

		$view->invitation = $invitation;
		$view->token = $token;
		$view->state = 'welcome';
		$view->display();
	}

	/**
	 * @param ConfigboxViewInvitation $view
	 * @param string                  $token
	 */
	protected function accept($view, $token) {

		$open = ConfigboxInvitationHelper::getByToken($token);

		if (ConfigboxInvitationHelper::isOpen($open) && ConfigboxInvitationHelper::acceptsWithAccount($open)) {
			$this->acceptWithAccount($view, $token);
			return;
		}

		// The password is read raw (a password may hold anything) and goes nowhere but the validator and the host.
		// Through KRequest all the same: $_POST has WordPress's slashes in it.
		$password = KRequest::getVar('password', '', 'POST');
		$password2 = KRequest::getVar('password2', '', 'POST');
		$password = is_string($password) ? $password : '';
		$password2 = is_string($password2) ? $password2 : '';

		$result = ConfigboxInvitationHelper::accept($token, $password, $password2);
		$invitation = $result['invitation'];

		switch ($result['outcome']) {

			case 'signed_in':
				KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('INVITATION_WELCOME_SIGNED_IN', 'Welcome, %s. Your password is set and you are signed in.'), trim((string) $invitation->first_name)), 'notice');
				$this->setRedirect(KLink::getRoute(ConfigboxInvitationHelper::getLandingLink($invitation), false));
				$this->redirect();
				return;

			case 'host_mail':
			case 'reset_needed':
			case 'existing_account':
				$view->invitation = $invitation;
				$view->state = 'done';
				$view->outcome = $result['outcome'];
				$view->display();
				return;

			case 'invalid':
			case 'failed':
				$view->invitation = $invitation;
				$view->token = $token;
				$view->state = 'welcome';
				$view->errors = $result['errors'];
				$view->failure = $result['message'];
				$view->display();
				return;
		}

		$view->state = 'dead';
		$view->display();
	}

	/**
	 * "Join" on the page for somebody who has an account (ConfigboxInvitationHelper::acceptWithAccount()).
	 *
	 * @param ConfigboxViewInvitation $view
	 * @param string                  $token
	 */
	protected function acceptWithAccount($view, $token) {

		$result = ConfigboxInvitationHelper::acceptWithAccount($token);
		$invitation = $result['invitation'];

		if ($result['outcome'] === 'joined' || $result['outcome'] === 'pending') {
			KenedoPlatform::p()->sendSystemMessage(($result['outcome'] === 'joined')
				? sprintf(KText::_('INVITATION_JOINED', 'Welcome to %s. You sign in for the company from now on.'), (string) $invitation->company_name)
				: KText::_('INVITATION_JOINED_PENDING', 'Thank you. The store checks the request and lets you know by e-mail.'), 'notice');
			$this->setRedirect(KLink::getRoute(ConfigboxInvitationHelper::getLandingLink($invitation), false));
			$this->redirect();
			return;
		}

		if ($result['outcome'] === 'dead') {
			$view->state = 'dead';
			$view->display();
			return;
		}

		$view->invitation = $invitation;
		$view->token = $token;
		$view->state = 'join';
		$view->failure = ($result['outcome'] === 'wrong_account')
			? KText::_('INVITATION_JOIN_WRONG_ACCOUNT', 'You are signed in with another account. Sign out, then sign in with the address this invitation went to.')
			: (string) $result['message'];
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

	/**
	 * The page's address: its word in the link's language, then the token.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {

		if (!empty($queryParameters['task'])) {
			return array();
		}

		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		unset($queryParameters['view']);

		$segments = array(ConfigboxCommerce2Partner::getPathWord(ConfigboxInvitationHelper::PATH_KEY, $langTag));

		if (!empty($queryParameters['token']) && preg_match('/^[a-f0-9]{64}$/', (string) $queryParameters['token']) === 1) {
			$segments[] = (string) $queryParameters['token'];
			unset($queryParameters['token']);
		}

		return $segments;
	}

}
