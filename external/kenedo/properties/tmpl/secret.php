<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertySecret
 *
 * A stored secret: "Stored - ends in ‧‧‧‧1234" and Replace. None stored: an empty input. A new record
 * whose definition says `showOnNew` shows the value initData() generated, in clear, so it can be copied
 * to the other side before the first save - after that it is never shown again.
 *
 * `keyCheck` adds a Check button under the field; `helpText` a line of text that is always shown.
 */
$tags = (array) $this->getPropertyDefinition('optionTags', array());
$multiline = isset($tags['USE_TEXTAREA']);
$isNew = empty($this->data->{$this->model->getTableKey()});
$value = isset($this->data->{$this->propertyName}) ? (string) $this->data->{$this->propertyName} : '';

if ($isNew && $this->getPropertyDefinition('showOnNew') && $value !== '' && !ConfigboxSecretStore::isEncrypted($value)) {
	?>
	<input class="form-control cb-secret-input" type="text" id="<?php echo hsc($this->propertyName);?>" name="<?php echo hsc($this->propertyName);?>" value="<?php echo hsc($value);?>" autocomplete="off" spellcheck="false" />
	<div class="form-text"><?php echo KText::_('KENEDO_SECRET_SHOWN_ONCE', 'Copy it now - once saved it is not shown again.');?></div>
	<?php
}
else {
	echo KenedoPropertySecret::renderSecretInput($this->propertyName, $this->propertyName, $isNew ? null : $this->getFormState(), $multiline, (bool) $this->getPropertyDefinition('removable', !$this->isRequired()));
}

// `keyCheck`: a button that asks the service whether the key works - the one typed in when there is
// one, the stored one otherwise (renderCheckButton()).
$keyCheck = $this->getPropertyDefinition('keyCheck');
if (is_array($keyCheck)) {
	echo KenedoPropertySecret::renderCheckButton($keyCheck);
}

if ($this->getPropertyDefinition('helpText', '') !== '') {
	?>
	<div class="form-text cb-field-help"><?php echo hsc($this->getPropertyDefinition('helpText'));?></div>
	<?php
}
