<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Order
 *
 * How the order comes: the delivery method the buyer chose in the checkout ($this->delivery, as the order froze it -
 * Rovexo\CbxCore\Sales\Delivery\DeliveryOption), with the carrier, the note for the buyer and its price; for a
 * pick-up the opening note. An order that was taken without a method ($this->deliveryLater - Settings, Shipping:
 * "When no method fits the address") says that the cost follows. Nothing for an order without a delivery.
 *
 * The link "Delivery information" stands here for an order without documents (part 'deliveryinfolink'); with an
 * invoice it stands beside "Invoice (PDF)" (part 'documents').
 */
$delivery = $this->delivery;
if (!$delivery && $this->deliveryLater) { ?>
	<section class="cb-card commerce2-card cbx-order-delivery cbx-order-delivery--later">
		<h2 class="cb-eyebrow commerce2-card-title"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></h2>
		<p class="cbx-order-delivery-method"><strong><?php echo hsc(KText::_('CHECKOUT_DELIVERY_EXTRA', 'plus shipping'));?></strong></p>
		<p class="cb-hint cbx-order-delivery-note"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_EXTRA_NOTE', 'We tell you the delivery cost before we ship, and you can still cancel then.'));?></p>
		<?php if ($this->deliveryInfoPlace === 'delivery') { $this->renderView('deliveryinfolink'); } ?>
	</section>
	<?php
	return;
}
if (!$delivery) {
	return;
}
$gross = $delivery->net + $delivery->tax;
?>
<section class="cb-card commerce2-card cbx-order-delivery">
	<h2 class="cb-eyebrow commerce2-card-title"><?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?></h2>
	<p class="cbx-order-delivery-method"><strong><?php echo hsc($delivery->title);?></strong></p>
	<?php if ($delivery->carrier !== '') { ?>
		<p class="cbx-order-delivery-carrier"><?php echo hsc($delivery->carrier);?></p>
	<?php } ?>
	<?php if ($delivery->isPickup && $delivery->pickupNote !== '') { ?>
		<p class="cb-hint cbx-order-delivery-note"><?php echo hsc($delivery->pickupNote);?></p>
	<?php } elseif ($delivery->note !== '') { ?>
		<p class="cb-hint cbx-order-delivery-note"><?php echo hsc($delivery->note);?></p>
	<?php } ?>
	<p class="cbx-order-delivery-price"><?php echo ($gross == 0.0) ? hsc(KText::_('CBX_DELIVERY_FREE', 'Free')) : cbdocprice($gross, $this->order);?></p>
	<?php if ($this->deliveryInfoPlace === 'delivery') { $this->renderView('deliveryinfolink'); } ?>
</section>
