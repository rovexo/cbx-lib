<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The table of orders: the overview's latest and the orders tab's page. Reads $this->orders, $this->orderUrls,
 * $this->orderPdfUrls, $this->hostOrderRefs, $this->hostCharges, $this->orderStatusLabels, $this->partyId,
 * $this->showsNet, $this->listTotalLabel and $this->listShowAuthor.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
?>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-customer-orders-table" data-list="orders">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_PARTNER_ORDER_NUMBER', 'Order no.');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
					<?php if ($this->listShowAuthor) { ?><th><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by');?></th><?php } ?>
					<th class="num"><?php echo hsc($this->listTotalLabel);?></th>
					<?php if ($this->shipmentsByOrder) { ?><th><?php echo KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery');?></th><?php } ?>
					<th><?php echo KText::_('Date');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->orders as $order) { ?>
					<tr class="commerce2-customer-order-row status-<?php echo hsc($order->status);?>" id="commerce2-order-row-<?php echo (int) $order->id;?>" data-order-id="<?php echo (int) $order->id;?>">
						<td>
							<a class="c2p-doc-number" href="<?php echo $this->orderUrls[$order->id];?>"><?php echo hsc($order->order_number);?></a>
							<?php if (isset($this->hostOrderRefs[$order->id])) { ?><div class="c2p-muted c2p-order-host-number"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?>: <?php echo hsc($this->hostOrderRefs[$order->id]);?></div><?php } ?>
							<?php if (!empty($order->customer_reference)) { ?><div class="c2p-muted"><?php echo hsc($order->customer_reference);?></div><?php } ?>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
							<span class="cb-badge <?php echo ConfigboxStorefrontCommerceHelper::getOrderBadgeClass($order->status);?> c2p-badge"><?php echo hsc(isset($this->orderStatusLabels[$order->status]) ? $this->orderStatusLabels[$order->status] : $order->status);?></span>
							<?php if ((int) $order->paid === 1) { ?><span class="cb-badge cb-badge-quiet c2p-badge"><?php echo KText::_('COMMERCE2_PARTNER_PAID', 'Paid');?></span><?php } ?>
						</td>
						<?php if ($this->listShowAuthor) { ?><td data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by'));?>" class="commerce2-customer-order-author<?php echo (ConfigboxAgentAccess::getAgentLabel($order) !== '') ? ' by-agent' : '';?>"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($order, (int) $this->partyId, (string) $order->author_name));?></td><?php } ?>
						<?php // With tax, the total is the one the shop charges; the net total is the goods', so the shop's goes under it. ?>
						<td class="num" data-label="<?php echo hsc($this->listTotalLabel);?>"><?php if ($this->showsNet) { ?>
							<?php echo cbdocprice($order->total_net, $order);?>
							<?php if (isset($this->hostCharges[$order->id])) { ?><div class="c2p-muted c2p-order-host-total"><?php echo hsc(sprintf(KText::_('COMMERCE2_STORE_HOST_TOTAL', '%s with shipping and tax'), cbdocprice($this->hostCharges[$order->id]['grandTotal'], $order)));?></div><?php } ?>
						<?php } else { ?>
							<?php echo cbdocprice(isset($this->hostCharges[$order->id]) ? $this->hostCharges[$order->id]['grandTotal'] : $order->total_gross, $order);?>
						<?php } ?></td>
						<?php // Where its parcels are: only on a page where an order has some
						if ($this->shipmentsByOrder) { ?>
							<td class="c2p-order-delivery" data-label="<?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?>">
								<?php echo \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentListCell::class)->getHtml($this->shipmentsByOrder[$order->id] ?? array(), (string) $order->status);?>
							</td>
						<?php } ?>
						<td data-label="<?php echo hsc(KText::_('Date'));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($order->created_at, 'date'));?></td>
						<td class="c2p-actions">
							<a class="commerce2-customer-order-open" href="<?php echo $this->orderUrls[$order->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
							<a class="c2p-quote-pdf commerce2-customer-order-pdf" href="<?php echo $this->orderPdfUrls[$order->id];?>" target="_blank" rel="noopener">PDF</a>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
