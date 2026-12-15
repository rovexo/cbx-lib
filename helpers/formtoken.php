<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A secret per visitor session that a storefront page puts into the forms that change something,
 * and that the task receiving the form checks - the guard against another site making a signed-in
 * visitor's browser post to the shop (cross-site request forgery).
 *
 * Kept in ConfigBox's own session (KSession), so it works the same on every host. A form carries it
 * as the hidden field FIELD_NAME (getHiddenField()); a script that sends a form by XHR sends that
 * field along with the rest (new FormData(form) does).
 *
 * KenedoController::execute() asks for it on every task that changes something (the request guards,
 * see KenedoController::getRequestGuard() and docs/technical/com_configbox_kenedo_controller.md "Request guards"). The
 * page hands it to its scripts in the AMD loader's config (formToken); configbox/server sends it as the
 * header HEADER_NAME on every request and puts the hidden field into the page's POST forms.
 */
class ConfigboxFormTokenHelper {

	const FIELD_NAME = 'cb_form_token';

	/** The header a script sends the token in (a page of another site cannot set it on a request here). */
	const HEADER_NAME = 'X-CB-Form-Token';

	/** HEADER_NAME as PHP finds it in $_SERVER. */
	const HEADER_SERVER_KEY = 'HTTP_X_CB_FORM_TOKEN';

	const SESSION_KEY = 'cb_form_token';

	/**
	 * @return string This session's token; made the first time it is asked for.
	 */
	public static function getToken() {

		$token = (string) KSession::get(self::SESSION_KEY, '');

		if ($token === '') {
			$token = ConfigboxApiTokenHelper::randomUrlToken(24);
			KSession::set(self::SESSION_KEY, $token);
		}

		return $token;
	}

	/**
	 * The hidden input that carries the token, ready to print. Every ConfigBox POST form prints it
	 * itself: main.js arms forms too, but only once RequireJS has loaded configbox/server - a form sent
	 * before that (a quick click, a slow connection, no JavaScript) would go without it and be refused.
	 *
	 * Nothing on a page a full-page cache may give to other visitors (ConfigboxViewHelper::
	 * pageIsSharedByCache(), the same decision as the loader config's formToken): one visitor's token
	 * must not reach the next. There the scripts arm the form once they have the session's token.
	 *
	 * @return string
	 */
	public static function getHiddenField() {
		if (ConfigboxViewHelper::pageIsSharedByCache()) {
			return '';
		}
		return '<input type="hidden" name="'.self::FIELD_NAME.'" value="'.hsc(self::getToken()).'" />';
	}

	/**
	 * @return bool Whether the request carries this session's token - in the field FIELD_NAME, or in
	 *              the header HEADER_NAME (configbox/server puts it there on every request it sends).
	 */
	public static function requestHasValidToken() {

		$token = (string) KSession::get(self::SESSION_KEY, '');

		if ($token === '') {
			return false;
		}

		// Either one will do: a page can carry a field from before the session's token changed while
		// its script already sends the current one in the header.
		$sent = array(
			KRequest::getString(self::FIELD_NAME, ''),
			isset($_SERVER[self::HEADER_SERVER_KEY]) ? (string) $_SERVER[self::HEADER_SERVER_KEY] : '',
		);

		foreach ($sent as $value) {
			if ($value !== '' && hash_equals($token, $value)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return string What to tell somebody whose form came without a valid token - in practice a page
	 *                that was open while the session ended.
	 */
	public static function getRefusalMessage() {
		return KText::_('FORM_TOKEN_INVALID', 'This page was open for a long time and is no longer valid. Please reload it and try again.');
	}

}
