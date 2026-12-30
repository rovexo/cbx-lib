<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Security\FormTokens;

/**
 * ConfigboxFormTokenHelper - the name from before the namespaces: the form token, a secret per visitor session
 * that a page puts into the forms that change something, and that the task receiving the form checks - the guard
 * against another site making a signed-in visitor's browser post to the shop (cross-site request forgery).
 * Every method forwards to the service; new code asks for that.
 *
 * Rovexo\CbxCore\Framework\Security:
 *   FormTokens    the session's token, the hidden field that carries it, and whether a request carries it
 *   RequestGuard  whether a request may run a task, by the task's guard (KenedoController::getRequestGuard())
 *
 * A form carries the token as the hidden field FIELD_NAME (getHiddenField()); a script that sends a form by XHR
 * sends that field along with the rest (new FormData(form) does). The page hands the token to its scripts in the
 * loader's config (formToken); configbox/server sends it as the header HEADER_NAME on every request and puts the
 * hidden field into the page's POST forms.
 *
 * @see docs/technical/com_configbox_kenedo_controller.md "Request guards"
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxFormTokenHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const FIELD_NAME = FormTokens::FIELD_NAME;

	/** The header a script sends the token in (a page of another site cannot set it on a request here). */
	const HEADER_NAME = FormTokens::HEADER_NAME;

	/** HEADER_NAME as PHP finds it in $_SERVER. */
	const HEADER_SERVER_KEY = FormTokens::HEADER_SERVER_KEY;

	const SESSION_KEY = FormTokens::SESSION_KEY;

	/**
	 * @return string This session's token; made the first time it is asked for.
	 * @see FormTokens::getToken()
	 */
	public static function getToken() {
		return Cbx::get(FormTokens::class)->getToken();
	}

	/**
	 * The hidden input that carries the token, ready to print. Nothing on a page a full-page cache may give to
	 * other visitors, nor on a page drawn on a provisional session (the configurator page of a new visitor).
	 *
	 * @return string
	 * @see FormTokens::getHiddenField()
	 */
	public static function getHiddenField() {
		return Cbx::get(FormTokens::class)->getHiddenField();
	}

	/**
	 * @return bool Whether the request carries this session's token - in the field FIELD_NAME, or in
	 *              the header HEADER_NAME (configbox/server puts it there on every request it sends).
	 * @see FormTokens::requestHasValidToken()
	 */
	public static function requestHasValidToken() {
		return Cbx::get(FormTokens::class)->requestHasValidToken();
	}

	/**
	 * @return string What to tell somebody whose form came without a valid token - in practice a page
	 *                that was open while the session ended.
	 * @see FormTokens::getRefusalMessage()
	 */
	public static function getRefusalMessage() {
		return Cbx::get(FormTokens::class)->getRefusalMessage();
	}

}
