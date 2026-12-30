<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Where and when a chosen pick-up is collected ($this->deliveryOption: pickupAddress, pickupNote - the method's
 * fields "Pick-up address" and "Opening note"), with a link to a map.
 */
$option = $this->deliveryOption;
if (!$option || !$option->isPickup || ($option->pickupAddress === '' && $option->pickupNote === '')) {
	return;
}
?>
<span class="cbx-delivery-pickup">
	<span class="cbx-delivery-pickup-title"><?php echo hsc(KText::_('CBX_DELIVERY_PICKUP_HERE', 'Pick up your order here'));?></span>
	<?php if ($option->pickupAddress !== '') { ?>
		<span class="cbx-delivery-pickup-address"><?php echo hsc($option->pickupAddress);?></span>
	<?php } ?>
	<?php if ($option->pickupNote !== '') { ?>
		<span class="cb-option-hint cbx-delivery-pickup-note"><?php echo hsc($option->pickupNote);?></span>
	<?php } ?>
	<?php if ($option->pickupAddress !== '') { ?>
		<a class="cb-link cbx-delivery-pickup-map" href="https://www.openstreetmap.org/search?query=<?php echo hsc(rawurlencode($option->pickupAddress));?>" target="_blank" rel="noopener"><?php echo ConfigboxStorefrontIconHelper::get('pin');?><?php echo hsc(KText::_('CBX_DELIVERY_SHOW_MAP', 'Show on a map'));?></a>
	<?php } ?>
</span>
