<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A selection the engine makes on the customer's behalf for a question that just became available.
 *
 * Built by ConfigboxRulesHelper::getAutoSelectItems() and handed on unchanged: it is what
 * getMakeSelectionResponse() puts in `configurationChanges.add`, so this object IS what the browser
 * and the API see. No serializer in between — json_encode() reads these public properties.
 *
 * @see ConfigboxRulesHelper::getAutoSelectItems()
 */
class ConfigboxAutoSelect {

	public int $questionId;
	public string $selection;
	public string $outputValue;

	/**
	 * @param ConfigboxQuestion $question
	 * @param string|int|float $selection answer id, or the value to set
	 */
	public function __construct(ConfigboxQuestion $question, $selection) {

		$this->questionId = (int) $question->id;

		// Cast, because the sources disagree: an answer id is a string but a calculated min/max is a
		// float, and without this one of them reached the browser as a JSON number.
		$this->selection = (string) $selection;

		// NOT strip_tags'd, unlike ConfigboxSelectionChange. This copy goes into the configurator's
		// DOM through updateSelection(), where question types that render markup (an upload's link, an
		// image swatch) need it intact. The stripped copy is the one bound for the confirm dialog.
		// Cast: getOutputValue() has paths that end in a DB read and can hand back null, which a typed
		// property turns into a TypeError where the old array literal just swallowed it.
		$this->outputValue = (string) $question->getOutputValue($selection);

	}

}
