<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCheckout
 *
 * The order button. Its label is TEXT_ORDER_BUTTON - a store words it its own way with a language override
 * (customization language_overrides); the packs say "Order and pay" / "Zahlungspflichtig bestellen", which
 * names the duty to pay as German and Austrian law ask of the button that places an order.
 */
?>
<button type="button" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-order trigger-place-order">
	<span class="cb-btn-label-idle"><?php echo KText::_('TEXT_ORDER_BUTTON');?></span>
	<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_CHECKOUT_PLACING', 'Placing your order…'));?>"></span>
</button>
