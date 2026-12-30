<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The table of the host's orders (Customer\AccountOrders), where the host lists them in the customer area: the
 * overview's latest and the Orders tab's page. Reads $this->hostOrders, $this->hostOrderUrls, $this->hostOrderPdfUrls,
 * $this->hostOrderQuoteUrls, $this->listShowAuthor and $this->membership.
 *
 * Each row carries data-host-order-ref, for scripts of a store.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
?>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-customer-orders-table commerce2-customer-host-orders-table" data-list="host-orders">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_PARTNER_ORDER_NUMBER', 'Order no.');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
					<?php if ($this->membership) { ?><th><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by');?></th><?php } ?>
					<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></th>
					<th><?php echo KText::_('Date');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->hostOrders as $order) { $ref = $order->hostOrderRef; ?>
					<tr class="commerce2-customer-order-row commerce2-customer-host-order-row status-<?php echo hsc($order->status);?>" id="<?php echo hsc($this::hostOrderRowId($ref));?>" data-host-order-ref="<?php echo hsc($ref);?>">
						<td>
							<a class="c2p-doc-number" href="<?php echo hsc($this->hostOrderUrls[$ref]);?>"><?php echo hsc($ref);?></a>
							<?php if ($order->purchaseOrderNumber !== '') { ?><div class="c2p-muted"><?php echo hsc($order->purchaseOrderNumber);?></div><?php } ?>
							<?php if ($this->hostOrderQuoteUrls[$ref] !== '') { ?>
								<div class="c2p-muted commerce2-host-order-quote"><a class="cb-link" href="<?php echo hsc($this->hostOrderQuoteUrls[$ref]);?>"><?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_FROM_QUOTE', 'From quote %s'), $order->quoteNumber));?></a></div>
							<?php } ?>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
							<span class="cb-badge <?php echo $this::hostOrderBadgeClass($order->status);?> c2p-badge"><?php echo hsc($order->statusLabel !== '' ? $order->statusLabel : $order->status);?></span>
						</td>
						<?php if ($this->membership) { ?><td data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by'));?>" class="commerce2-customer-order-author"><?php echo hsc($order->placedByName);?></td><?php } ?>
						<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_GROSS'));?>"><?php echo hsc($order->grandTotalText);?></td>
						<td data-label="<?php echo hsc(KText::_('Date'));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($order->createdAt, 'date'));?></td>
						<td class="c2p-actions">
							<a class="commerce2-customer-order-open" href="<?php echo hsc($this->hostOrderUrls[$ref]);?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
							<?php if ($this->hostOrderPdfUrls[$ref] !== '') { ?><a class="c2p-quote-pdf commerce2-customer-order-pdf" href="<?php echo hsc($this->hostOrderPdfUrls[$ref]);?>" target="_blank" rel="noopener">PDF</a><?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
