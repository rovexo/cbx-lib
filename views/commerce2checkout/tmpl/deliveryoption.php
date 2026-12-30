<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * One delivery method among several ($this->deliveryOption, a Rovexo\CbxCore\Sales\Delivery\DeliveryOption): a radio
 * button with the title, the carrier and how long it takes, the note for the buyer, and the price at the right -
 * with VAT, or without and "plus VAT" beside it for a company; "Free" for none. A chosen pick-up opens the part
 * 'deliverypickup' (where and when to collect). The radio carries data-title, data-pickup and data-pickup-at.
 */
$option = $this->deliveryOption;
$offer = $this->deliveryOffer;
$isChosen = ($offer->chosen && $offer->chosen->key === $option->key);
$facts = $this->getDeliveryFactsText($option);
$priceNote = $this->getDeliveryPriceNote($option);
?>
<label class="cb-option cbx-delivery-option<?php echo $option->isPickup ? ' cbx-delivery-option-pickup' : '';?>">
	<input type="radio" name="delivery_option" value="<?php echo hsc($option->key);?>"<?php echo $isChosen ? ' checked="checked"' : '';?> data-title="<?php echo hsc($option->title);?>" data-pickup="<?php echo $option->isPickup ? 1 : 0;?>" data-pickup-at="<?php echo hsc($option->isPickup ? $option->pickupAddress : '');?>" />
	<span class="cb-option-text">
		<span class="cb-option-title cbx-delivery-title"><?php echo hsc($option->title);?></span>
		<?php if ($facts !== '') { ?>
			<span class="cb-option-hint cbx-delivery-facts"><?php echo hsc($facts);?></span>
		<?php } ?>
		<?php if ($option->note !== '') { ?>
			<span class="cb-option-hint cbx-delivery-note"><?php echo hsc($option->note);?></span>
		<?php } ?>
		<?php if ($option->isPickup && $isChosen) {
			$this->renderView('deliverypickup');
		} ?>
	</span>
	<span class="cb-option-aside cbx-delivery-price">
		<?php echo hsc($this->getDeliveryPriceText($option));?>
		<?php if ($priceNote !== '') { ?>
			<small class="cbx-delivery-price-note"><?php echo hsc($priceNote);?></small>
		<?php } ?>
	</span>
</label>
