<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The saved addresses to choose from for the delivery or the invoice ($this->addressGroup: shipping, billing):
 * the buyer's own, then their company's under its own heading. Nothing for a buyer without any. The radios of
 * a group share one name, so one address is chosen across both lists: $this->selectedShippingId or
 * $this->selectedBillingId.
 */
$groups = array(
	KText::_('COMMERCE2_CHECKOUT_USE_SAVED_ADDRESS') => array_filter($this->addresses, function($address) { return !$address->is_company_address; }),
	KText::_('COMMERCE2_CUSTOMER_COMPANY_ADDRESSES_TITLE', 'Your company\'s addresses') => array_filter($this->addresses, function($address) { return $address->is_company_address; }),
);

foreach ($groups as $legend => $addresses) {
	if (!$addresses) {
		continue;
	}
	?>
	<fieldset class="commerce2-address-choice">
		<legend class="cb-label commerce2-field-legend"><?php echo hsc($legend);?></legend>
		<div class="cb-options commerce2-address-cards" data-address-group="<?php echo $this->addressGroup;?>">
			<?php foreach ($addresses as $address) {
				$cityLine = trim($address->postal_code.' '.$address->city);
				$regionLine = ConfigboxCountryHelper::getRegionLine($address->country_code, $address->subdivision_code);
				?>
				<label class="cb-option commerce2-address-card" data-review-text="<?php echo hsc($this->getAddressReviewText($address));?>">
					<input type="radio" name="<?php echo $this->addressGroup;?>_address_id" value="<?php echo (int) $address->id;?>" <?php echo ((int) $address->id === (int) (($this->addressGroup === 'billing') ? $this->selectedBillingId : $this->selectedShippingId)) ? 'checked="checked"' : '';?> />
					<span class="cb-option-text">
						<span class="cb-option-title commerce2-address-card-title"><?php echo hsc($address->label ?: ($address->recipient_name ?: $address->line1));?></span>
						<span class="cb-option-hint commerce2-address-card-lines">
							<?php echo hsc(implode(' · ', array_filter(array(
								implode(' · ', ConfigboxCountryHelper::getAddressNameLines($address->recipient_name, $address->organization)),
								$address->line1.($address->line2 ? ', '.$address->line2 : ''),
								$cityLine.($regionLine !== '' ? ', '.$regionLine : ''),
							))));?>
						</span>
					</span>
				</label>
			<?php } ?>
		</div>
		<?php
		// What the store asks for and an older address does not have yet
		$this->addressesToComplete = $addresses;
		$this->renderView('addressmissing');
		?>
	</fieldset>
<?php } ?>
