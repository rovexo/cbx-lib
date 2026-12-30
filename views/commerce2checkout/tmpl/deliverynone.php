<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * No delivery method for the address: the order cannot be placed online. A notice at the section (no error on top)
 * that says so and what to do next: "Request a quote instead" ($this->urlDeliveryQuote, where this customer may
 * request one) and "Contact us" ($this->urlDeliveryContact). The order button is off meanwhile.
 */
$country = $this->deliveryOffer ? $this->deliveryOffer->context->countryName : '';
?>
<div class="cb-notice cbx-delivery-none" role="status" tabindex="-1" data-cbx-delivery-none>
	<?php echo ConfigboxStorefrontIconHelper::get('info');?>
	<div class="cbx-delivery-none-body">
		<p class="cbx-delivery-none-title"><strong><?php echo hsc(sprintf(KText::_('CBX_DELIVERY_NONE_TITLE', 'We can\'t offer delivery to %s online.'), $country));?></strong></p>
		<p class="cb-hint cbx-delivery-none-text"><?php echo hsc(($this->urlDeliveryQuote !== '')
			? KText::_('CBX_DELIVERY_NONE_TEXT', 'Ask us for a quote and we work out the delivery for you, or choose another delivery address.')
			: KText::_('CBX_DELIVERY_NONE_TEXT_NO_QUOTE', 'Get in touch with us and we work out the delivery for you, or choose another delivery address.'));?></p>
		<?php if ($this->urlDeliveryQuote !== '' || $this->urlDeliveryContact !== '') { ?>
			<div class="cbx-delivery-none-actions">
				<?php if ($this->urlDeliveryQuote !== '') { ?>
					<a class="cb-btn cb-btn-outline cbx-delivery-quote" href="<?php echo hsc($this->urlDeliveryQuote);?>"><?php echo hsc(KText::_('CBX_DELIVERY_REQUEST_QUOTE', 'Request a quote instead'));?></a>
				<?php } ?>
				<?php if ($this->urlDeliveryContact !== '') { ?>
					<a class="cb-link cbx-delivery-contact" href="<?php echo hsc($this->urlDeliveryContact);?>"><?php echo ConfigboxStorefrontIconHelper::get('mail');?><?php echo hsc(KText::_('CBX_DELIVERY_CONTACT', 'Contact us'));?></a>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
</div>
