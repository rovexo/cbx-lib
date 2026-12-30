<?php

namespace Rovexo\CbxCore\Framework\Errors;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The data was refused. The caller can fix it and try again.
 *
 * This is the "you left the title empty" / "that currency code is taken" case: nothing is broken,
 * the request was simply not acceptable. It carries the FIELD as well as the message, because a
 * form needs to know where to put the text, and it can carry several at once so a save reports
 * every problem rather than only the first.
 *
 * Controllers answer these with 422 and the messages. They are NOT logged as errors - a shop owner
 * mistyping a value is not an incident, and logging it as one buries the incidents that matter.
 */
#[LegacyName('KenedoValidationException')]
class ValidationException extends KenedoException {

	/**
	 * @var array[] One entry per problem: ['field' => string, 'label' => string, 'message' => string]
	 */
	protected $issues = array();

	/**
	 * @param string $message A human-readable summary; the first issue's message when there is one
	 * @param array[] $issues Field-level problems, each with 'field', 'label' and 'message'
	 */
	public function __construct($message = '', array $issues = array()) {

		// A single-issue exception is the common case, so let it be constructed from just a message.
		if (!$issues && $message !== '') {
			$issues = array(array('field' => '', 'label' => '', 'message' => $message));
		}

		if ($message === '' && $issues) {
			$message = $issues[0]['message'];
		}

		parent::__construct($message);

		$this->issues = $issues;

	}

	/**
	 * Builds one for a single property, so callers do not assemble the array shape by hand.
	 *
	 * @param KenedoProperty $property
	 * @param string $message
	 * @return self
	 */
	public static function forProperty($property, $message) {

		$label = $property->getPropertyDefinition('label', $property->propertyName);

		return new self($message, array(array(
			'field' => $property->propertyName,
			'label' => (string) $label,
			'message' => $message,
		)));

	}

	/**
	 * @return array[] Field-level problems
	 */
	public function getIssues() {
		return $this->issues;
	}

	/**
	 * Merges another validation failure into this one, so a save can report every field at once
	 * instead of stopping at the first.
	 *
	 * @param KenedoValidationException $other
	 * @return void
	 */
	public function absorb(KenedoValidationException $other) {

		foreach ($other->getIssues() as $issue) {
			$this->issues[] = $issue;
		}

		if ($this->message === '') {
			$this->message = $other->getMessage();
		}

	}

	/**
	 * The problems by the field they belong to, for a form that marks each field where it stands
	 * (configbox/formissues shows them). Issues that name no field are left out - they belong in
	 * the form's summary, which getMessage() / getMessages() give. A field named twice keeps its
	 * first message.
	 *
	 * @return string[] field name => message
	 */
	public function getMessagesByField() {

		$messages = array();

		foreach ($this->issues as $issue) {
			if ($issue['field'] !== '' && !isset($messages[$issue['field']])) {
				$messages[$issue['field']] = $issue['message'];
			}
		}

		return $messages;

	}

	/**
	 * Every message, in order - for contexts that want one blob of text rather than fields.
	 *
	 * @return string[]
	 */
	public function getMessages() {

		$messages = array();

		foreach ($this->issues as $issue) {
			$messages[] = $issue['message'];
		}

		return $messages;

	}

}
