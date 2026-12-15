<?php
defined('CB_VALID_ENTRY') or die();

/**
 * "Use this instead" — the replacement the rules engine found for a selection that could not stand.
 *
 * Hangs off ConfigboxInconsistency::$replacement, where its presence is what distinguishes "this gets
 * cleared" from "this gets swapped". Also handed straight to `configurationChanges.add` when the
 * change is applied, so this object is what the browser and the API see — json_encode() reads these
 * public properties, there is no serializer in between.
 *
 * @see ConfigboxInconsistency
 */
class ConfigboxSelectionChange {

	public int $questionId;
	public string $selection;
	public string $outputValue;
	public string $replacedValue;
	public bool $confirmChanges;

	/**
	 * Mind the order: the output values are rendered BEFORE the cast to string, so a caller holding a
	 * raw value (a float from a calculated min/max, say) hands getOutputValue() that value with its
	 * type intact — it formats by question type, and a calendar question parses what it is given.
	 * The one caller that cannot do this is the auto-select fold-in in getInconsistencies(), which
	 * only has ConfigboxAutoSelect's already-stringified copy; harmless, because getOutputValue()
	 * normalizes a numeric string the same way (PHP array keys and number formatting both coerce).
	 *
	 * @param ConfigboxQuestion $question
	 * @param string|int|float $newSelection answer id, or the value to switch to
	 * @param string|int|float|null $oldSelection what it replaces; null when nothing was selected
	 */
	public function __construct(ConfigboxQuestion $question, $newSelection, $oldSelection) {

		$this->questionId = (int) $question->id;
		$this->selection = (string) $newSelection;

		// strip_tags'd, unlike ConfigboxAutoSelect's copy of the same value. This one is prose: it
		// feeds getConfirmationText() -> window.confirm(), which renders plain text, and the API's
		// affects[].replacement.outputValue. Leaving markup in shows a customer raw tags.
		// (strip_tags also coerces, which is what keeps these typed properties safe from a null.)
		$this->outputValue = strip_tags((string) $question->getOutputValue($newSelection));

		$this->replacedValue = ($oldSelection === null || $oldSelection === '') ? '' : strip_tags((string) $question->getOutputValue($oldSelection));

		$this->confirmChanges = ($question->behavior_on_changes == 'confirm');

	}

}
