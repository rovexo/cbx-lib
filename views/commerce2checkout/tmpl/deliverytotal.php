<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The summary's delivery line where the store offers delivery methods in the checkout (it takes the place of the
 * part 'delivery'): "Delivery - € 106.80" with the method's name under it; "Free" for a method without a price;
 * while nothing is chosen what it waits for ("Depends on your address", "Not available"), or "plus shipping" where
 * no method fits and the store tells the cost later. The amount is with VAT,
 * or without for a buyer who sees net prices - as the lines above it.
 */
$offer = $this->deliveryOffer;
if (!$offer) {
	return;
}
$chosen = $offer->chosen;
?>
<div class="commerce2-summary-line commerce2-summary-delivery cbx-summary-delivery" data-cbx-summary-delivery>
	<dt class="commerce2-summary-delivery-label"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></dt>
	<dd class="commerce2-summary-delivery-value" data-cbx-summary-delivery-value><?php echo hsc($chosen ? $this->getDeliveryPriceText($chosen) : $this->getDeliveryTotalText());?></dd>
	<?php if ($chosen) { ?>
		<dd class="cb-hint commerce2-summary-delivery-note"><?php echo hsc($chosen->title);?></dd>
	<?php } elseif ($offer->state === 'later') { ?>
		<?php // No method for the address, and the store takes the order: the cost follows (as "plus shipping" always said) ?>
		<dd class="cb-hint commerce2-summary-delivery-note"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_EXTRA_NOTE', 'We tell you the delivery cost before we ship, and you can still cancel then.'));?></dd>
	<?php } elseif ($offer->state === 'on_request') { ?>
		<?php // A quote request: the delivery is worked out in the quote ?>
		<dd class="cb-hint commerce2-summary-delivery-note"><?php echo hsc(KText::_('CBX_DELIVERY_ON_REQUEST_NOTE', 'We add the delivery for your address to the quote.'));?></dd>
	<?php } ?>
</div>
