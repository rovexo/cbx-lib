<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyPhone
 */
$inherited = $this->getInheritedValue();
$attributes = array();

// inheritedValue: an empty field shows what applies instead of it
if (isset($inherited['placeholder']) && (string) $inherited['placeholder'] !== '') {
	$attributes['placeholder'] = $inherited['placeholder'];
}

$countryField = (string) $this->getPropertyDefinition('countryField', '');

echo ConfigboxPhoneHelper::renderField($this->propertyName, isset($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : '', array(
	'class'        => 'cb-phone-admin',
	'autocomplete' => 'off',
	'country'      => $this->getCountryCode($this->data),
	'countryField' => ($countryField === 'store') ? '' : $countryField,
	'attributes'   => $attributes,
));
