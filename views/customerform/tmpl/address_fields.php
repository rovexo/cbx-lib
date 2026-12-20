<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The billing and the delivery address with what belongs to them. The fields stand in rows of things that go
 * together (first and last name, postal code and city); a row with one shown field gives it the whole width, a
 * phone gets one column. The fields are written by the view (getTextFieldHtml(), getFieldHtml(), getYesNoHtml()),
 * the rows both addresses share are in address_rows.php.
 *
 * @var $this ConfigboxViewCustomerform
 */
$cssClasses = array('customer-form-sections');
if (!$this->customerData->shipping_same_as_billing) {
	$cssClasses[] = 'show-delivery-fields';
}
if (!$this->isStorefront) {
	$cssClasses[] = 'customer-form-plain';
}
?>
<div class="<?php echo implode(' ', $cssClasses);?>">

	<div class="customer-form-section customer-form-section-billing" role="group" aria-labelledby="customer-form-heading-billing">

		<div class="customer-form-section-heading">
			<div class="text-address-heading" id="customer-form-heading-billing"><?php echo $this->asksForAddress() ? KText::_('Billing address') : KText::_('COMMERCE2_GUEST_TITLE', 'Your details');?></div>
		</div>

		<div class="customer-form-fields">

			<?php $this->renderAddressRows('billing'); ?>

			<div class="customer-form-row">
				<?php echo $this->getTextFieldHtml('vat_number', KText::_('VAT number'));?>
			</div>

			<?php $this->renderView('store_fields'); ?>

			<?php
			// Language and time zone come preset (the language browsed in; the browser's zone, else the store's),
			// so on the storefront they are one quiet line with Change - the fields open below it. The back
			// office edits them as fields.
			$prefsFolded = $this->isStorefront && (
				strpos($this->fieldCssClasses['language_tag'], 'unused-field') === false
				|| strpos($this->fieldCssClasses['timezone'], 'unused-field') === false
			);
			?>
			<?php if ($prefsFolded) { ?>
				<div class="cb-customer-prefs">
					<p class="cb-customer-prefs-line">
						<span class="cb-customer-prefs-text" data-text-language="<?php echo hsc(KText::_('CUSTOMER_PREFS_LANGUAGE', 'E-mails in %s'));?>" data-text-timezone="<?php echo hsc(KText::_('CUSTOMER_PREFS_TIMEZONE', 'times in %s'));?>"></span>
						<button type="button" class="cb-link cb-customer-prefs-change" aria-expanded="false" aria-controls="cb-customer-prefs-fields"><?php echo KText::_('Change');?></button>
					</p>
					<div class="cb-customer-prefs-fields" id="cb-customer-prefs-fields" hidden="hidden">
			<?php } ?>

			<div class="customer-form-row">
				<?php echo $this->getFieldHtml('language_tag', KText::_('Preferred language'), $this->languageDropDownHtml);?>
				<?php echo $this->getFieldHtml('timezone', KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'), $this->getTimeZoneSelectHtml());?>
			</div>

			<?php if ($prefsFolded) { ?>
					</div>
				</div>
			<?php } ?>

			<?php
			echo $this->getYesNoHtml('newsletter', KText::_('Newsletter'), $this->customerData->newsletter == 1);

			if ($this->useOptionalRegistration) {
				echo $this->getYesNoHtml('register', KText::_('Set up an account'), true,
					'<a class="cb-popover cb-icon-btn" role="button" tabindex="0" aria-label="'.hsc(KText::_('Details')).'" data-bs-transition="false" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="'.hsc(KText::_('TOOLTIP_TEXT_CUSTOMER_FORM_REGISTER')).'">'.ConfigboxStorefrontIconHelper::get('info').'</a>'
				);
			}
			?>

		</div>

	</div>

	<?php if ($this->allowDeliveryAddress) { ?>
		<div class="customer-form-section customer-form-section-delivery" role="group" aria-labelledby="customer-form-heading-delivery">

			<div class="customer-form-section-heading">
				<div class="text-address-heading" id="customer-form-heading-delivery"><?php echo KText::_('Delivery address');?></div>

				<label class="<?php echo $this->isStorefront ? 'cb-check ' : '';?>different-shipping-address-toggle" for="shipping_same_as_billing">
					<input class="<?php echo $this->isStorefront ? '' : 'form-check-input ';?>trigger-toggle-same-delivery" type="checkbox" value="1" name="shipping_same_as_billing" id="shipping_same_as_billing" aria-controls="customer-form-delivery-fields" aria-expanded="<?php echo $this->customerData->shipping_same_as_billing ? 'false' : 'true';?>"<?php echo $this->customerData->shipping_same_as_billing ? ' checked="checked"' : '';?> />
					<span><?php echo KText::_('Same as billing');?></span>
				</label>
			</div>

			<div class="customer-form-fields" id="customer-form-delivery-fields">
				<?php $this->renderAddressRows('shipping'); ?>
			</div>

		</div>
	<?php } ?>

	<?php // What the server refuses that is about no field on the page ?>
	<p class="cb-error-text customer-form-message" role="alert"></p>

</div>
