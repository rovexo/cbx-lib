<?php
defined('CB_VALID_ENTRY') or die();
/**
 * CBX's own short view of a host's order, where the host's page does not show it to this person (a colleague placed
 * it): the parts of an order other extensions of the host rarely change (Customer\AccountOrders\AccountOrderDetail).
 * Reads $this->hostOrderDetail; null where the host could not read it.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
$detail = $this->hostOrderDetail;
?>
<section class="cb-card c2p-card commerce2-host-order-reduced">
	<p class="cb-notice commerce2-host-order-reduced-note"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_REDUCED_NOTE', 'A colleague placed this order, and the shop does not show it to you on its own page. ConfigBox shows its main details here; what other parts of the shop add to an order may be missing.');?></p>
	<?php if ($detail === null) { ?>
		<p class="c2p-empty"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_NO_DETAIL', 'The details of this order cannot be shown.');?></p>
	<?php } else { ?>
		<div class="c2p-table-wrap cb-line-cards-wrap">
			<table class="c2p-table cb-line-cards commerce2-host-order-lines">
				<thead>
					<tr>
						<th><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_PRODUCT', 'Product');?></th>
						<th><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_SKU', 'SKU');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_PRICE', 'Price');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_QTY', 'Qty');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_LINE_TOTAL', 'Total');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($detail->lines as $line) { ?>
						<tr class="commerce2-host-order-line">
							<td>
								<strong><?php echo hsc($line['name']);?></strong>
								<?php if ($line['options']) { ?>
									<dl class="c2p-muted commerce2-host-order-line-options">
										<?php foreach ($line['options'] as $option) { ?><dt><?php echo hsc($option['label']);?></dt><dd><?php echo hsc($option['value']);?></dd><?php } ?>
									</dl>
								<?php } ?>
								<?php if ($line['configurationCode'] !== '') { ?><div class="c2p-muted commerce2-host-order-line-code"><?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_CODE', 'Configuration code: %s'), $line['configurationCode']));?></div><?php } ?>
							</td>
							<td data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_SKU', 'SKU'));?>"><?php echo hsc($line['sku']);?></td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_PRICE', 'Price'));?>"><?php echo hsc($line['priceText']);?></td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_QTY', 'Qty'));?>"><?php echo hsc(rtrim(rtrim(number_format((float) $line['qty'], 2, '.', ''), '0'), '.'));?></td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_LINE_TOTAL', 'Total'));?>"><?php echo hsc($line['totalText']);?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>

		<dl class="c2p-facts commerce2-host-order-totals">
			<?php foreach ($detail->totals as $total) { ?>
				<dt class="commerce2-host-order-total-<?php echo hsc($total['code']);?>"><?php echo hsc($total['label']);?></dt>
				<dd class="commerce2-host-order-total-<?php echo hsc($total['code']);?>"><?php echo hsc($total['amountText']);?></dd>
			<?php } ?>
		</dl>

		<div class="c2p-columns commerce2-host-order-addresses">
			<?php foreach (array(
				array('billing', KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_BILLING', 'Billing address'), $detail->billingAddress, $detail->paymentMethod, KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_PAYMENT', 'Payment')),
				array('shipping', KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_SHIPPING', 'Shipping address'), $detail->shippingAddress, $detail->shippingMethod, KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_SHIPPING_METHOD', 'Shipping method')),
			) as list($kind, $heading, $lines, $method, $methodLabel)) {
				if (!$lines && $method === '') { continue; } ?>
				<div class="commerce2-host-order-address-<?php echo $kind;?>">
					<h3><?php echo hsc($heading);?></h3>
					<?php if ($lines) { ?><address><?php echo implode('<br />', array_map('hsc', $lines));?></address><?php } ?>
					<?php if ($method !== '') { ?><p><span class="c2p-muted"><?php echo hsc($methodLabel);?>:</span> <?php echo hsc($method);?></p><?php } ?>
				</div>
			<?php } ?>
		</div>

		<?php if ($detail->shipments) { ?>
			<h3><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_SHIPMENTS', 'Shipments');?></h3>
			<ul class="commerce2-host-order-shipments">
				<?php foreach ($detail->shipments as $shipment) { ?>
					<li><?php echo hsc($shipment['number']);?> · <?php echo hsc(KenedoTimeHelper::getFormatted($shipment['createdAt'], 'date'));?>
						<?php foreach ($shipment['tracks'] as $track) { ?><span class="c2p-muted"> · <?php echo hsc(trim($track['title'].' '.$track['number']));?></span><?php } ?>
					</li>
				<?php } ?>
			</ul>
		<?php } ?>

		<?php if ($detail->invoices) { ?>
			<h3><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_INVOICES', 'Invoices');?></h3>
			<ul class="commerce2-host-order-invoices">
				<?php foreach ($detail->invoices as $invoice) { ?>
					<li><?php echo hsc($invoice['number']);?> · <?php echo hsc(KenedoTimeHelper::getFormatted($invoice['createdAt'], 'date'));?> · <?php echo hsc($invoice['totalText']);?></li>
				<?php } ?>
			</ul>
		<?php } ?>

		<?php if ($detail->comments) { ?>
			<h3><?php echo KText::_('COMMERCE2_CUSTOMER_HOST_ORDER_COMMENTS', 'Notes on the order');?></h3>
			<ul class="commerce2-host-order-comments">
				<?php foreach ($detail->comments as $comment) { ?>
					<li><span class="c2p-muted"><?php echo hsc(KenedoTimeHelper::getFormatted($comment['createdAt'], 'date'));?></span> <?php echo hsc($comment['text']);?></li>
				<?php } ?>
			</ul>
		<?php } ?>
	<?php } ?>
</section>
