<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "a checkbox" question type: one answer that is either picked (the answer id) or not ('').
 *
 * The selection is an answer id, and everything about that - storage, validation, prices,
 * the `selected` field with its answer choices - is the base class's answer-taking behaviour.
 * Nothing to add; the class exists so that the type has a home for anything that ever differs.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionCheckbox extends ConfigboxQuestion {

	/**
	 * @inheritDoc The answer-taking types read the same selection - an answer id - and declare the
	 * same fields, so a saved question may move between them. A checkbox that becomes radio buttons
	 * simply shows all its answers as radios; the rules on "the chosen answer" keep their meaning.
	 */
	public static function getCompatibleTypes() {
		return array('radiobuttons', 'dropdown', 'images', 'checkbox');
	}

	/** @inheritDoc The chosen answer's prices and weight price the question. */
	public static function isPricedByAnswers() {
		return true;
	}

}
