<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The method the buyer had chosen is not offered for the address or the cart any more ($this->deliveryOffer->goneTitle):
 * a notice at the section that names it and says how the order goes now - never a silent change of price. It stays
 * until the buyer chooses something or places the order. Where the new address has a method of the same name (another
 * record, another price) the notice names the new price instead.
 */
$offer = $this->deliveryOffer;
if (!$offer || $offer->goneTitle === '') {
	return;
}
$place = ($offer->context->countryName !== '') ? $offer->context->countryName : KText::_('CBX_DELIVERY_THIS_ADDRESS', 'this address');
?>
<div class="cb-notice cbx-delivery-gone" role="status" tabindex="-1" data-cbx-delivery-gone data-gone-key="<?php echo hsc($offer->goneKey);?>" data-gone-title="<?php echo hsc($offer->goneTitle);?>">
	<?php echo ConfigboxStorefrontIconHelper::get('info');?>
	<?php if ($offer->chosen && $offer->chosen->title === $offer->goneTitle) { ?>
		<?php // The method of that name for the new address is another one, at another price ?>
		<span><strong><?php echo hsc(sprintf(KText::_('CBX_DELIVERY_GONE_PRICE', '%1$s costs %2$s for %3$s.'), $offer->chosen->title, $this->getDeliveryPriceText($offer->chosen), $place));?></strong></span>
	<?php } else { ?>
		<span><strong><?php echo hsc(sprintf(KText::_('CBX_DELIVERY_GONE', '%1$s isn\'t offered for %2$s.'), $offer->goneTitle, $place));?></strong>
		<?php if ($offer->chosen) { ?>
			<?php echo hsc(sprintf(KText::_('CBX_DELIVERY_GONE_NOW', 'Your order now goes by %s.'), $offer->chosen->title));?>
		<?php } elseif ($offer->state === 'offered') { ?>
			<?php echo hsc(KText::_('CBX_DELIVERY_GONE_CHOOSE', 'Please choose another delivery method.'));?>
		<?php } ?></span>
	<?php } ?>
</div>
