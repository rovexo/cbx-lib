<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin form field for a KenedoPropertyJson property: a monospace textarea holding the (pretty-printed) JSON.
 * @var $this KenedoPropertyJson
 */

$value = $this->data->{$this->propertyName};

// Show it pretty-printed for editing; leave invalid input as-is so the user can fix it.
$decoded = json_decode((string) $value, true);
if ($value !== null && $value !== '' && json_last_error() === JSON_ERROR_NONE) {
	$value = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
?>
<textarea
	id="<?php echo hsc($this->propertyName); ?>"
	name="<?php echo hsc($this->propertyName); ?>"
	class="form-control cb-json-field"
	rows="<?php echo (int) $this->getPropertyDefinition('rows', 8); ?>"
	spellcheck="false"
	style="font-family: ui-monospace, Menlo, Consolas, monospace; white-space: pre;"
><?php echo hsc($value); ?></textarea>
