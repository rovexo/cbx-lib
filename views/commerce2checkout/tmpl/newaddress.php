<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * A group's new address ($this->addressGroup: shipping, billing; its fields' prefix $this->newAddressPrefix: ship,
 * bill): behind "Add a new address" next to saved addresses (opening it takes the saved choice away -
 * configbox/commerce2checkout), or the fields straight away for somebody with none saved. The hidden *_address_new
 * says which one the order gets (ConfigboxControllerCommerce2Checkout::getAddressChoice()). Required: what the server
 * asks for; each such field has its message line under it (cb-error-text, filled from data-message-missing). The
 * recipient is one of them where the account has no name, unless a company is given (data-required-unless).
 * Auto-fill: each field's token comes from its definition (ConfigboxModelAddress, the setting `autocomplete`) with the
 * group in front - "shipping address-line1", "billing postal-code" - so the browser keeps the two addresses apart. The
 * countries come from $this->countryList; the store's country, or the visitor's with geolocation on,
 * is chosen to start with ($this->newAddressCountryCode, $this->newAddressSubdivisionCode).
 */
$group = $this->addressGroup;
$prefix = $this->newAddressPrefix;
$hasSaved = !empty($this->addresses);
$needsRecipient = ($this->recipientMessage !== '');
$optional = ' <span class="cb-optional">'.KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional').'</span>';

// What the browser fills in: the field's token (ConfigboxModelAddress, the setting `autocomplete`) in the address's group
$autocomplete = function($field) use ($group) {
	$token = ConfigboxAddressStoreFields::getAutocomplete($field, $group);
	return ($token !== '') ? ' autocomplete="'.hsc($token).'"' : '';
};

$error = function($id) {
	?><p class="cb-error-text commerce2-field-error" id="<?php echo $id;?>_error"></p><?php
};
?>
<input type="hidden" name="<?php echo $group;?>_address_new" value="<?php echo $hasSaved ? 0 : 1;?>" />
<?php if ($hasSaved) { ?>
<details class="commerce2-newaddress" data-address-group="<?php echo $group;?>">
	<summary class="cb-link"><?php echo KText::_('COMMERCE2_CHECKOUT_ADD_NEW_ADDRESS');?></summary>
<?php } else { ?>
<div class="commerce2-newaddress commerce2-newaddress-only" data-address-group="<?php echo $group;?>">
<?php } ?>
	<div class="commerce2-newaddress-fields">
		<div class="commerce2-field-row">
			<div class="commerce2-field">
				<label class="cb-label" for="<?php echo $prefix;?>_recipient_name"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_RECIPIENT').($needsRecipient ? '' : $optional);?></label>
				<input class="cb-field" type="text" id="<?php echo $prefix;?>_recipient_name" name="<?php echo $prefix;?>_recipient_name"<?php echo $autocomplete('recipient_name');?><?php if ($needsRecipient) { ?> data-required="1" data-required-unless="<?php echo $prefix;?>_organization" aria-required="true" aria-describedby="<?php echo $prefix;?>_recipient_name_error" data-message-missing="<?php echo hsc($this->recipientMessage);?>"<?php } ?> />
				<?php if ($needsRecipient) { $error($prefix.'_recipient_name'); } ?>
			</div>
			<div class="commerce2-field">
				<label class="cb-label" for="<?php echo $prefix;?>_organization"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_ORG').$optional;?></label>
				<input class="cb-field" type="text" id="<?php echo $prefix;?>_organization" name="<?php echo $prefix;?>_organization"<?php echo $autocomplete('organization');?> />
			</div>
		</div>
		<div class="commerce2-field">
			<label class="cb-label" for="<?php echo $prefix;?>_line1"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE1');?></label>
			<input class="cb-field" type="text" id="<?php echo $prefix;?>_line1" name="<?php echo $prefix;?>_line1"<?php echo $autocomplete('line1');?> data-required="1" aria-required="true" aria-describedby="<?php echo $prefix;?>_line1_error" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_LINE1_MISSING', 'Enter the street and house number.'));?>" />
			<?php $error($prefix.'_line1'); ?>
		</div>
		<div class="commerce2-field">
			<label class="cb-label" for="<?php echo $prefix;?>_line2"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE2').$optional;?></label>
			<input class="cb-field" type="text" id="<?php echo $prefix;?>_line2" name="<?php echo $prefix;?>_line2"<?php echo $autocomplete('line2');?> />
		</div>
		<div class="commerce2-field-row commerce2-field-row-city">
			<div class="commerce2-field">
				<label class="cb-label" for="<?php echo $prefix;?>_postal_code"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_POSTAL');?></label>
				<input class="cb-field" type="text" id="<?php echo $prefix;?>_postal_code" name="<?php echo $prefix;?>_postal_code"<?php echo $autocomplete('postal_code');?> data-required="1" aria-required="true" aria-describedby="<?php echo $prefix;?>_postal_code_error" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_POSTAL_MISSING', 'Enter the postal code.'));?>" />
				<?php $error($prefix.'_postal_code'); ?>
			</div>
			<div class="commerce2-field">
				<label class="cb-label" for="<?php echo $prefix;?>_city"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_CITY');?></label>
				<input class="cb-field" type="text" id="<?php echo $prefix;?>_city" name="<?php echo $prefix;?>_city"<?php echo $autocomplete('city');?> data-required="1" aria-required="true" aria-describedby="<?php echo $prefix;?>_city_error" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_CITY_MISSING', 'Enter the city.'));?>" />
				<?php $error($prefix.'_city'); ?>
			</div>
		</div>
		<?php // Country and state share a row: the state's place is kept, so its appearing moves nothing ?>
		<div class="commerce2-field-row">
			<div class="commerce2-field">
				<label class="cb-label" for="<?php echo $prefix;?>_country_code"><?php echo KText::_('Country');?></label>
				<select class="cb-field commerce2-country-select" id="<?php echo $prefix;?>_country_code" name="<?php echo $prefix;?>_country_code"<?php echo $autocomplete('country_code');?> data-required="1" aria-required="true" aria-describedby="<?php echo $prefix;?>_country_code_error" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_COUNTRY_MISSING', 'Choose the country.'));?>" aria-controls="<?php echo $prefix;?>_subdivision_code">
					<option value=""><?php echo KText::_('COMMERCE2_CHECKOUT_SELECT_COUNTRY');?></option>
					<?php foreach ($this->countryList as $c) { ?>
						<option value="<?php echo hsc($c['country_2_code']);?>"<?php echo (strtoupper((string) $c['country_2_code']) === $this->newAddressCountryCode) ? ' selected' : '';?>><?php echo hsc($c['country_name']);?></option>
					<?php } ?>
				</select>
				<?php $error($prefix.'_country_code'); ?>
			</div>
			<?php // Only for a country with states (configbox/commerce2checkout fills it from the form's data-subdivisions) ?>
			<div class="commerce2-field commerce2-subdivision-field is-unused" inert="inert">
				<label class="cb-label" for="<?php echo $prefix;?>_subdivision_code"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_STATE', 'State or province').$optional;?></label>
				<select class="cb-field" id="<?php echo $prefix;?>_subdivision_code" name="<?php echo $prefix;?>_subdivision_code"<?php echo $autocomplete('subdivision_code');?> disabled="disabled"<?php echo ($this->newAddressSubdivisionCode !== '') ? ' data-start-value="'.hsc($this->newAddressSubdivisionCode).'"' : '';?>>
					<option value=""><?php echo KText::_('Select a state');?></option>
				</select>
			</div>
		</div>
		<?php // The county, where the store keeps counties for the state chosen (from the form's data-counties): its tax rate can depend on it
		if ($this->counties) { ?>
			<div class="commerce2-field-row commerce2-county-row" hidden="hidden">
				<div class="commerce2-field commerce2-county-field">
					<label class="cb-label" for="<?php echo $prefix;?>_county_id"><?php echo KText::_('County').($this->countyRequired ? '' : $optional);?></label>
					<select class="cb-field" id="<?php echo $prefix;?>_county_id" name="<?php echo $prefix;?>_county_id" disabled="disabled"<?php if ($this->countyRequired) { ?> data-required="1" aria-required="true" aria-describedby="<?php echo $prefix;?>_county_id_error" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.'));?>"<?php } ?>>
						<option value=""><?php echo KText::_('Select county');?></option>
					</select>
					<?php $error($prefix.'_county_id'); ?>
				</div>
			</div>
		<?php } ?>
		<?php // The fields the store added to the address (part commerce2customer/address_store_fields)
		echo ConfigboxAddressStoreFields::renderFields(ConfigboxAddressStoreFields::FORM_CHECKOUT, $prefix.'_');?>
	</div>
<?php if ($hasSaved) { ?>
</details>
<?php } else { ?>
</div>
<?php } ?>
