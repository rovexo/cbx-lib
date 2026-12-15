<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyBackofficeuser
 */
$value = !empty($this->data->{$this->propertyName}) ? (int) $this->data->{$this->propertyName} : 0;

$options = array(0 => $this->getPropertyDefinition('defaultlabel', KText::_('JOIN_NONE_SELECTED')));

// The select renders what was loaded: a stored user the host no longer offers (blocked, or without
// back-office access now) gets an option of its own instead of silently becoming "nobody".
$choices = ConfigboxCommerce2ManagerScope::getBackOfficeUserChoices();

if ($value !== 0 && !isset($choices[$value])) {
	$options[$value] = KText::sprintf('JOIN_STORED_VALUE_NOT_IN_CHOICES', $value);
}

foreach ($choices as $userId => $label) {
	$options[$userId] = $label;
}

echo KenedoHtml::getSelectField($this->propertyName, $options, $value, NULL, false, 'form-select');
