<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * What the Delivery section holds for the address and the choice as they are ($this->deliveryOffer): rendered in
 * the page and again, alone, with every answer of commerce2checkout::summary(). By state:
 *  - no address yet: part 'deliveryhint' (a quiet line, no error);
 *  - no method for the address: part 'deliverynone' (the order cannot be placed online: a quote request, contact);
 *  - no method for the address, and the store takes the order and tells the cost later: part 'deliverylater';
 *  - one option: part 'deliverysingle' (a plain line, nothing to choose);
 *  - several: one part 'deliveryoption' each, as radio buttons;
 *  - a quote's delivery: part 'deliverysingle', marked "As quoted".
 * Above them the line "To Graz, Austria · your order weighs 68 kg" and, where the method the buyer had chosen is not
 * offered any more, part 'deliverygone'. data-state, data-chosen and data-blocked are what the page's script reads.
 */
$offer = $this->deliveryOffer;
if (!$offer) {
	return;
}
$chosen = $offer->chosen;
$toLine = $this->getDeliveryToLine();
?>
<div class="cbx-delivery-state" data-cbx-delivery-state="<?php echo hsc($offer->state);?>" data-chosen="<?php echo hsc($chosen ? $chosen->key : '');?>" data-blocked="<?php echo ($offer->state === 'none') ? '1' : '0';?>" data-review="<?php echo hsc($this->getDeliveryReviewText());?>" data-pickup-at="<?php echo hsc(($chosen && $chosen->isPickup) ? $chosen->pickupAddress : '');?>">

	<input type="hidden" name="delivery_option_title" value="<?php echo hsc($chosen ? $chosen->title : '');?>" data-cbx-delivery-title>

	<?php if ($toLine !== '') { ?>
		<p class="cb-hint cbx-delivery-to"><?php echo ConfigboxStorefrontIconHelper::get('pin');?><span><?php echo hsc($toLine);?></span></p>
	<?php } ?>

	<?php
	$this->renderView('deliverygone');

	if ($offer->state === 'no_address') {
		$this->renderView('deliveryhint');
	}
	elseif ($offer->state === 'none') {
		$this->renderView('deliverynone');
	}
	elseif ($offer->state === 'later') {
		$this->renderView('deliverylater');
	}
	elseif ($offer->state === 'quoted' || $offer->hasSingleOption()) {
		$this->deliveryOption = $chosen ?: reset($offer->options);
		$this->renderView('deliverysingle');
	}
	else { ?>
		<div class="cb-options cbx-delivery-options" role="radiogroup" aria-label="<?php echo hsc(KText::_('CBX_DELIVERY_METHODS', 'Delivery methods'));?>" aria-describedby="cbx-delivery-message" data-cbx-delivery-options>
			<?php foreach ($offer->options as $option) {
				$this->deliveryOption = $option;
				$this->renderView('deliveryoption');
			} ?>
		</div>
	<?php } ?>
</div>
