<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "clickable images" question type: one answer, each shown as an image.
 *
 * The selection is an answer id, and everything about that - storage, validation, prices,
 * the `selected` field with its answer choices - is the base class's answer-taking behaviour.
 * Nothing to add; the class exists so that the type has a home for anything that ever differs.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionImages extends ConfigboxQuestion {

	/**
	 * @inheritDoc The answer-taking types read the same selection - an answer id - and declare the
	 * same fields, so a saved question may move between them: only the widget changes.
	 */
	public static function getCompatibleTypes() {
		return array('radiobuttons', 'dropdown', 'images', 'checkbox');
	}

	/** @inheritDoc The chosen answer's prices and weight price the question. */
	public static function isPricedByAnswers() {
		return true;
	}

}
