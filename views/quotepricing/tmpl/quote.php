<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuotepricing */

$statuses = ConfigboxCommerceEnums::quoteStatus();
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->staffBar) { $this->staffBar->renderView('bar'); } ?>

	<p class="cb-quote-pricing-back">
		<?php // Opened from the approvals page: the way back there first (ConfigboxApprovals::getBackUrl()). ?>
		<?php if ($this->urlBackToApprovals !== '') { ?>
			<a class="cb-link cb-back-to-approvals" href="<?php echo hsc($this->urlBackToApprovals);?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo KText::_('APPROVALS_BACK_TO', 'Back to approvals');?></a>
		<?php } ?>
		<a class="cb-link cb-quote-pricing-back-list" href="<?php echo hsc($this->urlList);?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo KText::_('QUOTE_PRICING_BACK', 'All quotes');?></a>
	</p>

	<?php if (!$this->allowed || !$this->detail) { ?>
		<section class="cb-card c2p-card cb-quote-pricing-not-allowed">
			<p class="c2p-empty"><?php echo $this->allowed
				? KText::_('QUOTE_PRICING_NOT_YOURS', 'This quote is not there, or not yours to price.')
				: KText::_('QUOTE_PRICING_NOT_ALLOWED', 'This page is for the people who price quotes. Your account may not price quotes.');?></p>
		</section>
	</div>
	<?php return; }

	$d = $this->detail;
	$quote = $d['quote'];
	$projection = $d['projection'];
	$partner = $d['partner'];
	$customer = $d['customer'];
	$currency = (string) $quote->currency;
	$isPartnerQuote = (bool) $partner;
	$waits = ($quote->status === 'requested');
	$pdfBase = ConfigboxQuotePricing::getPageLink((int) $quote->id).'&act=pdf&output_mode=view_only';
	$address = is_array($projection['billingAddress']) ? $projection['billingAddress'] : array();
	$addressLines = array_filter(array(
		isset($address['company']) ? $address['company'] : '',
		trim((isset($address['firstName']) ? $address['firstName'] : (isset($address['first_name']) ? $address['first_name'] : '')).' '.(isset($address['lastName']) ? $address['lastName'] : (isset($address['last_name']) ? $address['last_name'] : ''))),
		isset($address['line1']) ? $address['line1'] : (isset($address['address1']) ? $address['address1'] : ''),
		trim((isset($address['postalCode']) ? $address['postalCode'] : (isset($address['zip']) ? $address['zip'] : '')).' '.(isset($address['city']) ? $address['city'] : '')),
		isset($address['country']) ? (is_array($address['country']) ? (isset($address['country']['name']) ? $address['country']['name'] : '') : $address['country']) : '',
	), function($line) { return is_string($line) && trim($line) !== ''; });
	?>

	<div class="c2p-portal-head cb-quote-pricing-quote-head">
		<h1><?php echo hsc(sprintf(KText::_('QUOTE_PRICING_QUOTE_TITLE', 'Quote %s'), $quote->quote_number));?></h1>
		<?php // Past its validity: the badge says since when (it can only be copied into a new quote now). ?>
		<?php if (Commerce2QuoteService::isExpired($quote) && Commerce2QuoteService::validUntilDate($quote) !== '') { ?>
			<span class="cb-badge cb-badge-quiet c2p-badge cb-quote-pricing-status cb-quote-pricing-expired"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_EXPIRED_ON', 'Expired on %s'), KenedoTimeHelper::getFormattedOnly(Commerce2QuoteService::validUntilDate($quote), 'date')));?></span>
		<?php } else { ?>
			<span class="cb-badge c2p-badge cb-quote-pricing-status"><?php echo hsc(isset($statuses[$quote->status]) ? $statuses[$quote->status] : $quote->status);?></span>
		<?php } ?>
		<span class="cb-badge cb-badge-quiet c2p-badge cb-quote-pricing-kind"><?php echo $isPartnerQuote ? KText::_('COMMERCE2_QUOTE_KIND_PARTNER', 'Sales partner quote') : KText::_('COMMERCE2_QUOTE_KIND_DIRECT', 'Direct customer quote');?></span>
		<span class="cb-badge cb-badge-quiet c2p-badge cb-quote-pricing-mode-badge"><?php echo ($quote->pricing_mode === 'on_request') ? KText::_('QUOTE_PRICING_MANUAL', 'Manual pricing') : KText::_('QUOTE_PRICING_AUTOMATIC', 'Automatic pricing');?></span>
		<?php if ((int) $quote->revision > 1) { ?>
			<span class="cb-badge cb-badge-quiet c2p-badge cb-quote-pricing-revision"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_REVISION_N', 'Revision %s'), (int) $quote->revision));?></span>
		<?php } ?>
		<div class="cb-quote-pricing-head-actions">
			<?php if ($isPartnerQuote) { ?>
				<a class="cb-btn cb-btn-outline cb-quote-pricing-pdf-customer" href="<?php echo hsc(KLink::getRoute($pdfBase.'&copy=customer', false));?>" target="_blank" rel="noopener"><?php echo KText::_('QUOTE_PRICING_PDF_CUSTOMER', 'PDF for the end customer');?></a>
				<a class="cb-btn cb-btn-outline cb-quote-pricing-pdf" href="<?php echo hsc(KLink::getRoute($pdfBase, false));?>" target="_blank" rel="noopener"><?php echo KText::_('QUOTE_PRICING_PDF_PARTNER', 'PDF for the sales partner');?></a>
			<?php } else { ?>
				<a class="cb-btn cb-btn-outline cb-quote-pricing-pdf" href="<?php echo hsc(KLink::getRoute($pdfBase, false));?>" target="_blank" rel="noopener"><?php echo KText::_('COMMERCE2_QUOTE_OPEN_PDF', 'Open PDF');?></a>
			<?php } ?>
			<?php if ($this->urlBackOffice !== '') { ?>
				<a class="cb-btn cb-btn-outline cb-quote-pricing-backoffice" href="<?php echo hsc($this->urlBackOffice);?>" target="_blank" rel="noopener"><?php echo KText::_('QUOTE_PRICING_IN_BACK_OFFICE', 'In the back office');?></a>
			<?php } ?>
		</div>
	</div>

	<div class="c2p-grid cb-quote-pricing-facts">

		<section class="cb-card c2p-card cb-quote-pricing-customer">
			<div class="c2p-card-head"><h2><?php echo KText::_('COMMERCE2_QUOTE_LABEL_CUSTOMER_BLOCK', 'Customer');?></h2></div>
			<dl class="c2p-facts cb-facts-compact">
				<dt><?php echo KText::_('QUOTE_PRICING_FACT_NAME', 'Name');?></dt>
				<dd class="cb-quote-pricing-customer-name"><?php echo hsc($d['customerName']);?><?php echo !empty($quote->customer_undisclosed) ? ' <span class="c2p-muted">('.KText::_('COMMERCE2_QUOTE_CUSTOMER_UNDISCLOSED', 'Not disclosed by the sales partner').')</span>' : '';?></dd>
				<?php if ($customer && $customer->email) { ?><dt><?php echo KText::_('QUOTE_PRICING_FACT_EMAIL', 'E-mail');?></dt><dd><?php echo hsc($customer->email);?></dd><?php } ?>
				<?php if ($customer && $customer->phone) { ?><dt><?php echo KText::_('QUOTE_PRICING_FACT_PHONE', 'Phone');?></dt><dd><?php echo hsc($customer->phone);?></dd><?php } ?>
				<?php if ($customer && $customer->tax_id) { ?><dt><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VAT_ID', 'VAT ID');?></dt><dd><?php echo hsc($customer->tax_id);?></dd><?php } ?>
				<?php if ($addressLines) { ?><dt><?php echo KText::_('QUOTE_PRICING_FACT_ADDRESS', 'Billing address');?></dt><dd><?php echo implode('<br />', array_map('hsc', $addressLines));?></dd><?php } ?>
				<?php if (!empty($quote->customer_reference)) { ?><dt><?php echo KText::_('COMMERCE2_QUOTE_LABEL_REFERENCE', 'Reference');?></dt><dd><?php echo hsc($quote->customer_reference);?></dd><?php } ?>
				<?php if (!empty($quote->cost_center)) { ?><dt><?php echo KText::_('QUOTE_PRICING_FACT_COST_CENTER', 'Cost centre');?></dt><dd><?php echo hsc($quote->cost_center);?></dd><?php } ?>
				<?php if ($projection['raisedBy'] && (int) $quote->author_party_id !== (int) $quote->customer_party_id) { ?><dt><?php echo KText::_('COMMERCE2_DOC_LABEL_AUTHOR', 'Raised by');?></dt><dd><?php echo hsc($projection['raisedBy']['name']);?></dd><?php } ?>
			</dl>
		</section>

		<?php if ($partner) { ?>
			<section class="cb-card c2p-card cb-quote-pricing-partner">
				<div class="c2p-card-head"><h2><?php echo KText::_('QUOTE_PRICING_FACT_PARTNER', 'Sales partner');?></h2></div>
				<dl class="c2p-facts cb-facts-compact">
					<dt><?php echo KText::_('QUOTE_PRICING_FACT_NAME', 'Name');?></dt>
					<dd class="cb-quote-pricing-partner-name"><?php echo hsc($partner->company_name);?><?php echo $partner->partner_code ? ' <span class="c2p-muted">'.hsc($partner->partner_code).'</span>' : '';?></dd>
					<?php if (trim((string) $partner->contact_name) !== '') { ?><dt><?php echo KText::_('QUOTE_PRICING_FACT_CONTACT', 'Contact');?></dt><dd><?php echo hsc($partner->contact_name);?><?php echo $partner->company_email ? '<br />'.hsc($partner->company_email) : '';?><?php echo $partner->company_phone ? '<br />'.hsc($partner->company_phone) : '';?></dd><?php } ?>
					<dt><?php echo KText::_('QUOTE_PRICING_FACT_MANAGER', 'Regional sales manager');?></dt>
					<dd class="cb-quote-pricing-manager"><?php echo ($d['managerName'] !== '') ? hsc($d['managerName']) : '<span class="c2p-muted">'.KText::_('QUOTE_PRICING_NO_MANAGER', 'None').'</span>';?></dd>
					<?php if ($this->partnerGroup !== '') { ?><dt><?php echo KText::_('QUOTE_PRICING_FACT_PRICE_GROUP', 'Pricing group');?></dt><dd><?php echo hsc($this->partnerGroup);?></dd><?php } ?>
					<?php if ($this->earnings && !$waits) { ?>
						<dt><?php echo KText::_('COMMERCE2_PARTNER_EARNS', 'The sales partner earns');?></dt>
						<dd class="cb-quote-pricing-earnings"><?php echo hsc(cbdocprice($this->earnings['total'], (string) $this->earnings['currency']));?>
							<span class="c2p-muted">(<?php echo KText::_('COMMERCE2_LABEL_COMMISSION_TOTAL', 'Commission');?> <?php echo hsc(cbdocprice($this->earnings['commission'], (string) $this->earnings['currency']));?> · <?php echo KText::_('COMMERCE2_LABEL_OVERAGE_SHORT', 'Overage share');?> <?php echo hsc(cbdocprice($this->earnings['overage'], (string) $this->earnings['currency']));?>)</span></dd>
					<?php } else { ?>
						<dt><?php echo KText::_('QUOTE_PRICING_FACT_TERMS', 'Commission / overage');?></dt>
						<dd><?php echo hsc(((string) $partner->override_commission === '1' ? (float) $partner->commission_percent.' %' : KText::_('QUOTE_PRICING_STORE_RATE', 'store rate')).' / '.((string) $partner->override_overage === '1' ? (float) $partner->overage_percent.' %' : KText::_('QUOTE_PRICING_STORE_RATE', 'store rate')));?></dd>
					<?php } ?>
				</dl>
			</section>
		<?php } ?>

		<section class="cb-card c2p-card cb-quote-pricing-dates">
			<div class="c2p-card-head"><h2><?php echo KText::_('QUOTE_PRICING_DATES', 'Dates');?></h2></div>
			<dl class="c2p-facts cb-facts-compact">
				<dt><?php echo KText::_('COMMERCE2_QUOTE_DATE_CREATED', 'Created');?></dt><dd><?php echo hsc($this->when($quote->created_at));?></dd>
				<dt><?php echo KText::_('COMMERCE2_QUOTE_DATE_CHANGED', 'Last changed');?></dt><dd><?php echo hsc($this->when($quote->updated_at));?></dd>
				<?php if ($d['requestedAt']) { ?><dt><?php echo KText::_('APPROVALS_REQUESTED_ON', 'Requested on');?></dt><dd class="cb-quote-pricing-requested-at"><?php echo hsc($this->when($d['requestedAt']));?></dd><?php } ?>
				<?php if ($d['releasedAt']) { ?><dt><?php echo KText::_('COMMERCE2_QUOTE_DATE_RELEASED', 'Prices released');?></dt><dd class="cb-quote-pricing-released-at"><?php echo hsc($this->when($d['releasedAt']));?><?php echo ($d['releasedBy'] !== '') ? ' · <span class="cb-quote-pricing-released-by">'.hsc($d['releasedBy']).'</span>' : '';?></dd><?php } ?>
				<?php if (!empty($quote->valid_until) && substr((string) $quote->valid_until, 0, 4) !== '0000') { ?><dt><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL', 'Valid until');?></dt><dd class="cb-quote-pricing-valid-until"><?php echo hsc(KenedoTimeHelper::getFormattedOnly(substr((string) $quote->valid_until, 0, 10), 'date'));?></dd><?php } ?>
				<?php if (in_array($quote->status, array('declined', 'returned'), true) && $quote->declined_at) { ?>
					<dt><?php echo ($quote->status === 'returned') ? KText::_('COMMERCE2_QUOTE_DATE_RETURNED', 'Returned for changes') : KText::_('COMMERCE2_QUOTE_DATE_DECLINED', 'Declined');?></dt>
					<dd class="cb-quote-pricing-declined-at"><?php echo hsc($this->when($quote->declined_at));?><?php echo ($d['declinedBy'] !== '') ? ' · '.hsc($d['declinedBy']) : '';?></dd>
				<?php } ?>
			</dl>
		</section>
	</div>

	<?php if (!empty($quote->buyer_note)) { ?>
		<section class="cb-card c2p-card cb-quote-pricing-buyer-note">
			<div class="c2p-card-head"><h2><?php echo KText::_('COMMERCE2_QUOTE_LABEL_BUYER_NOTE', 'Note from the buyer');?></h2></div>
			<p><?php echo nl2br(hsc($quote->buyer_note));?></p>
		</section>
	<?php } ?>

	<?php if (!empty($quote->store_message) && in_array($quote->status, array('declined', 'returned'), true)) { ?>
		<section class="cb-card c2p-card cb-quote-pricing-store-message">
			<div class="c2p-card-head"><h2><?php echo KText::_('QUOTE_PRICING_STORE_MESSAGE', 'Your message to the customer');?></h2></div>
			<p><?php echo nl2br(hsc($quote->store_message));?></p>
		</section>
	<?php } ?>

	<section class="cb-card c2p-card cb-quote-pricing-lines">
		<div class="c2p-card-head"><h2><?php echo KText::_('QUOTE_PRICING_LINES', 'What is quoted');?></h2></div>

		<?php
		// One form for the prices: Save prices (any open quote, while the store lets staff set their own
		// prices - ConfigboxLinePrices) and, on a quote that waits for them, Release prices to the customer.
		$editable = $this->maySetPrices;
		$hasForm = ($editable || $this->mayPrice);
		?>
		<?php if ($hasForm) { ?>
			<form method="post" action="<?php echo hsc($this->urlQuote);?>" class="c2p-form cb-quote-pricing-release cb-quote-pricing-prices"<?php echo ConfigboxXhrFormHelper::getFormAttributes('quote-pricing-release');?>>
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<?php } ?>

		<?php // The store's own prices below the list price: allowed, and said wherever the store looks at them.
			$belowList = ConfigboxLinePrices::getBelowListLines((int) $quote->id);
			if ($belowList) { ?>
				<div class="cb-notice cb-quote-pricing-below-list below-list-warning" role="status">
					<div class="fw-semibold"><?php echo KText::_('LINE_PRICES_BELOW_LIST_TITLE', 'Below the list price');?></div>
					<ul class="mb-0">
						<?php foreach (ConfigboxLinePrices::describeBelowList($belowList, (string) $currency) as $sentence) { ?>
							<li><?php echo hsc($sentence);?></li>
						<?php } ?>
					</ul>
				</div>
			<?php } ?>

		<div class="c2p-table-wrap cb-line-cards-wrap">
			<table class="c2p-table cb-quote-pricing-line-table cb-line-cards">
				<thead>
					<tr>
						<th><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
						<th class="num"><?php echo KText::_('LINE_PRICES_LIST_UNIT', 'List price, net');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?> (<?php echo hsc($currency);?>)</th>
						<th class="num"><?php echo KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net');?></th>
						<th class="num"><?php echo KText::_('QUOTE_PRICING_TAX_RATE', 'Tax');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($d['lines'] as $line) {
						$listUnit = Commerce2QuoteService::decimal($line['calculatedUnitNet']); ?>
						<tr class="cb-quote-pricing-line<?php echo $line['own'] ? ' cb-quote-pricing-line-own' : '';?>" data-line-id="<?php echo (int) $line['id'];?>">
							<td>
								<div class="fw-semibold"><?php echo hsc($line['title']);?></div>
								<?php if ($line['code'] !== '') { ?><div class="c2p-muted cb-quote-pricing-code"><?php echo KText::_('QUOTE_PRICING_CODE', 'Configuration code');?>: <?php echo hsc($line['code']);?></div><?php } ?>
								<?php if ($line['selections']) { ?>
									<div class="c2p-muted small cb-quote-pricing-selections">
										<?php foreach ($line['selections'] as $selection) { ?>
											<div><?php echo hsc($selection['question']);?>: <?php echo hsc($selection['answer']);?></div>
										<?php } ?>
									</div>
								<?php } ?>
								<?php if ($line['overrideReason'] !== '' && !in_array($line['overrideReason'], ConfigboxQuotePricing::SILENT_PRICE_REASONS, true)) { ?><div class="c2p-muted small"><?php echo hsc($line['overrideReason']);?></div><?php } ?>
								<?php if ($line['partnerUnitNet'] !== null) { ?><div class="c2p-muted small cb-quote-pricing-partner-price"><?php echo hsc(sprintf(KText::_('LINE_PRICES_PARTNER_CHARGES', 'The sales partner charges its customer %s'), cbdocprice($line['partnerUnitNet'], $currency)));?></div><?php } ?>
							</td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo (int) $line['quantity'];?></td>
							<td class="num cb-quote-pricing-list-unit" data-label="<?php echo hsc(KText::_('LINE_PRICES_LIST_UNIT', 'List price, net'));?>"><?php echo hsc(cbdocprice($line['calculatedUnitNet'], $currency));?></td>
							<td class="num cb-quote-pricing-unit-cell cb-line-cards-input" data-label="<?php echo hsc(KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net').' ('.$currency.')');?>">
								<?php if ($editable || ($this->mayPrice && ConfigboxLinePrices::staffMaySetPrices())) { ?>
									<div class="cb-quote-pricing-unit-wrap">
										<label class="visually-hidden" for="cb-qp-unit-<?php echo (int) $line['id'];?>"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?></label>
										<input type="text" inputmode="decimal" class="cb-field cb-field-price cb-quote-pricing-unit-price" id="cb-qp-unit-<?php echo (int) $line['id'];?>" name="<?php echo hsc(ConfigboxLinePrices::fieldName((int) $line['id']));?>" value="<?php echo hsc(Commerce2QuoteService::decimal($line['unitNet']));?>" data-list-price="<?php echo hsc($listUnit);?>" data-number="1" data-msg-number="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'));?>" data-msg-negative="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.'));?>" />
										<button type="button" class="cb-link cb-quote-pricing-reset"<?php echo $line['own'] ? '' : ' hidden';?>><?php echo KText::_('LINE_PRICES_RESET', 'Back to the list price');?></button>
									</div>
								<?php } else { ?>
									<?php echo hsc(cbdocprice($line['unitNet'], $currency));?>
								<?php } ?>
								<?php if ($line['own']) { ?>
									<div class="c2p-muted small cb-quote-pricing-own"><?php echo hsc($line['belowList'] ? KText::_('LINE_PRICES_OWN_BELOW_LIST', 'Own price, below the list price') : KText::_('LINE_PRICES_OWN', 'Own price'));?><?php echo ($line['ownBy'] !== '') ? ' · '.hsc($line['ownBy']) : '';?></div>
								<?php } ?>
							</td>
							<td class="num cb-quote-pricing-line-total" data-label="<?php echo hsc(KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net'));?>"><?php echo hsc(cbdocprice($line['totalNet'], $currency));?></td>
							<td class="num" data-label="<?php echo hsc(KText::_('QUOTE_PRICING_TAX_RATE', 'Tax'));?>"><?php echo hsc(cbtaxrate($line['taxRate']));?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>

		<?php if (!empty($projection['totals'])) { $totals = $projection['totals']; ?>
			<dl class="c2p-facts cb-quote-pricing-totals">
				<?php if ((float) $totals['discount'] != 0.0) { ?>
					<dt><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></dt><dd class="cb-quote-pricing-subtotal"><?php echo hsc(cbdocprice((float) $totals['net'] + (float) $totals['discount'], $currency));?></dd>
					<dt><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?><?php echo ($quote->discount_pct !== null) ? ' ('.hsc(rtrim(rtrim(Commerce2QuoteService::decimal($quote->discount_pct), '0'), '.')).' %)' : '';?></dt><dd class="cb-quote-pricing-discount">-<?php echo hsc(cbdocprice($totals['discount'], $currency));?></dd>
				<?php } ?>
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt><dd class="cb-quote-pricing-total-net"><?php echo hsc(cbdocprice($totals['net'], $currency));?></dd>
				<?php foreach ((array) $totals['taxes'] as $tax) { ?>
					<dt><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate'], isset($tax['name']) ? $tax['name'] : ''));?></dt><dd class="cb-quote-pricing-tax-rate"><?php echo hsc(cbdocprice($tax['amount'], $currency));?></dd>
				<?php } ?>
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></dt><dd class="cb-quote-pricing-total-gross"><?php echo hsc(cbdocprice($totals['gross'], $currency));?></dd>
				<?php if ($quote->list_total_net !== null && round((float) $quote->list_total_net, 2) != round((float) $totals['net'] + (float) $totals['discount'], 2)) { ?>
					<dt class="c2p-muted"><?php echo KText::_('LINE_PRICES_LIST_TOTAL', 'At list prices, net');?></dt><dd class="c2p-muted cb-quote-pricing-list-total"><?php echo hsc(cbdocprice($quote->list_total_net, $currency));?></dd>
				<?php } ?>
			</dl>
			<?php if ($waits) { ?><p class="c2p-muted small"><?php echo KText::_('QUOTE_PRICING_TOTALS_CALCULATED', 'As calculated - the customer sees no prices until you release them.');?></p><?php } ?>
		<?php } ?>

		<?php if ($hasForm) { ?>
				<div class="c2p-form-actions cb-quote-pricing-release-actions">
					<?php if ($editable) { ?>
						<div class="c2p-field">
							<label for="cb-qp-discount"><?php echo KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote');?> (%)</label>
							<input type="text" inputmode="decimal" class="cb-field cb-quote-pricing-discount-input" id="cb-qp-discount" name="discount_pct" value="<?php echo ($quote->discount_pct !== null) ? hsc(rtrim(rtrim(Commerce2QuoteService::decimal($quote->discount_pct), '0'), '.')) : '';?>" style="max-width: 7rem;" />
						</div>
						<button type="submit" name="act" value="prices" class="cb-btn <?php echo $this->mayPrice ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-quote-pricing-save-prices"><?php echo KText::_('LINE_PRICES_SAVE', 'Save prices');?></button>
					<?php } ?>
					<?php if ($this->mayPrice) { ?>
						<div class="c2p-field">
							<label for="cb-qp-valid-until"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL', 'Valid until');?></label>
							<input type="date" class="cb-field" id="cb-qp-valid-until" name="valid_until" value="<?php echo hsc($this->suggestedValidUntil);?>" />
						</div>
						<button type="submit" name="act" value="release" class="cb-btn cb-btn-primary cb-quote-pricing-release-button"><?php echo KText::_('COMMERCE2_QUOTE_RELEASE_BUTTON', 'Release prices to the customer');?></button>
					<?php } ?>
				</div>
				<p class="c2p-muted small"><?php echo $this->mayPrice
					? KText::_('COMMERCE2_QUOTE_RELEASE_HINT', 'The customer sees no prices until you release them. The prices shown are what the product calculates - change any of them to quote a different price.')
					: KText::_('LINE_PRICES_HINT', 'Change a unit price to quote your own; the list price stays next to it. A discount is a percentage of the lines\' net. The customer sees the new prices as soon as you save them.');?></p>
			</form>
		<?php } elseif ($waits && $this->priceBlocker !== '') { ?>
			<p class="c2p-muted cb-quote-pricing-blocked"><?php echo hsc($this->priceBlocker);?></p>
		<?php } elseif ($this->setPricesBlocker !== '' && in_array($quote->status, ConfigboxLinePrices::OPEN_STATUSES, true)) { ?>
			<p class="c2p-muted small cb-quote-pricing-prices-locked"><?php echo hsc($this->setPricesBlocker);?></p>
		<?php } ?>
	</section>

	<?php if ($this->mayPrice) { ?>
		<section class="cb-card c2p-card cb-quote-pricing-decline">
			<div class="c2p-card-head"><h2><?php echo KText::_('QUOTE_PRICING_DECLINE_TITLE', 'Cannot price it as it is?');?></h2></div>
			<form method="post" action="<?php echo hsc($this->urlQuote);?>" class="c2p-form cb-quote-pricing-decline-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('quote-pricing-decline');?>>
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="act" value="decline" />
				<div class="c2p-field">
					<label for="cb-qp-store-message"><?php echo KText::_('QUOTE_DECLINE_MESSAGE', 'Message to the customer');?> <span class="c2p-required">*</span></label>
					<textarea class="cb-field cb-quote-pricing-store-message-input" id="cb-qp-store-message" name="store_message" rows="3" required="required"></textarea>
					<div class="c2p-field-hint"><?php echo KText::_('QUOTE_DECLINE_MESSAGE_HINT', 'What the problem is. The customer gets it by e-mail and sees it on the quote.');?></div>
				</div>
				<div class="c2p-form-actions">
					<button type="submit" name="outcome" value="returned" class="cb-btn cb-btn-outline cb-quote-pricing-return-button"><?php echo KText::_('QUOTE_DECLINE_RETURN', 'Return for changes');?></button>
					<button type="submit" name="outcome" value="declined" class="cb-btn cb-btn-outline cb-btn-danger cb-quote-pricing-decline-button"><?php echo KText::_('QUOTE_DECLINE_FINAL', 'Decline');?></button>
				</div>
				<p class="c2p-muted small"><?php echo KText::_('QUOTE_DECLINE_HINT', 'The customer gets your message by e-mail and sees it on the quote. Returned, they can amend the quote and ask again; declined is final - they can only copy it into a new request.');?></p>
			</form>
		</section>
	<?php } ?>

	<section class="cb-card c2p-card cb-quote-pricing-internal-note">
		<div class="c2p-card-head"><h2><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></h2></div>
		<form method="post" action="<?php echo hsc($this->urlQuote);?>" class="c2p-form cb-quote-pricing-note-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('quote-pricing-note');?>>
			<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="act" value="note" />
			<label class="visually-hidden" for="cb-qp-internal-note"><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></label>
			<textarea class="cb-field cb-quote-pricing-internal-note-input" id="cb-qp-internal-note" name="internal_note" rows="3"><?php echo hsc($d['internalNote']);?></textarea>
			<div class="c2p-field-hint"><?php echo KText::_('QUOTE_INTERNAL_NOTE_HINT', 'Only your store\'s people see this note - never the customer or the sales partner.');?>
				<?php if ($d['internalNoteAt']) { ?>
					<span class="cb-quote-pricing-note-changed"><?php echo hsc(sprintf(KText::_('QUOTE_INTERNAL_NOTE_CHANGED', 'Last changed %s by %s'), $this->when($d['internalNoteAt']), ($d['internalNoteBy'] !== '') ? $d['internalNoteBy'] : '-'));?></span>
				<?php } ?>
			</div>
			<div class="c2p-form-actions">
				<button type="submit" class="cb-btn cb-btn-outline cb-quote-pricing-note-save"><?php echo KText::_('QUOTE_INTERNAL_NOTE_SAVE', 'Save note');?></button>
			</div>
		</form>
	</section>

	<?php if ($d['revisions']) { ?>
		<section class="cb-card c2p-card cb-quote-pricing-revisions">
			<details>
				<summary><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_EARLIER_REVISIONS', 'Earlier revisions (%s)'), count($d['revisions'])));?></summary>
				<?php foreach ($d['revisions'] as $revision) { ?>
					<div class="cb-quote-pricing-revision-entry">
						<h3><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_REVISION_N', 'Revision %s'), (int) $revision['revision']));?></h3>
						<p class="c2p-muted"><?php echo hsc($this->when($revision['requestedAt']));?><?php echo $revision['declinedAt'] ? ' · '.hsc((isset($statuses[$revision['status']]) ? $statuses[$revision['status']] : $revision['status']).' '.$this->when($revision['declinedAt'])).($revision['declinedBy'] !== '' ? ' · '.hsc($revision['declinedBy']) : '') : '';?></p>
						<?php if ($revision['storeMessage'] !== null) { ?><blockquote><?php echo nl2br(hsc($revision['storeMessage']));?></blockquote><?php } ?>
						<ul>
							<?php foreach ((array) $revision['lines'] as $line) { ?>
								<li><?php echo (int) (isset($line['quantity']) ? $line['quantity'] : 1);?> × <?php echo hsc(isset($line['title']) ? $line['title'] : '');?></li>
							<?php } ?>
						</ul>
					</div>
				<?php } ?>
			</details>
		</section>
	<?php } ?>
</div>
