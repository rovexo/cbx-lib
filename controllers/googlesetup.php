<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Google's way back after the sign-in on the screen "Google set-up": <store>/cbx-api/googlesetup/callback.
 */
class ConfigboxControllerGooglesetup extends KenedoController {

	protected function getDefaultModel() { return null; }
	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	/** Public: Google sends the browser here, outside the back office. finishSignIn() lets in only the browser that started. */
	public function isAuthorized($task = '') {
		return true;
	}

	/** A form token cannot come back from Google. The one-time state, bound to a cookie of this browser, takes its place. */
	protected function getTaskGuards() {
		return array('callback' => KenedoController::GUARD_NONE);
	}

	function callback() {

		KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');
		KenedoPlatform::p()->setResponseHeader('Referrer-Policy', 'no-referrer');

		$answer = ConfigboxGoogleSetup::finishSignIn(KRequest::getString('state', ''), KRequest::getString('code', ''), KRequest::getString('error', ''));

		if ($answer['url'] === '') {
			ConfigboxApiResponse::problem(400, 'SIGN_IN_EXPIRED', KText::_('GOOGLE_SETUP_SIGN_IN_EXPIRED', 'This sign-in has expired or was started in another browser. Please start again on the Google set-up screen of your store.'))->send();
			return;
		}

		KenedoPlatform::p()->redirect($answer['url'].(strpos($answer['url'], '?') === false ? '?' : '&').'google_result='.$answer['result']);
	}

}
