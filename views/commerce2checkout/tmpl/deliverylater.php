<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * No delivery method for the address, and the store takes the order all the same (Settings, Shipping: "When no method
 * fits the address" - "Take the order and tell the cost later"): a notice at the section that says so. The order can
 * be placed; it gets no delivery line, the summary says "plus shipping" and the total reads "Total without delivery".
 * The order page, the order e-mail and the back office say the same.
 */
$country = $this->deliveryOffer ? $this->deliveryOffer->context->countryName : '';
?>
<div class="cb-notice cbx-delivery-later" role="status" tabindex="-1" data-cbx-delivery-later>
	<?php echo ConfigboxStorefrontIconHelper::get('info');?>
	<div class="cbx-delivery-later-body">
		<p class="cbx-delivery-later-title"><strong><?php echo hsc(sprintf(KText::_('CBX_DELIVERY_LATER_TITLE', 'We work out the delivery to %s after your order.'), $country));?></strong></p>
		<p class="cb-hint cbx-delivery-later-text"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_EXTRA_NOTE', 'We tell you the delivery cost before we ship, and you can still cancel then.'));?></p>
	</div>
</div>
