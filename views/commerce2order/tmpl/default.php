<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Order
 *
 * A Commerce order: straight after the checkout the thank-you head ("we have received your order" - a new
 * order is pending, not confirmed), otherwise "Order <number>" with Back. Then the facts (number, date, who
 * ordered and who approved it, status, payment), the addresses and payment instructions, the lines with their
 * totals - and for an order the host shop placed, its number and its shipping.
 */

/** Render a decoded address snapshot as lines, or that there is none. */
$renderSnapshot = function($snap) {
	if (empty($snap)) { echo KText::_('COMMERCE2_DOCUMENT_NO_ADDRESS', 'No address given'); return; }
	$parts = array();
	foreach (ConfigboxCountryHelper::getAddressNameLines(isset($snap['recipient_name']) ? $snap['recipient_name'] : '', isset($snap['organization']) ? $snap['organization'] : '') as $line) {
		$parts[] = hsc($line);
	}
	foreach (array('line1','line2') as $k) {
		if (!empty($snap[$k])) { $parts[] = hsc($snap[$k]); }
	}
	$cityLine = trim((isset($snap['postal_code']) ? $snap['postal_code'] : '').' '.(isset($snap['city']) ? $snap['city'] : ''));
	if ($cityLine !== '') { $parts[] = hsc($cityLine); }
	$regionLine = ConfigboxCountryHelper::getRegionLine(isset($snap['country_code']) ? $snap['country_code'] : '', isset($snap['subdivision_code']) ? $snap['subdivision_code'] : '');
	if ($regionLine !== '') { $parts[] = hsc($regionLine); }
	// The fields the store added to the address
	foreach (ConfigboxAddressStoreFields::getSnapshotLines($snap) as $line) { $parts[] = hsc($line); }
	echo implode('<br />', $parts);
};
$statusLabel = isset($this->statusLabels[$this->order->status]) ? $this->statusLabels[$this->order->status] : $this->order->status;
// Confirmed and shipped are the order moving on (filled); pending waits (outlined); completed and cancelled are over (quiet)
$statusBadge = in_array($this->order->status, array('confirmed', 'partly_shipped', 'shipped'), true) ? 'cb-badge-strong' : (in_array($this->order->status, array('completed', 'cancelled'), true) ? 'cb-badge-quiet' : '');
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php echo $this->areaMenuHtml;?>

	<div class="commerce2-order-detail">

		<?php if ($this->justPlaced) { ?>
			<div class="commerce2-order-confirmation">
				<span class="commerce2-confirm-check" aria-hidden="true"><?php echo ConfigboxStorefrontIconHelper::get('check');?></span>
				<div class="commerce2-order-confirmation-text">
					<h1 class="commerce2-order-title"><?php echo KText::_('COMMERCE2_STORE_ORDER_RECEIVED', 'Thank you, we have received your order');?></h1>
					<p class="commerce2-order-intro commerce2-order-received"><?php echo hsc($this->receivedText);?></p>
					<?php if ($this->accountNotice !== '') { ?>
						<p class="commerce2-order-intro commerce2-guest-notice"><?php echo hsc($this->accountNotice);?></p>
					<?php } ?>
				</div>
			</div>
		<?php } else { ?>
			<?php // The title, and the page's one Back at the top right. ?>
			<div class="commerce2-order-head">
				<h1 class="page-title commerce2-order-heading"><?php echo hsc($this->getPageTitle());?> <?php echo hsc($this->order->order_number);?></h1>
				<a class="cb-btn cb-btn-outline commerce2-back-link button-commerce2-order-back button-commerce2-order-back-top" href="<?php echo hsc($this->urlBack);?>"><?php echo KText::_('COMMERCE2_STORE_BACK', 'Back');?></a>
			</div>
		<?php } ?>

		<?php echo $this->passwordNoticeHtml;?>

		<section class="cb-card commerce2-order-meta-bar">
			<dl class="cb-facts">
				<div class="cb-fact commerce2-order-meta-item">
					<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_ORDER_NUMBER');?></dt>
					<dd class="commerce2-meta-value"><?php echo hsc($this->order->order_number);?></dd>
				</div>
				<?php if ($this->hostOrderRef !== '') { ?>
					<div class="cb-fact commerce2-order-meta-item commerce2-order-host-number">
						<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?></dt>
						<dd class="commerce2-meta-value"><?php echo hsc($this->hostOrderRef);?></dd>
					</div>
				<?php } ?>
				<div class="cb-fact commerce2-order-meta-item commerce2-order-date">
					<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_ORDER_DATE', 'Order date');?></dt>
					<dd class="commerce2-meta-value"><?php echo hsc(KenedoTimeHelper::getFormatted($this->order->created_at, 'date'));?></dd>
				</div>
				<?php // Who placed it: "You", or the colleague's name - with the assistant when one placed it for them. ?>
				<div class="cb-fact commerce2-order-meta-item commerce2-order-author<?php echo (ConfigboxAgentAccess::getAgentLabel($this->order) !== '') ? ' by-agent' : '';?>">
					<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by');?></dt>
					<dd class="commerce2-meta-value"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($this->order, $this->partyId));?></dd>
				</div>
				<?php if ($this->approvedBy !== '') { ?>
					<div class="cb-fact commerce2-order-meta-item commerce2-order-approved-by">
						<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_PDF_APPROVED_BY', 'Approved by');?></dt>
						<dd class="commerce2-meta-value"><?php echo hsc($this->approvedBy);?></dd>
					</div>
				<?php } ?>
				<?php if (!empty($this->order->cost_center)) { ?>
					<div class="cb-fact commerce2-order-meta-item commerce2-order-cost-center">
						<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER', 'Cost centre');?></dt>
						<dd class="commerce2-meta-value"><?php echo hsc($this->order->cost_center);?></dd>
					</div>
				<?php } ?>
				<?php if (ConfigboxUserHelper::getUserId() && ConfigboxAgentLogHelper::countLedTo('order', (int) $this->order->id, (int) ConfigboxUserHelper::getUserId())) { ?>
					<div class="cb-fact commerce2-order-meta-item commerce2-order-agent-activity">
						<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('AGENT_DOC_AGENT', 'Agent');?></dt>
						<dd class="commerce2-meta-value"><a class="cb-link" href="<?php echo hsc(ConfigboxAgentLogHelper::getAccountLedToLink('order', (int) $this->order->id));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?></a></dd>
					</div>
				<?php } ?>
				<div class="cb-fact commerce2-order-meta-item">
					<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('Status');?></dt>
					<dd class="commerce2-meta-value"><span class="cb-badge <?php echo $statusBadge;?> commerce2-order-status status-<?php echo hsc($this->order->status);?>"><?php echo hsc($statusLabel);?></span></dd>
				</div>
				<div class="cb-fact commerce2-order-meta-item">
					<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_PAYMENT_LABEL_PAID');?></dt>
					<?php if ($this->isPaid) { ?>
						<dd class="commerce2-meta-value"><span class="cb-badge cb-badge-quiet commerce2-order-paid status-paid"><?php echo KText::_('COMMERCE2_PAYMENT_PAID_YES');?></span></dd>
					<?php } else { ?>
						<dd class="commerce2-meta-value"><span class="cb-badge commerce2-order-paid status-unpaid"><?php echo KText::_('COMMERCE2_PAYMENT_PAID_NO');?></span></dd>
					<?php } ?>
				</div>
				<?php if ($this->documents && $this->documents['refundState']->state !== 'none') { ?>
					<div class="cb-fact commerce2-order-meta-item commerce2-order-refund-state">
						<dt class="cb-eyebrow commerce2-meta-label"><?php echo KText::_('COMMERCE2_ORDER_REFUND_LABEL', 'Refund');?></dt>
						<dd class="commerce2-meta-value"><span class="cb-badge cb-badge-strong commerce2-order-refund-badge status-<?php echo hsc($this->documents['refundState']->state);?>"><?php echo ($this->documents['refundState']->state === 'full') ? KText::_('COMMERCE2_ORDER_REFUNDED', 'Refunded') : KText::_('COMMERCE2_ORDER_PARTLY_REFUNDED', 'Refunded in part');?></span></dd>
					</div>
				<?php } ?>
			</dl>
		</section>

		<?php // What the store refunded (ConfigboxOrderRefund) ?>
		<?php if ($this->documents && $this->documents['refunds']) { $this->renderView('refund_notice'); } ?>

		<?php // Where the parcels are (Rovexo\CbxCore\Sales\Shipping\Shipments) ?>
		<?php if ($this->shipments) { $this->renderView('tracking'); } ?>

		<div class="commerce2-card-grid">
			<section class="cb-card commerce2-card">
				<h2 class="cb-eyebrow commerce2-card-title"><?php echo hsc($this->shippingAddressLabel);?></h2>
				<?php if ($this->delivery && $this->delivery->isPickup && $this->delivery->pickupAddress !== '') { ?>
					<?php // A pick-up: where the order is collected (part 'delivery' has the opening note) ?>
					<address class="commerce2-address-block cbx-order-pickup-address"><?php echo hsc($this->delivery->pickupAddress);?></address>
				<?php } else { ?>
					<address class="commerce2-address-block"><?php $renderSnapshot($this->shippingSnapshot); ?></address>
				<?php } ?>
			</section>
			<section class="cb-card commerce2-card">
				<h2 class="cb-eyebrow commerce2-card-title"><?php echo KText::_('COMMERCE2_STORE_BILLING_ADDRESS');?></h2>
				<address class="commerce2-address-block"><?php $renderSnapshot($this->billingSnapshot); ?></address>
			</section>
			<?php // How the order comes: the delivery method chosen in the checkout (nothing for an order without one) ?>
			<?php $this->renderView('delivery'); ?>
			<?php $this->renderView('payment'); ?>
		</div>

		<section class="cb-card commerce2-lines-card">

			<table class="commerce2-lines-table">
				<thead>
					<tr>
						<th scope="col" class="col-item"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
						<th scope="col" class="col-qty"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
						<th scope="col" class="col-num"><?php echo KText::_('COMMERCE2_STORE_LINE_NET');?></th>
						<th scope="col" class="col-num col-tax-rate"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate');?></th>
						<th scope="col" class="col-num"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->lines as $line) {
						$snap = json_decode((string) $line->product_snapshot, true);
						$title = (is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id);
					?>
						<tr class="commerce2-line">
							<td class="col-item">
								<strong class="commerce2-line-title"><?php echo hsc($title);?></strong>
								<?php if (!empty($this->madeToSpecLineIds[(int) $line->id])) { ?>
									<span class="cb-badge commerce2-made-to-spec-badge"><?php echo hsc(KText::_('MADE_TO_SPEC_BADGE', 'Made to your specification'));?></span>
								<?php } ?>
								<?php
								// When it left or leaves: shipped on its day, otherwise the delivery time the checkout said (frozen)
								$deliveryNote = !empty($this->order->shipped_at)
									? sprintf(KText::_('COMMERCE2_ORDER_LINE_SHIPPED_ON', 'Shipped on %s'), KenedoTimeHelper::getFormatted((string) $this->order->shipped_at, 'date'))
									: ((is_array($snap) && !empty($snap['dispatch_time'])) ? sprintf(KText::_('PRICEBAR_DISPATCH_DAYS', 'Ships in %s days'), (int) $snap['dispatch_time']) : '');
								// The delivery line: its carrier and how long it takes in the place of a dispatch note
								if ((int) $line->id === $this->deliveryLineId) {
									$deliveryNote = $this->deliveryFacts;
								}
								if ($deliveryNote !== '') { ?>
									<span class="cb-hint commerce2-line-delivery"><?php echo hsc($deliveryNote);?></span>
								<?php } ?>
								<?php echo ConfigboxSelectionList::renderCode($line->configuration_code);?>
								<?php echo $this->getLineSelectionsHtml($line);?>
							</td>
							<td class="col-qty" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo ConfigboxCurrencyHelper::getFormattedInteger($line->quantity);?></td>
							<td class="col-num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_NET'));?>"><?php echo cbdocprice($line->line_total_net, $this->order);?></td>
							<td class="col-num commerce2-tax-rate" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate'));?>"><?php echo ($line->tax_rate !== null) ? cbtaxrate(round((float) $line->tax_rate, 4)) : '';?></td>
							<td class="col-num commerce2-line-tax" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX'));?>"><?php echo cbdocprice($line->tax_amount, $this->order);?></td>
						</tr>
					<?php } ?>
				</tbody>
				<?php // The totals under the lines, on the right: subtotal and discount where there is one, net, tax per rate,
				// the host shop's shipping, the total ?>
				<tfoot>
					<?php if ((float) $this->order->total_discount != 0.0) { ?>
						<tr class="commerce2-order-subtotal">
							<td colspan="3" class="commerce2-total-spacer"></td>
							<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></th>
							<td class="col-num commerce2-total-value"><?php echo cbdocprice((float) $this->order->total_net + (float) $this->order->total_discount, $this->order);?></td>
						</tr>
						<tr class="commerce2-order-discount">
							<td colspan="3" class="commerce2-total-spacer"></td>
							<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></th>
							<td class="col-num commerce2-total-value commerce2-total-discount">-<?php echo cbdocprice($this->order->total_discount, $this->order);?></td>
						</tr>
					<?php } ?>
					<tr class="commerce2-order-net">
						<td colspan="3" class="commerce2-total-spacer"></td>
						<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
						<td class="col-num commerce2-total-value"><?php echo cbdocprice($this->order->total_net, $this->order);?></td>
					</tr>
					<?php // The tax per frozen rate, the rate next to each amount; a tax-free order keeps its one total row
					if (count($this->taxesByRate) > 0) { ?>
						<?php foreach ($this->taxesByRate as $tax) { ?>
							<tr class="commerce2-order-tax-rate">
								<td colspan="3" class="commerce2-total-spacer"></td>
								<th scope="row" class="commerce2-total-label"><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate'], isset($tax['name']) ? $tax['name'] : ''));?></th>
								<td class="col-num commerce2-total-value commerce2-total-tax"><?php echo cbdocprice($tax['amount'], $this->order);?></td>
							</tr>
						<?php } ?>
					<?php } else { ?>
						<tr class="commerce2-order-tax">
							<td colspan="3" class="commerce2-total-spacer"></td>
							<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?></th>
							<td class="col-num commerce2-total-value commerce2-total-tax"><?php echo cbdocprice($this->order->total_tax, $this->order);?></td>
						</tr>
					<?php } ?>
					<?php // What the host shop adds: its shipping, and the tax on that
					if ($this->hostCharges) { ?>
						<tr class="commerce2-order-host-shipping">
							<td colspan="3" class="commerce2-total-spacer"></td>
							<th scope="row" class="commerce2-total-label"><?php echo hsc($this->hostCharges['shippingTitle'] ?: KText::_('COMMERCE2_STORE_HOST_SHIPPING', 'Shipping'));?></th>
							<td class="col-num commerce2-total-value"><?php echo cbdocprice($this->hostCharges['shippingNet'], $this->order);?></td>
						</tr>
						<?php if ($this->hostCharges['taxOnTop'] != 0.0) { ?>
							<tr class="commerce2-order-host-shipping-tax">
								<td colspan="3" class="commerce2-total-spacer"></td>
								<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_HOST_SHIPPING_TAX', 'Tax on shipping');?></th>
								<td class="col-num commerce2-total-value commerce2-total-tax"><?php echo cbdocprice($this->hostCharges['taxOnTop'], $this->order);?></td>
							</tr>
						<?php } ?>
					<?php } ?>
					<tr class="commerce2-grand cb-summary-total">
						<td colspan="3" class="commerce2-total-spacer"></td>
						<?php // An order whose delivery cost the store tells later: the total says that delivery is not in it, as the checkout did ?>
						<th scope="row" class="commerce2-total-label"><?php echo $this->deliveryLater ? KText::_('CHECKOUT_TOTAL_WITHOUT_DELIVERY', 'Total without delivery') : KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></th>
						<td class="col-num commerce2-total-value"><?php echo cbdocprice($this->hostCharges ? $this->hostCharges['grandTotal'] : $this->order->total_gross, $this->order);?></td>
					</tr>
				</tfoot>
			</table>

		</section>

		<?php // The invoice, its e-invoice and the credit notes (ConfigboxCommerceInvoice, ConfigboxOrderRefund) ?>
		<?php if ($this->documents) { $this->renderView('documents'); } ?>

		<?php $this->renderView('withdrawal'); ?>

		<div class="commerce2-order-actions commerce2-doc-buttons">
			<?php
			// Back leads to where the person came from (their area's list, the overview) or to the
			// list this order is in - the orders of the partner area or of the customer area. Straight after
			// ordering, "Continue shopping" is the way on and comes first; an order looked up later has its
			// Back at the top and only the PDF here (shopping on is not what somebody reading an old order came for).
			if ($this->justPlaced) { ?>
				<a class="cb-btn cb-btn-primary button-commerce2-order-continue" href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('COMMERCE2_STORE_ORDER_CONTINUE_SHOPPING');?></a>
			<?php } ?>
			<a class="cb-btn <?php echo $this->justPlaced ? 'cb-btn-outline' : 'cb-btn-primary';?> button-commerce2-order-pdf" href="<?php echo hsc($this->urlPdf);?>" target="_blank" rel="noopener"><?php echo KText::_('COMMERCE2_STORE_QUOTE_PDF', 'Download as PDF');?></a>
			<?php if ($this->justPlaced) { ?>
				<a class="cb-btn cb-btn-outline commerce2-back-link button-commerce2-order-back" href="<?php echo hsc($this->urlBack);?>"><?php echo KText::_('COMMERCE2_PARTNER_BACK_TO_ORDERS', 'To your orders');?></a>
			<?php } ?>
		</div>

	</div>

</div>
