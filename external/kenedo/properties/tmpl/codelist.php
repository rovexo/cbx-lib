<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A searchable multiple choice of codes (admin.js enhances select.chosen-dropdown with configbox/tomselect). The
 * empty first entry makes the form send the field when nothing is picked, so clearing it is saved.
 *
 * @var $this KenedoPropertyCodelist
 */
$choices = $this->getChoices();
$selected = KenedoPropertyCodelist::toCodes($this->data->{$this->propertyName} ?? '');
// Stored codes that are not among the choices stay, as they are
foreach ($selected as $code) {
	if (!isset($choices[$code])) {
		$choices[$code] = $code;
	}
}
$id = 'property-codelist-'.$this->propertyName;
?>
<input type="hidden" name="<?php echo hsc($this->propertyName);?>[]" value="">
<select multiple class="form-select chosen-dropdown cb-codelist" id="<?php echo hsc($id);?>" name="<?php echo hsc($this->propertyName);?>[]"
	data-always-search="1" data-cb-codelist="<?php echo hsc($this->propertyName);?>"
	<?php if ($this->getPropertyDefinition('emptyText')) { ?>placeholder="<?php echo hsc($this->getPropertyDefinition('emptyText'));?>"<?php } ?>>
	<?php foreach ($choices as $code => $label) { ?>
		<option value="<?php echo hsc($code);?>"<?php echo in_array((string) $code, $selected, true) ? ' selected' : '';?>><?php echo hsc($label);?></option>
	<?php } ?>
</select>
