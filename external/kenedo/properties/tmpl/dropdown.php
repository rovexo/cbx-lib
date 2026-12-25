<?php 
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyDropdown
 */
$choices = $this->getPropertyDefinition('choices', array());
// Legacy - old name was items
if (count($choices) == 0) {
	$choices = $this->getPropertyDefinition('items', array());
}

$options = array();
foreach ($choices as $key=>$item) {
	$options[$key] = $item;
}

// inheritedValue: the choice that leaves it to the level above says what that level currently is.
$inherited = $this->getInheritedValue();
if (isset($inherited['choice'], $inherited['choiceLabel']) && array_key_exists($inherited['choice'], $options)) {
	$options[$inherited['choice']] = $inherited['choiceLabel'];
}

// On an EDIT form the select must render what was LOADED - substituting the declared default for
// an empty stored value, or letting the browser fall back to the first option for an unmatched
// one, makes the next save write a value the form never read (calendar_first_day: NULL ->
// 'locale' on every untouched Apply; same class as the config form's language_tag). So: the
// default applies on CREATE forms only; on edit, an empty value renders an explicit none-option
// ('' posts back to NULL for nullable columns via getDataFromRequest), and a non-empty unmatched
// one is shown AS the stored value - saving that triggers the closed-enum check, which names the
// field instead of silently rewriting it.
$isEditForm = !empty($this->data->id);

if ($this->data->{$this->propertyName} or $this->data->{$this->propertyName} === '0' or $this->data->{$this->propertyName} === 0) {
	$value = $this->data->{$this->propertyName};
}
elseif(!$isEditForm && $this->getPropertyDefinition('default')) {
	$value = $this->getPropertyDefinition('default');
}
else {
	$value = NULL;
}

// A retired choice (`retiredChoices`) is offered only to the record that has it: shown as its value, kept on save.
$retired = $this->getPropertyDefinition('retiredChoices', array());
if ($isEditForm && is_array($retired) && $value !== NULL && !array_key_exists((string) $value, $options) && array_key_exists((string) $value, $retired)) {
	$options[(string) $value] = $retired[(string) $value];
}

if ($isEditForm && !array_key_exists((string) $value, $options)) {
	if ($value === NULL || $value === '') {
		$options = array('' => KText::_('JOIN_NONE_SELECTED')) + $options;
		$value = '';
	}
	else {
		$options = array($value => KText::sprintf('JOIN_STORED_VALUE_NOT_IN_CHOICES', $value)) + $options;
	}
}

// `placeholder`: on a CREATE form with nothing chosen yet (no value, no default), a first option that says to choose,
// so the browser does not preselect the first choice for the user (the payment provider form: "Choose a provider").
// It posts '' - a required field then says it is missing.
if (!$isEditForm && ($value === NULL || $value === '') && (string) $this->getPropertyDefinition('placeholder', '') !== '') {
	$options = array('' => (string) $this->getPropertyDefinition('placeholder')) + $options;
	$value = '';
}

// `lockedAfterStore`: once the record has a value it is shown, not offered (as the join type does).
// The hidden field keeps the name, so the form's conditional fields still read it.
if ($this->getPropertyDefinition('lockedAfterStore') && $isEditForm && $value !== NULL && $value !== '') {
	?>
	<input type="hidden" name="<?php echo hsc($this->propertyName);?>" id="<?php echo hsc($this->propertyName);?>" value="<?php echo hsc($value);?>">
	<div class="output-value"><?php echo hsc(isset($options[$value]) ? $options[$value] : $value);?></div>
	<?php
	return;
}

// `searchable`: a long list (time zones) gets the type-to-search box admin.js puts on .chosen-dropdown selects.
$selectCss = $this->getPropertyDefinition('searchable') ? 'form-select chosen-dropdown' : 'form-select';
echo KenedoHtml::getSelectField($this->propertyName, $options, $value, NULL, false, $selectCss);

// `helpText`: a line under the field that is always shown (plain text) - what the tooltip would hide.
if ($this->getPropertyDefinition('helpText', '') !== '') {
	?>
	<div class="form-text cb-field-help"><?php echo hsc($this->getPropertyDefinition('helpText'));?></div>
	<?php
}
