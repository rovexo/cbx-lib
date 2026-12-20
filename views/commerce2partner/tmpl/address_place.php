<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Postal code, city, country, state, county and city list of a storefront address form - the
 * customer area's address book and the partner area's customer form. The selects are the shop's
 * customer form's own (helpers/country.php), cascading through customerform.js and made searchable
 * by its initAddressSelectsEach: choosing a country loads its states, a state its counties, a county
 * its cities, and a level the store keeps nothing for is not shown.
 *
 * Where the store keeps city lists, postal code and city come after the county (the city can be one
 * of its list); otherwise before the country, as an address is written.
 *
 * Which fields show and which are marked as needed is the store's Customer fields setting ("Account"
 * column, ConfigboxStorefrontCommerceHelper::getAccountFieldModes()). City and country are always
 * there: no address is kept without them.
 *
 * Included by ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields().
 *
 * @var array    $place      As ConfigboxStorefrontCommerceHelper::getAddressFormPlace() answers
 * @var string   $postalCode
 * @var string   $city
 * @var string[] $modes      postal_code, city, country_code, state, county => hidden | optional | required
 */

$required = function($field) use ($modes) { return ($modes[$field] === 'required'); };
$mark = function($field) use ($required) { return $required($field) ? ' <span class="c2p-required" aria-hidden="true">*</span>' : ''; };

$cityRequired = $required('city');
$cityTextRequired = ($cityRequired && !$place['useCityLists']);
$showState = ($modes['state'] !== 'hidden');

ob_start();
?>
<?php if ($modes['postal_code'] !== 'hidden') { ?>
	<div class="c2p-field c2p-col-4 customer-field-address_postal_code<?php echo $required('postal_code') ? ' is-required' : '';?>">
		<label for="commerce2-address-postal-code"><?php echo KText::_('ZIP Code');?><?php echo $mark('postal_code');?></label>
		<input type="text" id="commerce2-address-postal-code" name="address_postal_code" value="<?php echo hsc($postalCode);?>" autocomplete="postal-code"<?php echo $required('postal_code') ? ' required="required"' : '';?> />
	</div>
<?php } ?>
<div class="c2p-field c2p-col-8 customer-field customer-field-address_city<?php echo $cityRequired ? ' is-required' : '';?><?php echo $place['hasCities'] ? ' uses-dropdown-instead' : '';?>">
	<label for="commerce2-address-city"><?php echo KText::_('City');?><?php echo $mark('city');?></label>
	<input type="text" id="commerce2-address-city" name="address_city"<?php echo $cityTextRequired ? ' required="required"' : '';?> value="<?php echo hsc($city);?>" autocomplete="address-level2" />
</div>
<?php if ($place['useCityLists']) { ?>
	<div class="c2p-field c2p-col-8 customer-field customer-field-address_city_id c2p-field-city<?php echo $cityRequired ? ' is-required' : '';?><?php echo $place['hasCities'] ? '' : ' uses-textfield-instead';?>">
		<label for="address_city_id"><?php echo KText::_('City');?><?php echo $mark('city');?></label>
		<?php echo ConfigboxCountryHelper::getCitySelect('address_city_id', $place['cityId'], $place['countyId'], KText::_('Select city'), 'c2p-select');?>
	</div>
<?php }
$postalAndCity = ob_get_clean();

if (!$place['useCityLists']) {
	echo $postalAndCity;
}
?>
<div class="c2p-field c2p-col-4 c2p-field-country<?php echo $required('country_code') ? ' is-required' : '';?>">
	<label for="address_country_id"><?php echo KText::_('Country');?><?php echo $mark('country_code');?></label>
	<?php echo ConfigboxCountryHelper::createCountrySelect('address_country_id', $place['countryId'], KText::_('Select a country'), $showState ? 'address_state_id' : NULL, 'c2p-select', array('data-always-search' => '1'));?>
</div>
<?php if ($showState) {
	// Marked as needed, but not `required` for the browser: a country without states hides the field,
	// and the server only asks for a state where the country has some.?>
	<div class="c2p-field c2p-col-4 c2p-field-state customer-field<?php echo $required('state') ? ' is-required' : '';?><?php echo $place['hasStates'] ? '' : ' has-no-data';?>">
		<label for="address_state_id"><?php echo KText::_('State');?><?php echo $mark('state');?></label>
		<?php echo ConfigboxCountryHelper::createStateSelect('address_state_id', $place['stateId'], $place['countryId'], NULL, $place['showCounty'] ? 'address_county_id' : NULL, 'c2p-select');?>
	</div>
<?php } ?>
<?php if ($place['showCounty']) { ?>
	<div class="c2p-field c2p-col-4 c2p-field-county customer-field<?php echo $required('county') ? ' is-required' : '';?><?php echo $place['hasCounties'] ? '' : ' has-no-data';?>">
		<label for="address_county_id"><?php echo KText::_('County');?><?php echo $mark('county');?></label>
		<?php echo ConfigboxCountryHelper::createCountySelect('address_county_id', $place['countyId'], $place['stateId'], KText::_('Select county'), $place['useCityLists'] ? 'address_city_id' : NULL, 'c2p-select');?>
	</div>
<?php }

if ($place['useCityLists']) {
	echo $postalAndCity;
}
