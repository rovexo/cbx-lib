<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The events a webhook subscribes to, stored as the comma-separated list
 * #__configbox_webhooks.events holds. One checkbox per event from ConfigboxWebhookEvents, grouped;
 * an event added there appears here without touching this type. Validation REFUSES an unknown key
 * rather than dropping it - the same policy as the API token scopes, for the same reason: a
 * silently dropped event surfaces later as a delivery that never came.
 */
class KenedoPropertyWebhookevents extends KenedoProperty {

	/**
	 * The wire shape: the comma-separated list of event keys, the same string the column holds.
	 * Declared so the type generator treats the field as writable through this key (its scalar
	 * list does not know this type) and documents the vocabulary.
	 *
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type'        => 'string',
			'description' => 'Comma-separated event keys, from: '.implode(', ', ConfigboxWebhookEvents::getKeys()).'. An unknown key is refused.',
			'pattern'     => '^[a-z_.]+(,[a-z_.]+)*$',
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
	 * Checkboxes send nothing when none are ticked; the template posts a marker so that reads as
	 * a deliberate empty set (refused on this required field) rather than "unchanged".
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

		$clean = array();

		foreach ($values as $value) {
			$value = trim((string) $value);
			if ($value !== '' && !in_array($value, $clean, true)) {
				$clean[] = $value;
			}
		}

		$data->{$this->propertyName} = implode(',', $clean);

	}

	/**
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		$value = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';

		if ($value === '') {
			return true;
		}

		$renamed = ConfigboxWebhookEvents::getRenamedKeys();

		foreach (explode(',', $value) as $key) {
			if (!ConfigboxWebhookEvents::isKnown(trim($key)) && isset($renamed[trim($key)])) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('The event %s was renamed. Use %s.', trim($key), implode(' / ', $renamed[trim($key)])));
			}
			if (!ConfigboxWebhookEvents::isKnown(trim($key))) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('Unknown event %s. The events are %s.', trim($key), implode(', ', ConfigboxWebhookEvents::getKeys())));
			}
		}

		return true;

	}

	protected function getPossibleFilterValues() {

		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

		foreach (ConfigboxWebhookEvents::getEvents() as $key => $event) {
			$options[$key] = $event['label'];
		}

		return $options;

	}

	/**
	 * Exact set membership via FIND_IN_SET, never a LIKE.
	 *
	 * @param array $filters
	 * @return string[]
	 */
	public function getWheres($filters) {

		$db = KenedoPlatform::getDb();
		$wheres = array();

		foreach ($filters as $filterName => $value) {

			if (!$this->filterNameApplies($filterName)) {
				continue;
			}

			$colRef = '`'.$this->getTableAlias().'`.`'.$this->getTableColumnName().'`';
			$finds = array();

			foreach ((is_array($value) ? $value : array($value)) as $val) {
				$finds[] = "FIND_IN_SET('".$db->getEscaped($val)."', ".$colRef.")";
			}

			if ($finds) {
				$wheres[] = '('.implode(' OR ', $finds).')';
			}

		}

		return $wheres;

	}

	/**
	 * The list cell: the keys as chips, each titled with its label - compact, and what a developer
	 * reading the receiver's code looks for.
	 */
	function getOutputValueFromRecordData($record) {

		$value = isset($record->{$this->propertyName}) ? (string) $record->{$this->propertyName} : '';
		$events = ConfigboxWebhookEvents::getEvents();
		$chips = array();

		foreach (array_filter(array_map('trim', explode(',', $value))) as $key) {
			$chips[] = '<code class="cb-webhook-event-chip" title="'.hsc(isset($events[$key]) ? $events[$key]['label'] : '').'">'.hsc($key).'</code>';
		}

		return implode(' ', $chips);

	}

}
