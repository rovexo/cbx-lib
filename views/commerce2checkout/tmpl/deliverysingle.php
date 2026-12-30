<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The only delivery method for the address ($this->deliveryOption), or a quote's delivery ("As quoted"): a plain
 * line - there is nothing to choose, so no radio button. The hidden field sends it with the order all the same
 * (the server asks the options again and never trusts it). A pick-up shows the part 'deliverypickup'.
 */
$option = $this->deliveryOption;
if (!$option) {
	return;
}
$facts = $this->getDeliveryFactsText($option);
$priceNote = $this->getDeliveryPriceNote($option);
?>
<div class="cbx-delivery-single">
	<?php if (!$option->asQuoted) { ?>
		<input type="hidden" name="delivery_option" value="<?php echo hsc($option->key);?>" data-title="<?php echo hsc($option->title);?>" data-pickup="<?php echo $option->isPickup ? 1 : 0;?>" data-pickup-at="<?php echo hsc($option->isPickup ? $option->pickupAddress : '');?>" />
	<?php } ?>
	<span class="cbx-delivery-single-icon" aria-hidden="true"><?php echo ConfigboxStorefrontIconHelper::get($option->isPickup ? 'store' : 'truck');?></span>
	<span class="cb-option-text">
		<span class="cb-option-title cbx-delivery-title"><?php echo hsc($option->title);?></span>
		<?php if ($facts !== '') { ?>
			<span class="cb-option-hint cbx-delivery-facts"><?php echo hsc($facts);?></span>
		<?php } ?>
		<?php if ($option->note !== '') { ?>
			<span class="cb-option-hint cbx-delivery-note"><?php echo hsc($option->note);?></span>
		<?php } ?>
		<?php if ($option->isPickup) {
			$this->renderView('deliverypickup');
		} ?>
	</span>
	<span class="cb-option-aside cbx-delivery-price">
		<?php echo hsc($this->getDeliveryPriceText($option));?>
		<?php if ($priceNote !== '') { ?>
			<small class="cbx-delivery-price-note"><?php echo hsc($priceNote);?></small>
		<?php } ?>
	</span>
</div>
