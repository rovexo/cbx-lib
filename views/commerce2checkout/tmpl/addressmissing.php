<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Below the saved addresses: the store's own required fields that a saved address has no value for yet (it is older
 * than the field), asked for before the order is placed. One block per such address of the list
 * $this->addressesToComplete; only the chosen address's block is shown (configbox/commerce2checkout follows the
 * choice) and only its values are read. They are kept with the address (ConfigboxAddressStoreFields::fillMissing()).
 *
 * Keep: data-address-missing with the address's id, the hidden attribute, and the prefix the fields' names start with.
 */
$isBilling = ($this->addressGroup === 'billing');

foreach ($this->addressesToComplete as $address) {
	$prefix = ConfigboxAddressStoreFields::getMissingPrefix($isBilling ? 'bill' : 'ship', (int) $address->id);
	$html = ConfigboxAddressStoreFields::renderMissingFields(ConfigboxAddressStoreFields::FORM_CHECKOUT, $prefix, (int) $address->id);
	if ($html === '') {
		continue;
	}
	$isChosen = ((int) $address->id === (int) ($isBilling ? $this->selectedBillingId : $this->selectedShippingId))
		&& !($isBilling && (int) $address->id === (int) $this->selectedShippingId);
	?>
	<div class="commerce2-address-missing" data-address-missing="<?php echo (int) $address->id;?>" role="group" aria-labelledby="<?php echo hsc($prefix);?>title"<?php echo $isChosen ? '' : ' hidden="hidden"';?>>
		<p class="cb-label commerce2-address-missing-title" id="<?php echo hsc($prefix);?>title"><?php echo KText::_('COMMERCE2_CHECKOUT_ADDRESS_MISSING', 'Please add this to the address you chose:');?></p>
		<input type="hidden" name="<?php echo hsc($prefix);?>country_code" value="<?php echo hsc($address->country_code);?>" />
		<?php echo $html;?>
	</div>
<?php } ?>
