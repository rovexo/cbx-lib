<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyCheckboxes — several choices out of a fixed set, one checkbox each, stored as a comma-separated list
 * of the chosen keys in a plain VARCHAR column.
 *
 * Definition keys:
 *   `choices`     key => label, in the order they are shown (a store's model_property_customization can add or relabel
 *                 one, like any other definition key)
 *   `choiceNotes` key => a line under the label, optional
 *
 * Unknown keys are REFUSED, not dropped - a silently dropped key surfaces later as something that never happened (the
 * same policy as webhook events and API token scopes). Nothing ticked stores '' (the template posts a marker, so an
 * empty set is a choice, not "unchanged").
 *
 * The first user: Settings › AI Backend Assistant › "What the assistant may also read" (ai_admin_read_also).
 */
class KenedoPropertyCheckboxes extends KenedoProperty {

	/**
	 * @return array key => label
	 */
	public function getChoices() {
		$choices = $this->getPropertyDefinition('choices', array());
		return is_array($choices) ? $choices : array();
	}

	/**
	 * @return array key => note
	 */
	public function getChoiceNotes() {
		$notes = $this->getPropertyDefinition('choiceNotes', array());
		return is_array($notes) ? $notes : array();
	}

	/**
	 * The keys a stored value holds.
	 *
	 * @param string|null $value
	 * @return string[]
	 */
	public static function splitValue($value) {
		return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $value)), 'strlen')));
	}

	/**
	 * The wire shape: the same comma-separated string the column holds. Not a getValueSet() enum - that would say a
	 * value is ONE of the keys, and a list of two would read as invalid to every consumer of the schemas.
	 *
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type'        => 'string',
			'description' => 'Comma-separated keys, from: '.implode(', ', array_keys($this->getChoices())).'. Empty for none. An unknown key is refused.',
			'pattern'     => '^([A-Za-z0-9_.-]+(,[A-Za-z0-9_.-]+)*)?$',
		);
	}

	/**
	 * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
	 *
	 * @return string
	 */
	public function getRequestMarkerName() {
		return $this->propertyName.'_submitted';
	}

	/**
	 * Checkboxes send nothing when none are ticked; the marker the template posts makes that an empty set.
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		$raw = KRequest::getVar($this->propertyName, NULL);

		if ($raw === NULL) {
			$markerSent = (KRequest::getVar($this->getRequestMarkerName(), NULL) !== NULL);
			$data->{$this->propertyName} = ($markerSent) ? '' : NULL;
			return;
		}

		$values = is_array($raw) ? KRequest::getArray($this->propertyName) : explode(',', KRequest::getString($this->propertyName, ''));

		$data->{$this->propertyName} = implode(',', self::splitValue(implode(',', array_map('strval', $values))));

	}

	/**
	 * @param object $data
	 * @return bool
	 * @throws KenedoValidationException
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		$value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';
		$choices = $this->getChoices();

		foreach (self::splitValue($value) as $key) {
			if (!array_key_exists($key, $choices)) {
				throw KenedoValidationException::forProperty($this, sprintf(KText::_('KENEDO_CHECKBOXES_UNKNOWN', 'Unknown choice %s. The choices are %s.'), $key, implode(', ', array_keys($choices))));
			}
		}

		return true;

	}

	/** The chosen labels, as escaped text. */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	/**
	 * The chosen labels, comma-separated, in the order of the choices.
	 */
	function getOutputValueFromRecordData($record) {

		$chosen = self::splitValue(isset($record->{$this->propertyName}) ? $record->{$this->propertyName} : '');
		$labels = array();

		foreach ($this->getChoices() as $key => $label) {
			if (in_array((string) $key, $chosen, true)) {
				$labels[] = $label;
			}
		}

		return implode(', ', $labels);

	}

}
