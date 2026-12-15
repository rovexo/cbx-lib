<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyStateselect
 */
$value = (isset($this->data->{$this->propertyName})) ? $this->data->{$this->propertyName} : NULL;
$countryPropertyName = $this->getPropertyDefinition('countryFieldName', NULL);
$countryId = ($countryPropertyName) ? $this->data->$countryPropertyName : NULL;

if ($this->getPropertyDefinition('countyFieldName', NULL)) {
	$countySelectId = $this->getPropertyDefinition('countyFieldName');
}
elseif (strstr($this->propertyName,'billing')) {
	$countySelectId = 'billing_county_id';
}
else {
	$countySelectId = 'shipping_county_id';
}

echo ConfigboxCountryHelper::createStateSelect($this->propertyName, $value, $countryId, KText::_('Select State'), $countySelectId);
