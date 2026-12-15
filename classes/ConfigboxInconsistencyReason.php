<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Why a selection could not stand when the rules were re-checked.
 *
 * Replaces the free-text `reason` string the engine used to put in the inconsistency array, which
 * carried two different things in one field: three sentinel phrases ('question invalid',
 * 'answer invalid', 'autoselect') that code could branch on, and — on the validation path — a
 * *localized user message*, which code could not. Those are now separate:
 * ConfigboxInconsistency::$reason is this enum, ConfigboxInconsistency::$message is the localized
 * text (empty for every case but ValidationFailed).
 *
 * The backing values are stable machine identifiers and travel on the wire. They are NOT
 * translatable and must never be shown to a customer — that is what $message is for.
 *
 * @see ConfigboxInconsistency
 */
enum ConfigboxInconsistencyReason: string {

	/** The question itself stopped applying, so whatever was selected in it cannot stand. */
	case QuestionInvalid = 'question-invalid';

	/** The question still applies, but the selected answer's own rule now blocks it. */
	case AnswerInvalid = 'answer-invalid';

	/** A free-value question whose value failed validation (min/max or a type check). */
	case ValidationFailed = 'validation-failed';

	/**
	 * Not an inconsistency in the customer's configuration at all: a question that BECAME available
	 * and got a selection made for it. It rides the same list so a single pass over the result
	 * describes everything that changed. Such an entry always carries a replacement and never a
	 * previous selection.
	 */
	case AutoSelect = 'autoselect';

}
