<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Order */

/** Render a decoded address snapshot as lines, or a dash when absent. */
$renderSnapshot = function($snap) {
	if (empty($snap)) { echo '—'; return; }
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
	echo implode('<br />', $parts);
};
$statusLabel = isset($this->statusLabels[$this->order->status]) ? $this->statusLabels[$this->order->status] : $this->order->status;
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="commerce2-order-detail">

		<?php if ($this->justPlaced) { ?>
			<div class="commerce2-order-confirmation">
				<span class="commerce2-confirm-check" aria-hidden="true">
					<svg viewBox="0 0 52 52" width="44" height="44" role="img"><circle cx="26" cy="26" r="24" fill="none" class="commerce2-check-ring"/><path fill="none" class="commerce2-check-mark" d="M14 27 l8 8 l16 -18"/></svg>
				</span>
				<h1 class="commerce2-order-title"><?php echo KText::_('COMMERCE2_STORE_ORDER_THANK_YOU');?></h1>
				<p class="commerce2-order-intro"><?php echo KText::_('COMMERCE2_STORE_ORDER_CONFIRMED_INTRO');?></p>
			</div>
		<?php } else { ?>
			<?php // The title, and Back at the top right - the page can be long, the buttons under it far away. ?>
			<div class="commerce2-order-head">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?> <?php echo hsc($this->order->order_number);?></h1>
				<a class="btn btn-outline-secondary button-commerce2-order-back-top" href="<?php echo hsc($this->urlBack);?>"><?php echo KText::_('COMMERCE2_STORE_BACK', 'Back');?></a>
			</div>
		<?php } ?>

		<div class="commerce2-order-meta-bar">
			<div class="commerce2-order-meta-item">
				<span class="commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_ORDER_NUMBER');?></span>
				<span class="commerce2-meta-value"><?php echo hsc($this->order->order_number);?></span>
			</div>
			<?php if ($this->hostOrderRef !== '') { ?>
				<div class="commerce2-order-meta-item commerce2-order-host-number">
					<span class="commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?></span>
					<span class="commerce2-meta-value"><?php echo hsc($this->hostOrderRef);?></span>
				</div>
			<?php } ?>
			<div class="commerce2-order-meta-item commerce2-order-date">
				<span class="commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_ORDER_DATE', 'Order date');?></span>
				<span class="commerce2-meta-value"><?php echo hsc(KenedoTimeHelper::getFormatted($this->order->created_at, 'date'));?></span>
			</div>
			<?php // Who placed it: "You", or the colleague's name - with the assistant when one placed it for them. ?>
			<div class="commerce2-order-meta-item commerce2-order-author<?php echo (ConfigboxAgentAccess::getAgentLabel($this->order) !== '') ? ' by-agent' : '';?>">
				<span class="commerce2-meta-label"><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by');?></span>
				<span class="commerce2-meta-value"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($this->order, $this->partyId));?></span>
			</div>
			<?php if (!empty($this->order->cost_center)) { ?>
				<div class="commerce2-order-meta-item commerce2-order-cost-center">
					<span class="commerce2-meta-label"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER', 'Cost centre');?></span>
					<span class="commerce2-meta-value"><?php echo hsc($this->order->cost_center);?></span>
				</div>
			<?php } ?>
			<?php if (ConfigboxUserHelper::getUserId() && ConfigboxAgentLogHelper::countLedTo('order', (int) $this->order->id, (int) ConfigboxUserHelper::getUserId())) { ?>
				<div class="commerce2-order-meta-item commerce2-order-agent-activity">
					<span class="commerce2-meta-label"><?php echo KText::_('AGENT_DOC_AGENT', 'Agent');?></span>
					<span class="commerce2-meta-value"><a href="<?php echo hsc(ConfigboxAgentLogHelper::getAccountLedToLink('order', (int) $this->order->id));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?></a></span>
				</div>
			<?php } ?>
			<div class="commerce2-order-meta-item">
				<span class="commerce2-meta-label"><?php echo KText::_('Status');?></span>
				<span class="commerce2-meta-value commerce2-order-status status-<?php echo hsc($this->order->status);?>"><?php echo hsc($statusLabel);?></span>
			</div>
			<div class="commerce2-order-meta-item">
				<span class="commerce2-meta-label"><?php echo KText::_('COMMERCE2_PAYMENT_LABEL_PAID');?></span>
				<?php if ($this->isPaid) { ?>
					<span class="commerce2-meta-value commerce2-order-paid status-paid"><?php echo KText::_('COMMERCE2_PAYMENT_PAID_YES');?></span>
				<?php } else { ?>
					<span class="commerce2-meta-value commerce2-order-paid status-unpaid"><?php echo KText::_('COMMERCE2_PAYMENT_PAID_NO');?></span>
				<?php } ?>
			</div>
		</div>

		<?php if ($this->paymentInstructionsHtml) { ?>
			<section class="commerce2-card commerce2-payment-instructions">
				<h3 class="commerce2-card-title"><?php echo KText::_('COMMERCE2_PAYMENT_INSTRUCTIONS_TITLE');?></h3>
				<?php /* Provider-built, already hsc()-escaped inside the provider. */ echo $this->paymentInstructionsHtml; ?>
			</section>
		<?php } ?>

		<div class="commerce2-card-grid">
			<section class="commerce2-card">
				<h3 class="commerce2-card-title"><?php echo KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');?></h3>
				<address class="commerce2-address-block"><?php $renderSnapshot($this->shippingSnapshot); ?></address>
			</section>
			<section class="commerce2-card">
				<h3 class="commerce2-card-title"><?php echo KText::_('COMMERCE2_STORE_BILLING_ADDRESS');?></h3>
				<address class="commerce2-address-block"><?php $renderSnapshot($this->billingSnapshot); ?></address>
			</section>
		</div>

		<section class="commerce2-card commerce2-lines-card">
			<table class="commerce2-lines-table">
				<thead>
					<tr>
						<th class="col-item"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
						<th class="col-qty"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
						<th class="col-num"><?php echo KText::_('COMMERCE2_STORE_LINE_NET');?></th>
						<th class="col-num col-tax-rate"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate');?></th>
						<th class="col-num"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->lines as $line) {
						$snap = json_decode((string) $line->product_snapshot, true);
						$title = (is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id);
					?>
						<tr class="commerce2-line">
							<td class="col-item">
								<strong><?php echo hsc($title);?></strong>
								<?php if (!empty($line->configuration_code) && CbSettings::getInstance()->get('show_configuration_code') == '1') { ?>
									<div class="commerce2-line-code"><?php echo KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code');?>: <?php echo hsc($line->configuration_code);?></div>
								<?php } ?>
								<?php echo ConfigboxSelectionList::renderList(ConfigboxSelectionList::fromLineConfigs(isset($this->configsByLine[$line->id]) ? $this->configsByLine[$line->id] : array()), array('listClass' => 'commerce2-line-config'));?>
							</td>
							<td class="col-qty" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo (int) $line->quantity;?></td>
							<td class="col-num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_NET'));?>"><?php echo cbdocprice($line->line_total_net, $this->order);?></td>
							<td class="col-num commerce2-tax-rate" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate'));?>"><?php echo ($line->tax_rate !== null) ? cbtaxrate(round((float) $line->tax_rate, 2)) : '';?></td>
							<td class="col-num commerce2-line-tax" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX'));?>"><?php echo cbdocprice($line->tax_amount, $this->order);?></td>
						</tr>
					<?php } ?>
				</tbody>
				<tfoot>
					<?php // A discount on the whole order: the lines' sum, the discount, then the net it leaves (taxed per rate below)
					if ((float) $this->order->total_discount != 0.0) { ?>
						<tr class="commerce2-order-subtotal">
							<td colspan="3"></td>
							<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></td>
							<td class="col-num"><?php echo cbdocprice((float) $this->order->total_net + (float) $this->order->total_discount, $this->order);?></td>
						</tr>
						<tr class="commerce2-order-discount">
							<td colspan="3"></td>
							<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></td>
							<td class="col-num commerce2-total-discount">-<?php echo cbdocprice($this->order->total_discount, $this->order);?></td>
						</tr>
					<?php } ?>
					<tr>
						<td colspan="3"></td>
						<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></td>
						<td class="col-num"><?php echo cbdocprice($this->order->total_net, $this->order);?></td>
					</tr>
					<?php // The tax per frozen rate, the rate next to each amount; a tax-free order keeps its one total row
					if (count($this->taxesByRate) > 0) { ?>
						<?php foreach ($this->taxesByRate as $tax) { ?>
							<tr class="commerce2-order-tax-rate">
								<td colspan="3"></td>
								<td class="commerce2-total-label"><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate']));?></td>
								<td class="col-num commerce2-total-tax"><?php echo cbdocprice($tax['amount'], $this->order);?></td>
							</tr>
						<?php } ?>
					<?php } else { ?>
						<tr>
							<td colspan="3"></td>
							<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?></td>
							<td class="col-num commerce2-total-tax"><?php echo cbdocprice($this->order->total_tax, $this->order);?></td>
						</tr>
					<?php } ?>
					<?php // What the host shop adds: its shipping, and the tax on that
					if ($this->hostCharges) { ?>
						<tr class="commerce2-order-host-shipping">
							<td colspan="3"></td>
							<td class="commerce2-total-label"><?php echo hsc($this->hostCharges['shippingTitle'] ?: KText::_('COMMERCE2_STORE_HOST_SHIPPING', 'Shipping'));?></td>
							<td class="col-num"><?php echo cbdocprice($this->hostCharges['shippingNet'], $this->order);?></td>
						</tr>
						<?php if ($this->hostCharges['taxOnTop'] != 0.0) { ?>
							<tr class="commerce2-order-host-shipping-tax">
								<td colspan="3"></td>
								<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_HOST_SHIPPING_TAX', 'Tax on shipping');?></td>
								<td class="col-num commerce2-total-tax"><?php echo cbdocprice($this->hostCharges['taxOnTop'], $this->order);?></td>
							</tr>
						<?php } ?>
					<?php } ?>
					<tr class="commerce2-grand">
						<td colspan="3"></td>
						<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></td>
						<td class="col-num"><strong><?php echo cbdocprice($this->hostCharges ? $this->hostCharges['grandTotal'] : $this->order->total_gross, $this->order);?></strong></td>
					</tr>
				</tfoot>
			</table>
		</section>

		<div class="commerce2-order-actions commerce2-doc-buttons">
			<?php
			// Back leads to where the person came from (their area's list, the overview) or to the
			// list this order is in - the orders of the partner area or of the customer area. Straight after
			// ordering, "Continue shopping" is the way on and comes first; an order looked up later has
			// only Back and its PDF (shopping on is not what somebody reading an old order came for).
			if ($this->justPlaced) { ?>
				<a class="btn btn-primary button-commerce2-order-continue" href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('COMMERCE2_STORE_ORDER_CONTINUE_SHOPPING');?></a>
			<?php } else { ?>
				<a class="btn btn-primary commerce2-back-link button-commerce2-order-back" href="<?php echo hsc($this->urlBack);?>"><?php echo KText::_('COMMERCE2_STORE_BACK', 'Back');?></a>
			<?php } ?>
			<a class="btn btn-outline-secondary button-commerce2-order-pdf" href="<?php echo hsc($this->urlPdf);?>" target="_blank" rel="noopener"><?php echo KText::_('COMMERCE2_STORE_QUOTE_PDF', 'Download as PDF');?></a>
			<?php if ($this->justPlaced) { ?>
				<a class="btn btn-outline-secondary commerce2-back-link button-commerce2-order-back" href="<?php echo hsc($this->urlBack);?>"><?php echo KText::_('COMMERCE2_PARTNER_BACK_TO_ORDERS', 'To your orders');?></a>
			<?php } ?>
		</div>

	</div>

</div>
