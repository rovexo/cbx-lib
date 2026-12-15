<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The server's half of configbox/formissues (assets/javascript/formissues.js): every problem of a
 * form shown at once, each next to its field.
 *
 * A form that uses it carries `data-form-issues` plus the texts from getFormAttributes() - the
 * script holds no word of its own, so what it says before sending is in the store's language, not
 * the browser's. A field's own `data-msg-required` / `data-msg-email` overrides the form's text. A
 * field marked `data-amount` must be empty or an amount above zero, said with its `data-msg-amount`.
 *
 * What the server refuses comes back the same way:
 *  - a JSON answer carries `issues` - KenedoValidationException::getMessagesByField(), field name =>
 *    message - and formissues.show() marks them;
 *  - a page that is rendered again (a refused POST) marks the field itself, in the markup the script
 *    writes: `.c2p-field.is-invalid` with a `.c2p-field-error` in the storefront, `.is-invalid` with
 *    an `.invalid-feedback` in the back office.
 *
 * Problems that belong to no visible field go to the form's summary, the element marked
 * `data-form-issues-summary`.
 */
class ConfigboxFormIssuesHelper {

	/**
	 * The data attributes for the <form> tag, ready to print (with a leading space).
	 *
	 * @param string[] $texts Overrides, by key: required, email, repeat, one, many
	 * @return string
	 */
	public static function getFormAttributes(array $texts = array()) {

		$texts += array(
			'required' => KText::_('COMMERCE2_PARTNER_ISSUE_REQUIRED', 'Please fill in this field.'),
			'email'    => KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'),
			'repeat'   => KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD_REPEAT', 'The two passwords are not the same.'),
			'one'      => KText::_('COMMERCE2_PARTNER_ISSUES_ONE', 'One field needs your attention - it is marked below.'),
			'many'     => KText::_('COMMERCE2_PARTNER_ISSUES_MANY', '%s fields need your attention - they are marked below.'),
		);

		$attributes = ' novalidate="novalidate" data-form-issues="1"';

		foreach ($texts as $key => $text) {
			$attributes .= ' data-msg-'.$key.'="'.hsc($text).'"';
		}

		return $attributes;

	}

}
