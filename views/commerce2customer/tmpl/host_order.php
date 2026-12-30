<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One order of the host in the customer area (tab=orders&order_ref=...): its head, with CBX's PDF, messages and the
 * quote it came from, then the host's own page of the order in a frame - whatever the host and its extensions show
 * of an order shows there. Where the host does not show the order to this person (a colleague's), CBX's own short
 * view (host_order_reduced) takes the frame's place.
 *
 * Reads $this->hostOrder, $this->hostOrderFramed, $this->hostOrderDetail, $this->hostOrderPdfUrls,
 * $this->hostOrderCbxUrls, $this->hostOrderQuoteUrls and $this->urlHostOrderList. The frame carries the class
 * commerce2-host-order-frame; configbox/hostorderframe::initEach makes it as tall as its page.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
$order = $this->hostOrder;
$ref = $order->hostOrderRef;
?>
<section class="cb-card c2p-card commerce2-host-order" data-host-order-ref="<?php echo hsc($ref);?>">
	<div class="c2p-card-head commerce2-host-order-head">
		<a class="cb-link commerce2-host-order-back" href="<?php echo hsc($this->urlHostOrderList);?>"><?php echo KText::_('COMMERCE2_CUSTOMER_ALL_ORDERS', 'All orders');?></a>
		<h2><?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_TITLE', 'Order %s'), $ref));?></h2>
		<span class="cb-badge <?php echo $this::hostOrderBadgeClass($order->status);?> c2p-badge"><?php echo hsc($order->statusLabel !== '' ? $order->statusLabel : $order->status);?></span>
	</div>
	<dl class="c2p-facts commerce2-host-order-facts">
		<dt><?php echo KText::_('Date');?></dt>
		<dd><?php echo hsc(KenedoTimeHelper::getFormatted($order->createdAt, 'date'));?></dd>
		<?php if ($order->placedByName !== '') { ?>
			<dt><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by');?></dt>
			<dd class="commerce2-host-order-author"><?php echo hsc($order->placedByName);?></dd>
		<?php } ?>
		<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></dt>
		<dd class="commerce2-host-order-total"><?php echo hsc($order->grandTotalText);?></dd>
		<?php if ($order->purchaseOrderNumber !== '') { ?>
			<dt><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_PO', 'Your order number');?></dt>
			<dd><?php echo hsc($order->purchaseOrderNumber);?></dd>
		<?php } ?>
	</dl>
	<?php if ($this->hostOrderPdfUrls[$ref] !== '' || $this->hostOrderCbxUrls[$ref] !== '' || $this->hostOrderQuoteUrls[$ref] !== '') { ?>
		<div class="c2p-actions commerce2-host-order-links">
			<?php if ($this->hostOrderQuoteUrls[$ref] !== '') { ?><a class="cb-link commerce2-host-order-quote" href="<?php echo hsc($this->hostOrderQuoteUrls[$ref]);?>"><?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_FROM_QUOTE', 'From quote %s'), $order->quoteNumber));?></a><?php } ?>
			<?php if ($this->hostOrderCbxUrls[$ref] !== '') { ?><a class="cb-link commerce2-host-order-messages" href="<?php echo hsc($this->hostOrderCbxUrls[$ref]);?>"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_MESSAGES', 'Messages and documents');?></a><?php } ?>
			<?php if ($this->hostOrderPdfUrls[$ref] !== '') { ?><a class="cb-link c2p-quote-pdf commerce2-host-order-pdf" href="<?php echo hsc($this->hostOrderPdfUrls[$ref]);?>" target="_blank" rel="noopener">PDF</a><?php } ?>
		</div>
	<?php } ?>
</section>

<?php if ($this->hostOrderFramed) { ?>
	<section class="cb-card c2p-card commerce2-host-order-view">
		<iframe class="commerce2-host-order-frame" src="<?php echo hsc($order->viewUrl);?>" title="<?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_TITLE', 'Order %s'), $ref));?>"></iframe>
		<p class="cb-hint commerce2-host-order-open"><a class="cb-link" href="<?php echo hsc($order->viewUrl);?>" target="_blank" rel="noopener"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_OPEN', 'Open the shop\'s page of the order');?></a></p>
	</section>
<?php } else { $this->renderView('host_order_reduced'); } ?>
