<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyJson — a column that stores a JSON document.
 *
 * ConfigBox stores JSON-ish data (snapshots, overrides, custom-field bags) in TEXT/LONGTEXT columns and
 * hand-`json_decode`s it everywhere. Before this type, such a column had no property (so it was invisible to
 * admin CRUD) OR was declared as `string` — which mangles JSON: the default request handler HTML-escapes it
 * and check() does no validation, so an operator could trivially save a broken value.
 *
 * `KenedoPropertyJson`:
 *   - reads the raw request value WITHOUT the string mangling (uses ALLOW_RAW),
 *   - VALIDATES it is decodable JSON in check() (empty is allowed unless required),
 *   - stores a normalised, compact JSON string (or leaves valid JSON as-is),
 *   - renders a pretty-printed, read-friendly value in the list, and a <textarea> in the form.
 *
 * Declare: `['type' => 'json', 'label' => KText::_('Snapshot')]`. For engine-managed columns that should NOT
 * be operator-edited at all, simply declare no property (the model reads/writes them directly) — this type
 * is for JSON that a human may inspect or edit.
 */
class KenedoPropertyJson extends KenedoProperty {

	function getDataFromRequest(&$data) {

		// Read the raw POSTed value without the default HTML-escaping that would corrupt JSON. Mirrors
		// the base ALLOW_RAW path — including its lack of stripslashes(), which was magic_quotes
		// compensation and ate real backslashes on every supported PHP. See
		// KenedoProperty::getDataFromRequest().
		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = null;
			return true;
		}

		$raw = KRequest::getVar($this->propertyName, '', 'METHOD');

		// An API caller sends the document itself, not a string holding one: the entity API decodes
		// the request body and seeds the request with a PHP array. That IS the value, already
		// decoded; encoding it is the same normalisation the string path does below.
		if (is_array($raw)) {
			$data->{$this->propertyName} = count($raw) ? json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
			return true;
		}

		if (trim((string) $raw) === '') {
			$data->{$this->propertyName} = null;
			return true;
		}

		// Normalise valid JSON to a canonical compact form; leave invalid input untouched so check() can
		// report it against what the user actually typed.
		$decoded = json_decode($raw, true);
		if (json_last_error() === JSON_ERROR_NONE) {
			$data->{$this->propertyName} = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}
		else {
			$data->{$this->propertyName} = $raw;
		}

		return true;
	}

	/**
	 * A non-empty value must be valid JSON.
	 * @param object $data
	 * @return bool
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;

		if ($value === null || $value === '') {
			return true; // required-ness handled by parent
		}

		json_decode($value);
		if (json_last_error() !== JSON_ERROR_NONE) {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s is not valid JSON: %s', $this->getPropertyDefinition('label'), json_last_error_msg()));
		}

		return true;
	}

	function getOutputValueFromRecordData($record) {

		$value = $record->{$this->propertyName};
		if ($value === null || $value === '') {
			return '';
		}

		// Pretty-print for display; fall back to the raw string if it doesn't decode.
		$decoded = json_decode($value, true);
		if (json_last_error() === JSON_ERROR_NONE) {
			return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}
		return $value;
	}

	/**
	 * In a list cell or on a read-only record the document is shown as it is, escaped and
	 * pre-formatted - a JSON string that happens to hold a tag is data, not markup.
	 *
	 * @param object $record
	 * @return string
	 */
	function getCellContentInListingTable($record) {
		$text = (string) $this->getOutputValueFromRecordData($record);
		return ($text === '') ? '' : '<pre class="cb-json-value">'.hsc($text).'</pre>';
	}

	/** Textarea form field. */
	protected function getAdminTemplateFile() {
		$regularFolder = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl';
		$customFolder = KenedoPlatform::p()->getDirCustomization().'/properties/tmpl';
		foreach (array($customFolder.'/json.php', $regularFolder.'/json.php') as $file) {
			if (file_exists($file)) {
				return $file;
			}
		}
		return NULL;
	}


	/**
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'text';
	}

}
