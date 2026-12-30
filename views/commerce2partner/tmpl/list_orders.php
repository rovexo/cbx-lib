<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The table of orders of the orders tab. Reads $this->orders, $this->orderUrls, $this->orderStatusLabels,
 * $this->hostOrderRefs, $this->hostCharges, $this->deductionsByOrder, $this->partyId.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>
<div class="c2p-table-wrap cb-line-cards-wrap">
	<table class="c2p-table cb-line-cards commerce2-partner-orders-table" data-list="orders">
		<thead>
			<tr>
				<th><?php echo KText::_('COMMERCE2_PARTNER_ORDER_NUMBER', 'Order no.');?></th>
				<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></th>
				<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
				<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
				<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn');?></th>
				<?php if ($this->shipmentsByOrder) { ?><th><?php echo KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery');?></th><?php } ?>
				<th><?php echo KText::_('Date');?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->orders as $order) { ?>
				<tr class="commerce2-partner-order-row" id="commerce2-order-row-<?php echo (int) $order->id;?>" data-order-id="<?php echo (int) $order->id;?>">
					<td>
						<a class="c2p-doc-number" href="<?php echo $this->orderUrls[$order->id];?>"><?php echo hsc($order->order_number);?></a>
						<?php if (isset($this->hostOrderRefs[$order->id])) { ?><div class="c2p-muted c2p-order-host-number"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?>: <?php echo hsc($this->hostOrderRefs[$order->id]);?></div><?php } ?>
						<?php if (!empty($order->customer_reference)) { ?><div class="c2p-muted"><?php echo hsc($order->customer_reference);?></div><?php } ?>
						<?php if (ConfigboxAgentAccess::getAgentLabel($order) !== '') { ?><div class="c2p-muted c2p-doc-author by-agent"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($order, $this->partyId));?></div><?php } ?>
					</td>
					<td data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer'));?>"><?php echo !empty($order->customer_undisclosed) ? '<span class="c2p-muted">'.KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed').'</span>' : hsc((string) $order->customer_name);?></td>
					<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
						<span class="cb-badge <?php echo ConfigboxStorefrontCommerceHelper::getOrderBadgeClass($order->status);?> c2p-badge"><?php echo hsc(isset($this->orderStatusLabels[$order->status]) ? $this->orderStatusLabels[$order->status] : $order->status);?></span>
						<?php if ((int) $order->paid === 1) { ?><span class="cb-badge cb-badge-quiet c2p-badge"><?php echo KText::_('COMMERCE2_PARTNER_PAID', 'Paid');?></span><?php } ?>
					</td>
					<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo cbdocprice($order->total_net, $order);?><?php if (isset($this->hostCharges[$order->id])) { ?><div class="c2p-muted c2p-order-host-total"><?php echo hsc(sprintf(KText::_('COMMERCE2_STORE_HOST_TOTAL', '%s with shipping and tax'), cbdocprice($this->hostCharges[$order->id]['grandTotal'], $order)));?></div><?php } ?></td>
					<td class="num c2p-order-earnings" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn'));?>"><?php echo ($order->commission_total !== null) ? cbdocprice((float) $order->commission_total + (float) $order->overage_total, $order) : '—';?>
						<?php foreach (($this->deductionsByOrder[$order->id] ?? array()) as $deduction) { ?><div class="c2p-muted c2p-order-deduction"><?php echo hsc(sprintf(KText::_('PARTNER_DEDUCTED_ON', '%1$s on %2$s after a refund'), cbdocprice(-$deduction['total'], $order), KenedoTimeHelper::getFormatted($deduction['date'], 'date')));?></div><?php } ?></td>
					<?php // Where its parcels are: only on a page where an order has some
					if ($this->shipmentsByOrder) { ?>
						<td class="c2p-order-delivery" data-label="<?php echo hsc(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'));?>">
							<?php echo \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentListCell::class)->getHtml($this->shipmentsByOrder[$order->id] ?? array(), (string) $order->status);?>
						</td>
					<?php } ?>
					<td data-label="<?php echo hsc(KText::_('Date'));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($order->created_at, 'date'));?></td>
					<td class="c2p-actions"><a href="<?php echo $this->orderUrls[$order->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
