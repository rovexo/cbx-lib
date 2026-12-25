<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The summary's delivery row, among the totals (part 'summary' renders it inside its <dl>): Commerce orders carry no
 * delivery costs of their own, so it says what the store set (setting checkout_delivery_costs,
 * $this->deliveryCostsMode): "Delivery - Included", or "Delivery - plus shipping" with a note that the customer
 * learns the cost before the goods are shipped and the link to the delivery information ($this->urlDeliveryInfo) where the
 * store wrote one. With costs on top the total reads "Total without delivery" (part 'summary').
 */
if ($this->deliveryCostsText === '') {
	return;
}
?>
<div class="commerce2-summary-line commerce2-summary-delivery commerce2-summary-delivery-<?php echo hsc($this->deliveryCostsMode);?>">
	<dt class="commerce2-summary-delivery-label"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></dt>
	<dd class="commerce2-summary-delivery-value"><?php echo hsc($this->deliveryCostsText);?></dd>
	<?php if ($this->deliveryCostsMode === 'extra') { ?>
		<dd class="cb-hint commerce2-summary-delivery-note">
			<?php echo hsc(KText::_('CHECKOUT_DELIVERY_EXTRA_NOTE', 'We tell you the delivery cost before we ship, and you can still cancel then.'));?>
			<?php if ($this->urlDeliveryInfo !== '') { ?>
				<a class="cb-link cb-link-inline commerce2-summary-delivery-link" href="<?php echo hsc($this->urlDeliveryInfo);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('LEGAL_PAGE_DELIVERY', 'Delivery information'));?></a>
			<?php } ?>
		</dd>
	<?php } elseif ($this->urlDeliveryInfo !== '') { ?>
		<dd class="cb-hint commerce2-summary-delivery-note">
			<a class="cb-link cb-link-inline commerce2-summary-delivery-link" href="<?php echo hsc($this->urlDeliveryInfo);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('LEGAL_PAGE_DELIVERY', 'Delivery information'));?></a>
		</dd>
	<?php } ?>
</div>
