<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCustomerform */
?>
<div class="customer-form-sections row<?php echo ($this->customerData->shipping_same_as_billing) ? '':' show-delivery-fields';?>">

	<div class="col-sm-6 customer-form-section customer-form-section-billing">

		<div class="customer-form-section-heading">
			<div class="text-address-heading"><?php echo KText::_('Billing Address');?></div>
		</div>

		<div class="customer-form-fields">

			<div class="<?php echo $this->fieldCssClasses['billing_company_name'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_company_name" name="billing_company_name" autocomplete="billing organization" placeholder="<?php echo KText::_('Company');?>" value="<?php echo hsc($this->customerData->billing_company_name);?>" />
					<label for="billing_company_name"><?php echo KText::_('Company');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_salutation_id'];?>">
				<div class="form-field form-floating">
					<?php echo ConfigboxUserHelper::getSalutationDropdown('billing_salutation_id', $this->customerData->billing_salutation_id, 'chosen-dropdown form-select');?>
					<label for="billing_salutation_id"><?php echo KText::_('Salutation');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_first_name'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_first_name" name="billing_first_name" autocomplete="billing given-name" placeholder="<?php echo KText::_('First Name');?>" value="<?php echo hsc($this->customerData->billing_first_name);?>" />
					<label for="billing_first_name"><?php echo KText::_('First Name');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_last_name'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_last_name" name="billing_last_name" autocomplete="billing family-name" placeholder="<?php echo KText::_('Last Name');?>" value="<?php echo hsc($this->customerData->billing_last_name);?>" />
					<label for="billing_last_name"><?php echo KText::_('Last Name');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_address_line_1'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_address_line_1" name="billing_address_line_1" autocomplete="billing address-line1" placeholder="<?php echo KText::_('Address');?>" value="<?php echo hsc($this->customerData->billing_address_line_1);?>" />
					<label for="billing_address_line_1"><?php echo KText::_('Address');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_address_line_2'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_address_line_2" name="billing_address_line_2" autocomplete="billing address-line2" placeholder="<?php echo KText::_('Address 2');?>" value="<?php echo hsc($this->customerData->billing_address_line_2);?>" />
					<label for="billing_address_line_2"><?php echo KText::_('Address 2');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<?php if ($this->useCityLists == false) { ?>

				<div class="<?php echo $this->fieldCssClasses['billing_postal_code'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="billing_postal_code" name="billing_postal_code" autocomplete="billing postal-code" placeholder="<?php echo KText::_('Postal Code');?>" value="<?php echo hsc($this->customerData->billing_postal_code);?>" />
						<label for="billing_postal_code"><?php echo KText::_('Postal Code');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['billing_city'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="billing_city" name="billing_city" autocomplete="billing address-level2" placeholder="<?php echo KText::_('City');?>" value="<?php echo hsc($this->customerData->billing_city);?>" />
						<label for="billing_city"><?php echo KText::_('City');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

			<?php } ?>

			<div class="<?php echo $this->fieldCssClasses['billing_country_id'];?>">
				<div class="form-field form-floating">
					<?php echo ConfigboxCountryHelper::createCountrySelect('billing_country_id', $this->customerData->billing_country_id, KText::_('Select a country'), 'billing_state_id', 'form-select');?>
					<label for="billing_country_id"><?php echo KText::_('Country');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_state_id'];?>">
				<div class="form-field form-floating">
					<?php echo ConfigboxCountryHelper::createStateSelect('billing_state_id', $this->customerData->billing_state_id, $this->customerData->billing_country_id, NULL, 'billing_county_id', 'form-select');?>
					<label for="billing_state_id"><?php echo KText::_('State');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_county_id'];?>">
				<div class="form-field form-floating">
					<?php echo ConfigboxCountryHelper::createCountySelect('billing_county_id', $this->customerData->billing_county_id, $this->customerData->billing_state_id, KText::_('Select County'), 'billing_city_id', 'form-select');?>
					<label for="billing_county_id"><?php echo KText::_('County');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<?php if ($this->useCityLists == true) { ?>

				<div class="<?php echo $this->fieldCssClasses['billing_postal_code'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="billing_postal_code" name="billing_postal_code" autocomplete="billing postal-code" placeholder="<?php echo KText::_('Postal Code');?>" value="<?php echo hsc($this->customerData->billing_postal_code);?>" />
						<label for="billing_postal_code"><?php echo KText::_('Postal Code');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['billing_city'];?>">
					<div class="form-field form-floating">
						<?php echo ConfigboxCountryHelper::getCityTextInput('billing_city', $this->customerData->billing_city);?>
						<label for="billing_city"><?php echo KText::_('City');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['billing_city_id'];?>">
					<div class="form-field form-floating">
						<?php echo ConfigboxCountryHelper::getCitySelect('billing_city_id', $this->customerData->billing_city_id, $this->customerData->billing_county_id, KText::_('Select City'), 'form-select');?>
						<label for="billing_city_id"><?php echo KText::_('City');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

			<?php } ?>

			<div class="<?php echo $this->fieldCssClasses['billing_email'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_email" name="billing_email" autocomplete="billing email" inputmode="email" placeholder="<?php echo KText::_('Email');?>" value="<?php echo hsc($this->customerData->billing_email);?>" />
					<label for="billing_email"><?php echo KText::_('Email');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['billing_phone'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="billing_phone" name="billing_phone" autocomplete="billing tel" inputmode="tel" placeholder="<?php echo KText::_('Phone');?>" value="<?php echo hsc($this->customerData->billing_phone);?>" />
					<label for="billing_phone"><?php echo KText::_('Phone');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['vat_number'];?>">
				<div class="form-field form-floating">
					<input class="form-control" type="text" id="vat_number" name="vat_number" placeholder="<?php echo KText::_('VAT Number');?>" value="<?php echo hsc($this->customerData->vat_number);?>" />
					<label for="vat_number"><?php echo KText::_('VAT Number');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<div class="<?php echo $this->fieldCssClasses['language_tag'];?>">
				<div class="form-field form-floating">
					<?php echo $this->languageDropDownHtml; ?>
					<label for="language_tag"><?php echo KText::_('Preferred Language');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<?php if (isset($this->fieldCssClasses['timezone'])) { ?>
			<div class="<?php echo $this->fieldCssClasses['timezone'];?>">
				<div class="form-field form-floating">
					<?php
					// Editing an account that exists (in the back office, or a signed-in customer's profile) keeps
					// "Automatic" until somebody picks a zone; a guest or a new account gets the zone preselected.
					if (KenedoPlatform::p()->isAdminArea() || (!empty($this->customerData->id) && empty($this->customerData->is_temporary))) {
						echo ConfigboxTimeZoneHelper::getRecordSelectHtml((string) $this->customerData->timezone, 'timezone', 'timezone', 'form-select chosen-dropdown');
					}
					else {
						echo ConfigboxTimeZoneHelper::getAccountSelectHtml((string) $this->customerData->timezone, 'timezone', 'timezone', 'form-select chosen-dropdown');
					}
					?>
					<label for="timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
					<div class="invalid-feedback"></div>
				</div>
			</div>
			<?php } ?>

			<div class="<?php echo $this->fieldCssClasses['newsletter'];?>">
				<div class="form-field">
					<span class="group-label"><?php echo KText::_('Newsletter');?></span>
					<div class="form-check form-check-inline">
						<input class="form-check-input" type="radio" <?php echo ($this->customerData->newsletter == 1)? 'checked="checked"':'';?> id="newsletter-yes" name="newsletter" value="1" />
						<label class="form-check-label" for="newsletter-yes"><?php echo KText::_('CBYES');?></label>
					</div>
					<div class="form-check form-check-inline">
						<input class="form-check-input" type="radio" <?php echo ($this->customerData->newsletter != 1)? 'checked="checked"':'';?> id="newsletter-no" name="newsletter" value="0" />
						<label class="form-check-label" for="newsletter-no"><?php echo KText::_('CBNO');?></label>
					</div>
					<div class="invalid-feedback"></div>
				</div>
			</div>

			<?php if ($this->useOptionalRegistration) { ?>
				<div class="customer-field customer-field-register">
					<div class="form-field">
						<span class="group-label">
							<?php echo KText::_('Set up an Account');?>
							<a class="fa fa-info-circle cb-popover"
							   aria-label="<?php echo KText::_('Details');?>"
							   role="button"
							   tabindex="0"
                               data-bs-transition="false"
							   data-bs-toggle="popover"
							   data-bs-trigger="focus"
							   data-bs-placement="top"
							   data-bs-html="true"
							   data-bs-content="<?php echo KText::_('TOOLTIP_TEXT_CUSTOMER_FORM_REGISTER');?>"></a>
						</span>
						<div class="form-check form-check-inline">
							<input class="form-check-input" type="radio" checked="checked" id="register-yes" name="register" value="1" />
							<label class="form-check-label" for="register-yes"><?php echo KText::_('CBYES');?></label>
						</div>
						<div class="form-check form-check-inline">
							<input class="form-check-input" type="radio" id="register-no" name="register" value="0" />
							<label class="form-check-label" for="register-no"><?php echo KText::_('CBNO');?></label>
						</div>
						<div class="invalid-feedback"></div>
					</div>
				</div>
			<?php } ?>

		</div> <!-- .customer-form-fields -->

	</div> <!-- .customer-form-section-billing -->

	<?php if ($this->allowDeliveryAddress) { ?>
		<div class="customer-form-section customer-form-section-delivery col-sm-6 ">

			<div class="customer-form-section-heading">
				<div class="text-address-heading"><?php echo KText::_('Delivery Address');?></div>

				<div class="different-shipping-address-toggle form-check">
					<input class="form-check-input trigger-toggle-same-delivery" type="checkbox" value="1" name="shipping_same_as_billing" id="shipping_same_as_billing"<?php echo ($this->customerData->shipping_same_as_billing) ? ' checked="checked"':'';?> />
					<label class="form-check-label" for="shipping_same_as_billing"><?php echo KText::_('Same as billing');?></label>
				</div>

			</div>

			<div class="customer-form-fields">

				<div class="<?php echo $this->fieldCssClasses['shipping_company_name'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_company_name" name="shipping_company_name" autocomplete="shipping organization" placeholder="<?php echo KText::_('Company');?>" value="<?php echo hsc($this->customerData->shipping_company_name);?>" />
						<label for="shipping_company_name"><?php echo KText::_('Company');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_salutation_id'];?>">
					<div class="form-field form-floating">
						<?php echo ConfigboxUserHelper::getSalutationDropdown('shipping_salutation_id',$this->customerData->shipping_salutation_id, 'chosen-dropdown form-select');?>
						<label for="shipping_salutation_id"><?php echo KText::_('Salutation');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_first_name'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_first_name" name="shipping_first_name" autocomplete="shipping given-name" placeholder="<?php echo KText::_('First Name');?>" value="<?php echo hsc($this->customerData->shipping_first_name);?>" />
						<label for="shipping_first_name"><?php echo KText::_('First Name');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_last_name'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_last_name" name="shipping_last_name" autocomplete="shipping family-name" placeholder="<?php echo KText::_('Last Name');?>" value="<?php echo hsc($this->customerData->shipping_last_name);?>" />
						<label for="shipping_last_name"><?php echo KText::_('Last Name');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_address_line_1'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_address_line_1" name="shipping_address_line_1" autocomplete="shipping address-line1" placeholder="<?php echo KText::_('Address');?>" value="<?php echo hsc($this->customerData->shipping_address_line_1);?>" />
						<label for="shipping_address_line_1"><?php echo KText::_('Address');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_address_line_2'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_address_line_2" name="shipping_address_line_2" autocomplete="shipping address-line2" placeholder="<?php echo KText::_('Address 2');?>" value="<?php echo hsc($this->customerData->shipping_address_line_2);?>" />
						<label for="shipping_address_line_2"><?php echo KText::_('Address 2');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<?php if ($this->useCityLists == false) { ?>

					<div class="<?php echo $this->fieldCssClasses['shipping_postal_code'];?>">
						<div class="form-field form-floating">
							<input class="form-control" type="text" id="shipping_postal_code" name="shipping_postal_code" autocomplete="shipping postal-code" placeholder="<?php echo KText::_('Postal Code');?>" value="<?php echo hsc($this->customerData->shipping_postal_code);?>" />
							<label for="shipping_postal_code"><?php echo KText::_('Postal Code');?></label>
							<div class="invalid-feedback"></div>
						</div>
					</div>

					<div class="<?php echo $this->fieldCssClasses['shipping_city'];?>">
						<div class="form-field form-floating">
							<input class="form-control" type="text" id="shipping_city" name="shipping_city" autocomplete="shipping address-level2" placeholder="<?php echo KText::_('City');?>" value="<?php echo hsc($this->customerData->shipping_city);?>" />
							<label for="shipping_city"><?php echo KText::_('City');?></label>
							<div class="invalid-feedback"></div>
						</div>
					</div>

				<?php } ?>

				<div class="<?php echo $this->fieldCssClasses['shipping_country_id'];?>">
					<div class="form-field form-floating">
						<?php echo ConfigboxCountryHelper::createCountrySelect('shipping_country_id', $this->customerData->shipping_country_id, KText::_('Select a country'), 'shipping_state_id', 'form-select');?>
						<label for="shipping_country_id"><?php echo KText::_('Country');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_state_id'];?>">
					<div class="form-field form-floating">
						<?php echo ConfigboxCountryHelper::createStateSelect('shipping_state_id', $this->customerData->shipping_state_id, $this->customerData->shipping_country_id, NULL, 'shipping_county_id', 'form-select');?>
						<label for="shipping_state_id"><?php echo KText::_('State');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_county_id'];?>">
					<div class="form-field form-floating">
						<?php echo ConfigboxCountryHelper::createCountySelect('shipping_county_id', $this->customerData->shipping_county_id, $this->customerData->shipping_state_id, KText::_('Select County'), 'shipping_city_id', 'form-select');?>
						<label for="shipping_county_id"><?php echo KText::_('County');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<?php if ($this->useCityLists == true) { ?>

					<div class="<?php echo $this->fieldCssClasses['shipping_postal_code'];?>">
						<div class="form-field form-floating">
							<input class="form-control" type="text" id="shipping_postal_code" name="shipping_postal_code" autocomplete="shipping postal-code" placeholder="<?php echo KText::_('Postal Code');?>" value="<?php echo hsc($this->customerData->shipping_postal_code);?>" />
							<label for="shipping_postal_code"><?php echo KText::_('Postal Code');?></label>
							<div class="invalid-feedback"></div>
						</div>
					</div>

					<div class="<?php echo $this->fieldCssClasses['shipping_city'];?>">
						<div class="form-field form-floating">
							<?php echo ConfigboxCountryHelper::getCityTextInput('shipping_city', $this->customerData->shipping_city);?>
							<label for="shipping_city"><?php echo KText::_('City');?></label>
							<div class="invalid-feedback"></div>
						</div>
					</div>

					<div class="<?php echo $this->fieldCssClasses['shipping_city_id'];?>">
						<div class="form-field form-floating">
							<?php echo ConfigboxCountryHelper::getCitySelect('shipping_city_id', $this->customerData->shipping_city_id, $this->customerData->shipping_county_id, KText::_('Select City'), 'form-select');?>
							<label for="shipping_city_id"><?php echo KText::_('City');?></label>
							<div class="invalid-feedback"></div>
						</div>
					</div>

				<?php } ?>

				<div class="<?php echo $this->fieldCssClasses['shipping_email'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_email" name="shipping_email" autocomplete="shipping email" inputmode="email" placeholder="<?php echo KText::_('Email');?>" value="<?php echo hsc($this->customerData->shipping_email);?>" />
						<label for="shipping_email"><?php echo KText::_('Email');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

				<div class="<?php echo $this->fieldCssClasses['shipping_phone'];?>">
					<div class="form-field form-floating">
						<input class="form-control" type="text" id="shipping_phone" name="shipping_phone" autocomplete="shipping tel" inputmode="tel" placeholder="<?php echo KText::_('Phone');?>" value="<?php echo hsc($this->customerData->shipping_phone);?>" />
						<label for="shipping_phone"><?php echo KText::_('Phone');?></label>
						<div class="invalid-feedback"></div>
					</div>
				</div>

			</div> <!-- .customer-form-fields -->

		</div> <!-- .customer-form-section-delivery -->
	<?php } ?>

</div> <!-- .customer-form-sections -->
