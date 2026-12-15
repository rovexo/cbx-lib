<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One selection that cannot stand as things now are — and, when the engine found one, what to put
 * in its place.
 *
 * The unit of ConfigboxRulesHelper::getInconsistencies()'s result, and what the browser and the API
 * receive: getMakeSelectionResponse() puts these objects straight into the response, so json_encode()
 * reads these public properties. There is no serializer in between.
 *
 * That result stays a plain array keyed by question id: getInconsistencies()'s outer do/while repeats
 * while the COUNT grows and each lap overwrites entries by question id, so the keying and the
 * overwrite-not-append semantics are the loop's exit condition, not an implementation detail.
 *
 * @see ConfigboxRulesHelper::getInconsistencies()
 * @see ConfigboxSelectionChange
 */
class ConfigboxInconsistency {

	public int $questionId;
	public string $questionTitle;
	/** The selection being given up; '' when there was none (see Reason::AutoSelect). */
	public string $selection;
	public string $outputValue;
	/** Whether the customer must confirm before this is applied. */
	public bool $confirmChanges;
	public ConfigboxInconsistencyReason $reason;
	/** Localized, customer-facing. Only ValidationFailed sets it; '' otherwise. */
	public string $message;
	/** Assigned after construction, once the engine has looked for a replacement. */
	public ?ConfigboxSelectionChange $replacement = null;

	/**
	 * @param ConfigboxQuestion $question
	 * @param string|int|float|null $selection the selection being given up, or '' / null when the
	 *                              question had none — which is the auto-select case, and the reason
	 *                              the output value is not rendered for it.
	 * @param string $message localized reason text; ValidationFailed only
	 */
	public function __construct(ConfigboxQuestion $question, $selection, ConfigboxInconsistencyReason $reason, string $message = '') {

		$this->questionId = (int) $question->id;
		$this->questionTitle = (string) $question->title;
		$this->selection = ($selection === null) ? '' : (string) $selection;
		$this->outputValue = ($this->selection === '') ? '' : strip_tags((string) $question->getOutputValue($selection));
		$this->confirmChanges = ($question->behavior_on_changes == 'confirm');
		$this->reason = $reason;
		$this->message = $message;

	}

}
