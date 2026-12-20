<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The fields the billing and the delivery address share, in rows.
 *
 * @see ConfigboxViewCustomerform::renderAddressRows()
 * @var $this ConfigboxViewCustomerform
 */
$section = $this->addressSection;
$data = $this->customerData;
$selectClasses = $this->isStorefront ? 'cb-field' : 'form-select';
// A name and an e-mail only: the e-mail first, so that a known customer gets to the sign-in before they typed the rest
$emailFirst = ($this->asksForAddress() === false);
?>
<?php if ($emailFirst) { ?>
	<div class="customer-form-row">
		<?php
		echo $this->getTextFieldHtml($section.'_email', KText::_('Email'), 'email');
		echo $this->getPhoneFieldHtml($section);
		?>
	</div>
<?php } ?>

<div class="customer-form-row">
	<?php echo $this->getTextFieldHtml($section.'_company_name', KText::_('Company'));?>
</div>

<div class="customer-form-row customer-form-row-name">
	<?php
	$field = $section.'_salutation_id';
	echo $this->getFieldHtml($field, KText::_('Salutation'), ConfigboxUserHelper::getSalutationDropdown($field, $data->$field, $this->getSelectCssClasses(), $this->getFieldAttributes($field)));
	echo $this->getTextFieldHtml($section.'_first_name', KText::_('First name'));
	echo $this->getTextFieldHtml($section.'_last_name', KText::_('Last name'));
	?>
</div>

<div class="customer-form-row">
	<?php echo $this->getTextFieldHtml($section.'_address_line_1', KText::_('Address'));?>
</div>

<div class="customer-form-row">
	<?php echo $this->getTextFieldHtml($section.'_address_line_2', KText::_('Address 2'));?>
</div>

<?php if (!$this->useCityLists) { ?>
	<div class="customer-form-row customer-form-row-city">
		<?php
		echo $this->getTextFieldHtml($section.'_postal_code', KText::_('Postal code'));
		echo $this->getTextFieldHtml($section.'_city', KText::_('City'));
		?>
	</div>
<?php } ?>

<div class="customer-form-row">
	<?php
	$field = $section.'_country_id';
	echo $this->getFieldHtml($field, KText::_('Country'), ConfigboxCountryHelper::createCountrySelect($field, $data->$field, KText::_('Select a country'), $section.'_state_id', $selectClasses, $this->getFieldAttributes($field)));

	$field = $section.'_state_id';
	echo $this->getFieldHtml($field, KText::_('State'), ConfigboxCountryHelper::createStateSelect($field, $data->$field, $data->{$section.'_country_id'}, NULL, $section.'_county_id', $selectClasses, $this->getFieldAttributes($field)));
	?>
</div>

<div class="customer-form-row">
	<?php
	$field = $section.'_county_id';
	echo $this->getFieldHtml($field, KText::_('County'), ConfigboxCountryHelper::createCountySelect($field, $data->$field, $data->{$section.'_state_id'}, KText::_('Select county'), $section.'_city_id', $selectClasses, $this->getFieldAttributes($field)));
	?>
</div>

<?php if ($this->useCityLists) { ?>
	<?php // Cities depend on the county, so here they come after it. The text field gives way to the list where the county has one. ?>
	<div class="customer-form-row customer-form-row-city">
		<?php
		echo $this->getTextFieldHtml($section.'_postal_code', KText::_('Postal code'));
		echo $this->getTextFieldHtml($section.'_city', KText::_('City'));

		$field = $section.'_city_id';
		echo $this->getFieldHtml($field, KText::_('City'), ConfigboxCountryHelper::getCitySelect($field, $data->$field, $data->{$section.'_county_id'}, KText::_('Select city'), $selectClasses, $this->getFieldAttributes($field)));
		?>
	</div>
<?php } ?>

<?php if (!$emailFirst) { ?>
	<div class="customer-form-row">
		<?php
		echo $this->getTextFieldHtml($section.'_email', KText::_('Email'), 'email');
		echo $this->getPhoneFieldHtml($section);
		?>
	</div>
<?php } ?>
