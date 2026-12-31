<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The server's half of configbox/xhrforms (assets/javascript/xhrforms.js): the storefront's forms that
 * save without a page load - the partner area, the customer area and the pages reached from them.
 *
 * A form takes part with getFormAttributes() on its <form> tag and ConfigboxFormTokenHelper's hidden
 * field inside it. The script checks it (configbox/formissues), sends it with output_mode=view_only and
 * reads the answer:
 *
 *   it worked    {success: true,  messages: [sentence], data: {url, issues: {}}}
 *                The script fetches `url` - the page the plain form would have been sent back to - and
 *                puts its view in place of the one on the page. What changed is therefore rendered by
 *                the server, exactly as a reload would show it, and nothing is worked out in the browser.
 *                `reload: true` asks for a real page load instead (the visitor was just signed in, so
 *                the site around the view changes as well).
 *   refused      {success: false, errors: [sentence], data: {issues: {field name => message}}}
 *                Each issue is marked under its field; the sentence goes to the form's summary.
 *
 * Without the script the same form posts the plain way and the task redirects, as before. A task tells
 * the two apart with isXhr(), and in the XHR case leaves the session alone - no system message and no
 * refused values parked for the next page, which would otherwise show up on a later visit.
 *
 * The rules stay on the server, in the services the tasks call; the script's own checks on the way
 * (required, e-mail, amounts) only spare a round trip.
 */
class ConfigboxXhrFormHelper {

	/**
	 * @return bool Whether the request came from configbox/xhrforms, which wants JSON back.
	 */
	public static function isXhr() {
		return (KenedoPlatform::p()->getOutputMode() === 'view_only');
	}

	/**
	 * The data attributes for the <form> tag, ready to print (with a leading space): configbox/
	 * formissues' checks and texts, plus what configbox/xhrforms says while and after it sends.
	 *
	 * @param string   $name  What the form is, the same on every render (address, member, limits-12...)
	 * @param string[] $texts Overrides of the formissues texts (see ConfigboxFormIssuesHelper)
	 * @return string
	 */
	public static function getFormAttributes($name, array $texts = array()) {

		$attributes = ConfigboxFormIssuesHelper::getFormAttributes($texts);
		$attributes .= ' data-xhr-form="'.hsc($name).'"';
		$attributes .= ' data-msg-saving="'.hsc(KText::_('XHRFORM_SAVING', 'Saving...')).'"';
		$attributes .= ' data-msg-failed="'.hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.')).'"';

		return $attributes;
	}

	/**
	 * @return string The place at the top of a form where what the server said goes when no field can
	 *                carry it (configbox/formissues' summary), hidden until then - ready to print.
	 */
	public static function getSummaryHtml() {
		return '<div class="c2p-form-errors" role="alert" tabindex="-1" data-form-issues-summary hidden="hidden"></div>';
	}

	/**
	 * The attributes of a one-button form in a list (remove, make default, turn off): sent the same
	 * way, no fields to check.
	 *
	 * @param string $name
	 * @param string $confirm A question asked before it is sent, '' for none
	 * @return string
	 */
	public static function getActionAttributes($name, $confirm = '') {

		$attributes = ' data-xhr-form="'.hsc($name).'"';
		$attributes .= ' data-msg-failed="'.hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.')).'"';

		if ($confirm !== '') {
			$attributes .= ' data-confirm="'.hsc($confirm).'"';
			// Asks from the first moment on, also before configbox/xhrforms is there: the script reads the answer
			$attributes .= ' onsubmit="'.hsc("this.dataset.confirmed = window.confirm(this.dataset.confirm) ? '1' : '0'; return this.dataset.confirmed === '1';").'"';
		}

		return $attributes;
	}

	/**
	 * @param string $message  What happened, said to the person ("The address was saved.")
	 * @param string $pageLink The page to show now, before routing - where the plain form redirects to
	 * @param bool   $reload   A real page load instead of putting the view in place
	 * @return array The answer for sendJsonResponse()
	 */
	public static function getDoneAnswer($message, $pageLink, $reload = false) {

		return array(
			'success'  => true,
			'errors'   => array(),
			'messages' => array((string) $message),
			'data'     => array(
				'issues' => new stdClass(),
				'url'    => KLink::getRoute($pageLink, false),
				'reload' => (bool) $reload,
			),
		);
	}

	/**
	 * The answer to a decision on a request (configbox/requestRows): the row says it, the page stays.
	 *
	 * @param string $message   What happened ("Lukas Brandner is approved ...")
	 * @param string $link      Where to go on from here, routed; '' for nowhere
	 * @param string $linkLabel
	 * @return array The answer for sendJsonResponse()
	 */
	public static function getDecidedAnswer($message, $link = '', $linkLabel = '') {

		return array(
			'success'  => true,
			'errors'   => array(),
			'messages' => array((string) $message),
			'data'     => array(
				'issues'    => new stdClass(),
				'link'      => (string) $link,
				'linkLabel' => (string) $linkLabel,
			),
		);
	}

	/**
	 * @param string   $message What to tell the person when no field can carry it
	 * @param string[] $issues  field name => message
	 * @return array The answer for sendJsonResponse()
	 */
	public static function getRefusedAnswer($message, array $issues = array()) {

		return array(
			'success'  => false,
			'errors'   => array((string) $message),
			'messages' => array(),
			'data'     => array('issues' => (object) $issues),
		);
	}

	/**
	 * A service's refusal by the form's field names: the services name their own fields (line1,
	 * display_name), the forms carry a prefix (address_line1, customer_display_name).
	 *
	 * @param KenedoValidationException $e
	 * @param string[] $fieldMap the service's field name => the form's
	 * @return string[] form field name => message
	 */
	public static function getIssues(KenedoValidationException $e, array $fieldMap = array()) {

		$issues = array();

		foreach ($e->getMessagesByField() as $field => $message) {
			$issues[isset($fieldMap[$field]) ? $fieldMap[$field] : $field] = $message;
		}

		return $issues;
	}

	/**
	 * @return bool Whether the request carries this session's form token (ConfigboxFormTokenHelper)
	 */
	public static function hasValidToken() {
		return ConfigboxFormTokenHelper::requestHasValidToken();
	}

}
