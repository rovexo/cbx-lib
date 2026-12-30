<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Quote
 *
 * The page of one Commerce quote, the same for the buyer, a company's approver and a sales partner (what each
 * may see and do is decided in the view). Above: Back, the title and what can be done with the quote (the order
 * it became, PDF, copy). Below that two columns - on a phone one, the side column first:
 *  - the side column says where the quote stands (status, validity, the order, the buyer's reference) and
 *    holds what the reader decides: an approval, and accepting the quote;
 *  - the main column holds the quote itself: what the store says about it, the lines with their totals, a
 *    partner's prices and earnings and its deal, who it is between, the addresses, the buyer's note and
 *    the earlier revisions.
 *
 * The page's script (configbox/commerce2quotepage) sends the forms without leaving the page. After a save it
 * puts the parts marked data-quote-part in place from the page as the server renders it now - figures and
 * texts only, never a field somebody may be typing in. Each field it saves on its own has a
 * .commerce2-save-state next to it for "Saving" / "Saved".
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

// Amend: a quote the store returned for changes.
$renderAmend = function() { ?>
	<form method="post" action="<?php echo hsc($this->urlAmend);?>" class="commerce2-amend-form commerce2-busy-form">
		<?php echo $this->tokenField;?>
		<button type="submit" class="cb-btn cb-btn-primary button-commerce2-amend-quote"><?php echo KText::_('COMMERCE2_QUOTE_AMEND', 'Amend');?></button>
	</form>
<?php };

$saveState = '<span class="commerce2-save-state" aria-live="polite"></span>';
$status = (string) $this->quote->status;
$state = ConfigboxStorefrontCommerceHelper::getQuoteState($this->quote, (int) $this->partyId);
// The deal's state looks the same in the status panel and in the deal's card: open is outlined, closed quiet.
$dealBadge = ($this->deal && $this->deal['status'] !== Commerce2DealService::STATUS_OPEN) ? ' cb-badge-quiet' : '';
$quoteId = (int) $this->quote->id;
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php echo $this->areaMenuHtml;?>

	<div class="commerce2-quote-page">

		<?php
		// Back, the title, then what can be done with the quote - the order it became, its PDF (side by side for
		// a partner: the company's own copy and the customer's), amend it, copy it. On a wide page the buttons
		// stand on the right of Back, over the title; on a phone they follow the title. Each is on the page once:
		// a returned quote's Amend is in the message that asks for it. Under the page there is only Back again.
		?>
		<div class="commerce2-quote-topbar">
			<a class="cb-link commerce2-back-link button-commerce2-quote-back-top" href="<?php echo hsc($this->urlBack);?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo hsc($this->labelBack);?></a>
			<div class="commerce2-quote-head">
				<h1 class="page-title commerce2-quote-title"><?php echo hsc($this->getPageTitle());?> <?php echo hsc($this->quote->quote_number);?></h1>
				<?php // "Quote for a company" / "Quote for a private person · prices include VAT" (ConfigboxBuyerType) - kept when it is accepted ?>
				<?php $buyerTypeLine = ConfigboxBuyerType::getQuoteLine($this->quote); ?>
				<?php if ($buyerTypeLine !== '') { ?>
					<p class="cb-hint commerce2-quote-buyer-type" data-cb-buyer-type-quote="<?php echo hsc($this->quote->buyer_type);?>"><?php echo hsc($buyerTypeLine);?></p>
				<?php } ?>
				<?php if ($this->isPartnerQuote || $this->revision > 1) { ?>
					<div class="commerce2-quote-badges">
						<?php if ($this->isPartnerQuote) { ?>
							<span class="cb-badge cb-badge-quiet commerce2-quote-kind commerce2-quote-kind-partner"><?php echo KText::_('COMMERCE2_QUOTE_KIND_PARTNER', 'Sales partner quote');?></span>
						<?php } ?>
						<?php if ($this->revision > 1) { ?>
							<span class="cb-badge cb-badge-quiet commerce2-quote-revision"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_REVISION_N', 'Revision %s'), $this->revision));?></span>
						<?php } ?>
					</div>
				<?php } ?>
			</div>
			<div class="commerce2-quote-titlebar commerce2-quote-toolbar">
				<?php if ($this->urlOrder !== '') { ?>
					<a class="cb-btn cb-btn-primary button-commerce2-quote-order" href="<?php echo hsc($this->urlOrder);?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_SHOW_ORDER', 'Show the order');?></a>
				<?php } ?>
				<?php if ($this->urlPdf !== '') { ?>
					<a class="cb-btn cb-btn-outline button-commerce2-quote-pdf commerce2-quote-pdf-top" href="<?php echo hsc($this->urlPdf);?>" target="_blank" rel="noopener"><?php echo ($this->urlCustomerPdf !== '') ? KText::_('COMMERCE2_PARTNER_PDF_FOR_ME', 'PDF for me') : KText::_('COMMERCE2_STORE_QUOTE_PDF', 'Download as PDF');?></a>
				<?php } ?>
				<?php if ($this->urlCustomerPdf !== '') { ?>
					<a class="cb-btn cb-btn-outline button-commerce2-customer-pdf commerce2-quote-pdf-top" href="<?php echo hsc($this->urlCustomerPdf);?>" target="_blank" rel="noopener"><?php echo KText::_('COMMERCE2_PARTNER_PDF_FOR_CUSTOMER', 'PDF for customer');?></a>
				<?php } ?>
				<?php if ($this->canAmend && $this->storeMessage === '') { $renderAmend(); } ?>
				<?php // Copy: any quote with lines. ?>
				<?php if ($this->canCopy) { ?>
					<form method="post" action="<?php echo hsc($this->urlCopy);?>" class="commerce2-copy-form commerce2-busy-form">
						<?php echo $this->tokenField;?>
						<button type="submit" class="cb-btn <?php echo $this->isExpired ? 'cb-btn-primary' : 'cb-btn-outline';?> button-commerce2-copy-quote"><?php echo KText::_('COMMERCE2_QUOTE_COPY', 'Copy into a new quote');?></button>
					</form>
				<?php } ?>
			</div>
		</div>

		<?php if ($this->accountNotice !== '') { ?>
			<p class="cb-notice commerce2-quote-notice commerce2-guest-notice" role="status"><?php echo ConfigboxStorefrontIconHelper::get('check');?><span><?php echo hsc($this->accountNotice);?></span></p>
		<?php } ?>
		<?php echo $this->passwordNoticeHtml;?>
		<?php if ($this->notice !== '') { ?>
			<p class="cb-notice commerce2-quote-notice" role="status"><?php echo ConfigboxStorefrontIconHelper::get('check');?><span><?php echo hsc($this->notice);?></span></p>
		<?php } ?>

		<div class="commerce2-quote-layout">

			<?php
			// Where the quote stands: the status, how long it is valid (or since when it is not), a partner's
			// deal, the order it became, who made it, the buyer's reference - and that a quote binds nobody yet.
			?>
			<section class="cb-card commerce2-quote-status-panel commerce2-quote-meta status-<?php echo hsc($status);?>" data-quote-part="meta">
				<dl class="commerce2-quote-status-facts">
					<div class="cb-fact commerce2-quote-status-cell">
						<dt class="cb-eyebrow"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_STATUS', 'Status');?></dt>
						<dd class="commerce2-quote-status-badges">
							<span class="cb-badge <?php echo $state['badge'];?> commerce2-quote-status status-<?php echo hsc($status);?>"><?php echo hsc($state['label']);?></span>
							<?php if (ConfigboxStorefrontCommerceHelper::waitsForApproval($this->quote)) { ?>
								<span class="cb-badge commerce2-quote-waits-for-approval"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_APPROVAL', 'Waits for approval');?></span>
							<?php } ?>
						</dd>
					</div>
					<?php if ($this->validUntil !== '' && $status !== 'converted') { ?>
						<div class="cb-fact commerce2-quote-status-cell commerce2-quote-validity">
							<dt class="cb-eyebrow"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></dt>
							<?php if ($this->isExpired) { ?>
								<dd class="commerce2-quote-valid commerce2-quote-expired-badge"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_EXPIRED_ON', 'Expired on %s'), $this->validUntil));?></dd>
							<?php } else { ?>
								<dd class="commerce2-quote-valid"><span class="commerce2-quote-valid-date"><?php echo hsc($this->validUntil);?></span><?php if ($this->validityLeft !== '') { ?> <span class="commerce2-quote-valid-left"><?php echo hsc($this->validityLeft);?></span><?php } ?></dd>
							<?php } ?>
						</div>
					<?php } ?>
					<?php if ($this->deal) { ?>
						<div class="cb-fact commerce2-quote-status-cell commerce2-quote-deal-cell">
							<dt class="cb-eyebrow"><?php echo KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal');?></dt>
							<dd>
								<span class="cb-badge<?php echo $dealBadge;?> commerce2-deal-badge deal-<?php echo hsc($this->deal['status']);?>"><?php echo hsc($this->dealStatusLabels[$this->deal['status']]);?></span>
								<?php if ($this->deal['status'] === Commerce2DealService::STATUS_OPEN && $this->deal['stageName'] !== null) { ?>
									<span class="commerce2-deal-cell-stage"><?php echo hsc($this->deal['stageName']);?></span>
								<?php } ?>
							</dd>
						</div>
					<?php } ?>
					<?php if ($this->urlOrder !== '') { ?>
						<div class="cb-fact commerce2-quote-status-cell commerce2-quote-ordered">
							<dt class="cb-eyebrow"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_ORDER', 'Order');?></dt>
							<dd><a class="cb-link commerce2-quote-order-link" href="<?php echo hsc($this->urlOrder);?>"><?php echo hsc($this->orderNumber !== '' ? sprintf(KText::_('COMMERCE2_QUOTE_SHOW_ORDER_N', 'Show order %s'), $this->orderNumber) : KText::_('COMMERCE2_STORE_QUOTE_SHOW_ORDER', 'Show the order'));?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a></dd>
						</div>
					<?php } ?>
				</dl>
				<?php
				$hasAuthor = (ConfigboxAgentAccess::getAgentLabel($this->quote) !== '');
				$hasAgentLink = (ConfigboxUserHelper::getUserId() && ConfigboxAgentLogHelper::countLedTo('quote', $quoteId, (int) ConfigboxUserHelper::getUserId()));
				// While the reader can accept, both stand in the form's fields; a line here as well would push the form
				// down when a field saves itself.
				$reference = $this->canAccept ? '' : (string) $this->quote->customer_reference;
				$costCenter = $this->canAccept ? '' : (string) $this->quote->cost_center;
				if ($hasAuthor || $hasAgentLink || $reference !== '' || $costCenter !== '') { ?>
					<ul class="commerce2-quote-meta-items">
						<?php if ($hasAuthor) { ?>
							<li class="commerce2-quote-author by-agent"><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_BY', 'Created by');?>: <?php echo hsc(ConfigboxAgentAccess::getAuthorLine($this->quote, $this->partyId));?></li>
						<?php } ?>
						<?php // The signed-in person's own assistant's steps towards this quote - their own list, narrowed. ?>
						<?php if ($hasAgentLink) { ?>
							<li><a class="cb-link commerce2-quote-agent-activity" href="<?php echo hsc(ConfigboxAgentLogHelper::getAccountLedToLink('quote', $quoteId));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?></a></li>
						<?php } ?>
						<?php if ($reference !== '') { ?>
							<li class="commerce2-quote-reference"><?php echo KText::_('COMMERCE2_STORE_YOUR_REFERENCE', 'Your reference');?>: <?php echo hsc($reference);?></li>
						<?php } ?>
						<?php if ($costCenter !== '') { ?>
							<li class="commerce2-quote-cost-center"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER', 'Cost centre');?>: <?php echo hsc($costCenter);?></li>
						<?php } ?>
					</ul>
				<?php } ?>
				<?php if ($status !== 'converted') { ?>
					<p class="cb-hint commerce2-quote-non-binding"><?php echo KText::_('COMMERCE2_QUOTE_NON_BINDING', 'This quote is non-binding.');?></p>
				<?php } ?>
			</section>

			<div class="commerce2-quote-offer">

				<?php if (!$this->showPrices && $status === 'requested') { ?>
					<p class="cb-notice commerce2-quote-awaiting-prices"><?php echo KText::_('COMMERCE2_STORE_QUOTE_AWAITING_PRICES', 'We have received your request and are preparing the prices. You will find them here as soon as they are released.');?></p>
				<?php } ?>

				<?php if ($this->storeMessage !== '') { ?>
					<section class="cb-card commerce2-quote-store-message" role="note">
						<h2 class="cb-eyebrow"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_STORE_MESSAGE_FROM', 'Message from %s'), $this->storeName));?></h2>
						<p class="commerce2-quote-store-message-text"><?php echo nl2br(hsc($this->storeMessage));?></p>
						<?php if ($this->canAmend) { ?>
							<p class="cb-hint"><?php echo KText::_('COMMERCE2_QUOTE_RETURNED_HINT', 'Amend the quote to change what is needed and ask for prices again - it keeps its number.');?></p>
							<div class="commerce2-quote-message-actions"><?php $renderAmend(); ?></div>
						<?php } elseif ($status === Commerce2QuoteService::DECLINE_FINAL) { ?>
							<p class="cb-hint"><?php echo KText::_('COMMERCE2_QUOTE_DECLINED_HINT', 'You can copy the quote into a new request and change it there.');?></p>
						<?php } ?>
					</section>
				<?php } ?>

				<section class="cb-card commerce2-lines-card commerce2-quote-lines-card">
					<?php if (!empty($this->quote->customer_undisclosed)) { ?>
						<p class="cb-hint commerce2-quote-for-customer commerce2-quote-customer-undisclosed"><?php echo KText::_('COMMERCE2_STORE_QUOTE_FOR_CUSTOMER', 'For customer');?>: <strong><?php echo KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed');?></strong></p>
					<?php } ?>
					<?php if ($this->forCustomer) { ?>
						<p class="cb-hint commerce2-quote-for-customer"><?php echo KText::_('COMMERCE2_STORE_QUOTE_FOR_CUSTOMER', 'For customer');?>: <strong><?php echo hsc($this->forCustomer['name']);?></strong></p>
					<?php } ?>
					<table class="commerce2-lines-table commerce2-quote-lines">
						<thead>
							<tr>
								<th scope="col" class="col-item"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
								<th scope="col" class="col-qty"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
								<?php if ($this->showPrices) { ?>
									<th scope="col" class="col-num"><?php echo KText::_('COMMERCE2_STORE_LINE_NET');?></th>
									<th scope="col" class="col-num col-tax-rate"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate');?></th>
									<th scope="col" class="col-num"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX');?></th>
								<?php } ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->lines as $line) {
								$snap = json_decode((string) $line->product_snapshot, true);
								$title = (is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id);
							?>
								<tr class="commerce2-line commerce2-quote-line">
									<td class="col-item commerce2-line-item">
										<strong class="commerce2-line-title"><?php echo hsc($title);?></strong>
										<?php echo ConfigboxSelectionList::renderCode($line->configuration_code);?>
										<?php if ($this->showPrices && $line->quantity > 1) { ?>
											<div class="cb-hint commerce2-line-unit-price"><?php echo sprintf(KText::_('RECORD_PRICE_EACH', '%s each'), cbdocprice(Commerce2QuoteService::effectiveUnitNet($line), $this->quote));?></div>
										<?php } ?>
										<?php echo $this->getLineSelectionsHtml($line);?>
									</td>
									<td class="col-qty commerce2-line-qty" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo ConfigboxCurrencyHelper::getFormattedInteger($line->quantity);?></td>
									<?php if ($this->showPrices) { ?>
										<td class="col-num commerce2-line-net" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_NET'));?>"><?php echo cbdocprice($line->line_total_net, $this->quote);?></td>
										<td class="col-num commerce2-tax-rate" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate'));?>"><?php echo ($line->tax_rate !== null) ? cbtaxrate(round((float) $line->tax_rate, 4)) : '';?></td>
										<td class="col-num commerce2-line-tax" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX'));?>"><?php echo cbdocprice($line->tax_amount, $this->quote);?></td>
									<?php } ?>
								</tr>
							<?php } ?>
						</tbody>
						<?php if ($this->showPrices) { ?>
						<tfoot>
							<?php // A discount on the whole quote: the lines' sum, the discount, then the net it leaves (taxed per rate below)
							if ((float) $this->quote->total_discount != 0.0) { ?>
								<tr class="commerce2-quote-totals commerce2-quote-subtotal">
									<td colspan="3" class="commerce2-total-spacer"></td>
									<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></th>
									<td class="col-num commerce2-total-value commerce2-total-subtotal"><?php echo cbdocprice((float) $this->quote->total_net + (float) $this->quote->total_discount, $this->quote);?></td>
								</tr>
								<tr class="commerce2-quote-totals commerce2-quote-discount">
									<td colspan="3" class="commerce2-total-spacer"></td>
									<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></th>
									<td class="col-num commerce2-total-value commerce2-total-discount">-<?php echo cbdocprice($this->quote->total_discount, $this->quote);?></td>
								</tr>
							<?php } ?>
							<tr class="commerce2-quote-totals">
								<td colspan="3" class="commerce2-total-spacer"></td>
								<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
								<td class="col-num commerce2-total-value commerce2-total-net"><?php echo cbdocprice($this->quote->total_net, $this->quote);?></td>
							</tr>
							<?php // The tax per frozen rate, the rate next to each amount; a tax-free quote keeps its one total row
							if (count($this->taxesByRate) > 0) { ?>
								<?php foreach ($this->taxesByRate as $tax) { ?>
									<tr class="commerce2-quote-totals commerce2-quote-tax-rate">
										<td colspan="3" class="commerce2-total-spacer"></td>
										<th scope="row" class="commerce2-total-label"><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate'], isset($tax['name']) ? $tax['name'] : ''));?></th>
										<td class="col-num commerce2-total-value commerce2-total-tax"><?php echo cbdocprice($tax['amount'], $this->quote);?></td>
									</tr>
								<?php } ?>
							<?php } else { ?>
								<tr class="commerce2-quote-totals">
									<td colspan="3" class="commerce2-total-spacer"></td>
									<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?></th>
									<td class="col-num commerce2-total-value commerce2-total-tax"><?php echo cbdocprice($this->quote->total_tax, $this->quote);?></td>
								</tr>
							<?php } ?>
							<tr class="commerce2-quote-totals commerce2-grand commerce2-quote-grand cb-summary-total">
								<td colspan="3" class="commerce2-total-spacer"></td>
								<th scope="row" class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></th>
								<td class="col-num commerce2-total-value commerce2-total-gross"><?php echo cbdocprice($this->quote->total_gross, $this->quote);?></td>
							</tr>
						</tfoot>
						<?php } ?>
					</table>
				</section>

			</div>

			<?php
			// What the reader decides - an approval, accepting - right after the items and their total. (The page has
			// none of it when there is nothing to decide or to say.)
			ob_start(); ?>
				<?php
				// An AI agent placed this as an order and the store looks at those before it accepts them.
				$storeApproval = ConfigboxAgentAccess::projectStoreApproval($this->quote);
				if ($storeApproval && $status !== 'converted' && $storeApproval['status'] !== ConfigboxAgentAccess::STORE_APPROVED) { ?>
					<section class="cb-card commerce2-approval commerce2-store-approval commerce2-store-approval-<?php echo hsc($storeApproval['status']);?><?php echo ($storeApproval['status'] === ConfigboxAgentAccess::STORE_DECLINED) ? ' commerce2-approval-declined' : '';?>">
						<?php if ($storeApproval['status'] === ConfigboxAgentAccess::STORE_PENDING) { ?>
							<h2 class="cb-title commerce2-approval-title"><?php echo KText::_('AGENT_QUOTE_STORE_WAITING_TITLE', 'This order waits for our approval');?></h2>
							<p class="commerce2-approval-text"><?php echo hsc(sprintf(KText::_('AGENT_QUOTE_STORE_WAITING_TEXT', 'Your AI assistant %s placed it. We look at every order an AI assistant places before we accept it - it is not ordered yet. We will write to you as soon as it is decided.'), ConfigboxAgentAccess::getAgentLabel($this->quote)));?></p>
							<?php $requested = ConfigboxCommerce2Mandate::describeRequest(isset($storeApproval['requestedAt']) ? $storeApproval['requestedAt'] : '');
							if ($requested !== '') { ?><p class="cb-hint commerce2-approval-requested commerce2-store-approval-requested"><?php echo hsc($requested);?></p><?php } ?>
						<?php } else { ?>
							<h2 class="cb-title commerce2-approval-title"><?php echo KText::_('AGENT_QUOTE_STORE_DECLINED_TITLE', 'We did not accept this order');?></h2>
							<p class="commerce2-approval-text"><?php echo hsc(sprintf(KText::_('AGENT_QUOTE_STORE_DECLINED_TEXT', 'Your AI assistant %s placed it and we declined it. Nothing was ordered. The quote is still yours - you can order it yourself.'), ConfigboxAgentAccess::getAgentLabel($this->quote)));?></p>
							<?php if (!empty($storeApproval['note'])) { ?><p class="cb-notice commerce2-approval-note"><?php echo nl2br(hsc($storeApproval['note']));?></p><?php } ?>
						<?php } ?>
					</section>
				<?php } ?>

				<?php if ($this->approval && $status !== 'converted') { ?>
					<section class="cb-card commerce2-approval commerce2-approval-<?php echo hsc($this->approval['status']);?>">
						<?php if ($this->approval['status'] === 'pending') { ?>
							<h2 class="cb-title commerce2-approval-title"><?php echo KText::_('COMMERCE2_APPROVAL_WAITING_TITLE', 'This order waits for an approval');?></h2>
							<p class="commerce2-approval-text">
								<?php echo hsc(sprintf(KText::_('COMMERCE2_APPROVAL_WAITING_TEXT', '%s wants to order this. It is above the limit of %s net, so somebody has to approve it first.'), $this->approval['requestedBy'] ? $this->approval['requestedBy']['name'] : '', cbdocprice((float) $this->approval['limitNet'])));?>
							</p>
							<?php $requested = ConfigboxCommerce2Mandate::describeRequest($this->approval['requestedAt'], $this->approval['requestedBy'] ? $this->approval['requestedBy']['name'] : '');
							if ($requested !== '') { ?><p class="cb-hint commerce2-approval-requested"><?php echo hsc($requested);?></p><?php } ?>
							<?php if (!empty($this->approval['note'])) { ?><p class="cb-notice commerce2-approval-note"><?php echo hsc($this->approval['note']);?></p><?php } ?>
							<?php if ($this->canDecideApproval) { ?>
								<form method="post" action="<?php echo hsc($this->urlDecideApproval);?>" class="commerce2-approval-form" data-quote-form="approval"<?php echo $this->formAttributes;?>>
									<?php echo $this->tokenField;?>
									<p class="cb-error-text commerce2-form-summary" data-form-issues-summary hidden></p>
									<div class="commerce2-quote-field">
										<label class="cb-label commerce2-approval-note-label" for="commerce2-approval-note-<?php echo $quoteId;?>"><?php echo KText::_('COMMERCE2_APPROVAL_NOTE', 'A note for your colleague (optional)');?></label>
										<input type="text" class="cb-field" id="commerce2-approval-note-<?php echo $quoteId;?>" name="decision_note" maxlength="500" />
									</div>
									<div class="commerce2-quote-buttons">
										<button type="submit" name="decision" value="approve" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-commerce2-approve"><?php echo hsc($this->approveLabel);?></button>
										<button type="submit" name="decision" value="decline" class="cb-btn cb-btn-outline cb-btn-lg cb-btn-block button-commerce2-decline"><?php echo KText::_('COMMERCE2_APPROVAL_DECLINE', 'Decline');?></button>
									</div>
								</form>
							<?php } else { ?>
								<p class="cb-notice commerce2-approval-blocker"><?php echo hsc($this->approvalBlocker);?></p>
							<?php } ?>
						<?php } elseif ($this->approval['status'] === 'approved') { ?>
							<h2 class="cb-title commerce2-approval-title"><?php echo KText::_('COMMERCE2_APPROVAL_APPROVED_TITLE', 'This order is approved');?></h2>
							<p class="commerce2-approval-text commerce2-approval-approved-text"><?php echo hsc(sprintf(KText::_('COMMERCE2_APPROVAL_APPROVED_TEXT', '%s approved it. It is ordered once it is checked out and paid.'), !empty($this->approval['decidedBy']) ? (string) $this->approval['decidedBy']['name'] : '—'));?></p>
							<?php if (!empty($this->approval['decisionNote'])) { ?><p class="cb-notice commerce2-approval-note"><?php echo nl2br(hsc((string) $this->approval['decisionNote']));?></p><?php } ?>
						<?php } elseif ($this->approval['status'] === 'declined') { ?>
							<h2 class="cb-title commerce2-approval-title"><?php echo KText::_('COMMERCE2_APPROVAL_DECLINED_TITLE', 'The approval was declined');?></h2>
							<p class="commerce2-approval-text">
								<?php echo hsc(implode(': ', array_filter(array(!empty($this->approval['decidedBy']) ? (string) $this->approval['decidedBy']['name'] : '', !empty($this->approval['decisionNote']) ? (string) $this->approval['decisionNote'] : ''), 'strlen')));?>
							</p>
						<?php } ?>
					</section>
				<?php } ?>

				<?php
				// Accepting: the total it is accepted at, the buyer's reference and cost centre (each saved as it is
				// left), and the button - or why it cannot be accepted, where no card on the page says it already.
				if ($this->canAccept || ($this->acceptBlocker !== '' && !$this->blockerIsExplained && $status !== 'converted')) { ?>
					<section class="cb-card commerce2-quote-detail-actions">
						<?php if ($this->showPrices) { ?>
							<table class="cb-summary-table commerce2-quote-accept-total">
								<tbody>
									<tr class="cb-summary-total">
										<th scope="row"><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></th>
										<td class="cb-summary-price"><?php echo cbdocprice($this->quote->total_gross, $this->quote);?></td>
									</tr>
								</tbody>
							</table>
						<?php } ?>
						<?php if ($this->canAccept) { ?>
							<form method="post" action="<?php echo hsc($this->urlAccept);?>" class="commerce2-accept-form" data-quote-form="accept" data-details-url="<?php echo hsc($this->urlSaveDetails);?>"<?php echo $this->formAttributes;?>>
								<?php echo $this->tokenField;?>
								<div class="commerce2-quote-field commerce2-accept-field commerce2-accept-reference">
									<label class="cb-label" for="commerce2-customer-reference-<?php echo $quoteId;?>"><?php echo KText::_('COMMERCE2_STORE_YOUR_ORDER_REFERENCE', 'Your order reference (optional)');?></label>
									<div class="commerce2-accept-control">
										<input type="text" class="cb-field" id="commerce2-customer-reference-<?php echo $quoteId;?>" name="customer_reference" maxlength="<?php echo Commerce2QuoteService::REFERENCE_MAX_LENGTH;?>" autocomplete="off" data-autosave="1" value="<?php echo hsc((string) $this->quote->customer_reference);?>" />
										<?php echo $saveState;?>
									</div>
								</div>
								<div class="commerce2-quote-field commerce2-accept-field commerce2-accept-cost-center">
									<label class="cb-label" for="commerce2-cost-center-<?php echo $quoteId;?>"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER_OPTIONAL', 'Cost centre (optional)');?></label>
									<div class="commerce2-accept-control">
										<input type="text" class="cb-field" id="commerce2-cost-center-<?php echo $quoteId;?>" name="cost_center" maxlength="<?php echo Commerce2QuoteService::COST_CENTER_MAX_LENGTH;?>" autocomplete="off" data-autosave="1" value="<?php echo hsc((string) $this->quote->cost_center);?>" />
										<?php echo $saveState;?>
									</div>
								</div>
								<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block button-commerce2-accept-quote"><?php echo $this->mandateExcess ? KText::_('COMMERCE2_APPROVAL_ASK', 'Ask for approval') : hsc($this->acceptLabel);?></button>
								<?php /* Under the button: what it says must not push the fields and the button down */ ?>
								<p class="cb-error-text commerce2-form-summary" data-form-issues-summary hidden></p>
								<?php if ($this->acceptDaysLeft !== '' && !$this->mandateExcess) { ?>
									<p class="cb-hint commerce2-accept-days-left"><?php echo hsc($this->acceptDaysLeft);?></p>
								<?php } ?>
								<?php if ($this->acceptForCustomer && !$this->mandateExcess) { ?>
									<p class="cb-hint commerce2-accept-partner-hint"><?php echo KText::_('COMMERCE2_PARTNER_ACCEPT_HINT', 'Did your customer accept your offer? This places a binding order with us at our prices to you, and your deal counts as won.');?></p>
								<?php } ?>
								<?php if ($this->mandateExcess) { ?>
									<p class="cb-hint commerce2-accept-needs-approval"><?php echo hsc($this->mandateExcess['text']);?> <?php echo KText::_('COMMERCE2_APPROVAL_WILL_WAIT', 'Your order will wait until somebody has approved it.');?></p>
								<?php } ?>
							</form>
						<?php } else { ?>
							<p class="cb-notice commerce2-accept-blocker<?php echo $this->isExpired ? ' commerce2-accept-blocker-expired' : '';?>"><?php echo hsc($this->acceptBlocker);?></p>
						<?php } ?>
					</section>
				<?php } ?>
			<?php $decision = trim(ob_get_clean());
			if ($decision !== '') { ?>
				<div class="commerce2-quote-decision">
				<?php echo $decision;?>
				</div>
			<?php } ?>

			<div class="commerce2-quote-details">

				<?php if ($this->partnerEarnings) {
					$earnings = $this->partnerEarnings; ?>
					<form method="post" action="<?php echo hsc($this->urlSetCustomerPrices);?>" class="cb-card commerce2-partner-earnings" data-quote-form="prices"<?php echo $this->formAttributes;?>>
						<?php echo $this->tokenField;?>
						<h2 class="cb-title"><?php echo KText::_('COMMERCE2_PARTNER_EARNINGS_TITLE', 'Your price to the customer, and what you earn');?></h2>
						<p class="cb-hint commerce2-partner-earnings-hint"><?php echo KText::_('COMMERCE2_PARTNER_EARNINGS_HINT', 'Only you see this. Enter what you charge your customer where it is more than our price - the customer copy of the quote then prints your prices.');?></p>
						<?php if (!$this->partnerMayChangePrices) { ?>
							<p class="cb-notice commerce2-partner-earnings-hint commerce2-partner-prices-denied"><?php echo hsc(ConfigboxLinePrices::getPartnerRefusal());?></p>
						<?php } ?>
						<?php if ($this->canSetCustomerPrices) { ?>
							<p class="cb-hint commerce2-partner-earnings-hint commerce2-partner-apply-hint"><?php echo KText::_('COMMERCE2_PARTNER_PRICES_APPLY_HINT', 'Change your prices, then press Apply - Enter works too. Leave a field empty to print our price.');?></p>
						<?php } ?>
						<p class="cb-error-text commerce2-form-summary" data-form-issues-summary hidden></p>
						<table class="commerce2-partner-earnings-table">
							<thead>
								<tr>
									<th scope="col"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
									<th scope="col" class="num"><?php echo KText::_('COMMERCE2_PARTNER_OUR_UNIT_PRICE', 'Our unit price');?></th>
									<th scope="col" class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price');?></th>
									<th scope="col" class="num"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission');?></th>
									<th scope="col" class="num"><?php echo KText::_('COMMERCE2_PARTNER_OVERAGE_SHARE', 'Your overage');?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($this->lines as $line) {
									$snap = json_decode((string) $line->product_snapshot, true);
									$lineEarnings = isset($earnings['lines'][(int) $line->id]) ? $earnings['lines'][(int) $line->id] : null;
									if (!$lineEarnings) { continue; }
									$lineId = (int) $line->id; ?>
									<tr class="commerce2-partner-earnings-line" data-line-id="<?php echo $lineId;?>">
										<th scope="row" class="commerce2-partner-line-item"><?php echo hsc((is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id));?> <span class="commerce2-partner-qty">× <?php echo ConfigboxCurrencyHelper::getFormattedInteger($line->quantity);?></span></th>
										<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_OUR_UNIT_PRICE', 'Our unit price'));?>"><?php echo cbdocprice(Commerce2QuoteService::effectiveUnitNet($line), $this->quote);?></td>
										<td class="num commerce2-partner-price-cell" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price'));?>">
											<?php if ($this->canSetCustomerPrices) { ?>
												<input type="text" inputmode="decimal" autocomplete="off" class="cb-field commerce2-partner-price-input" name="<?php echo hsc(Commerce2CommissionService::customerPriceFieldName($lineId));?>" value="<?php echo hsc(Commerce2CommissionService::formatCustomerPriceInput($lineEarnings['customerUnitPriceNet']));?>" placeholder="<?php echo hsc(Commerce2CommissionService::formatCustomerPriceInput(Commerce2CommissionService::getCustomerPriceFloor($line, (string) $this->quote->currency)['unit']));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price'));?>"<?php echo $this->getCustomerPriceAttributes($line);?> />
											<?php } else { ?>
												<?php echo ($lineEarnings['customerUnitPriceNet'] !== null) ? cbdocprice($lineEarnings['customerUnitPriceNet'], $this->quote) : '—';?>
											<?php } ?>
											<?php $priceNote = $this->getCustomerPriceNote($line); ?>
											<div class="commerce2-partner-price-note" data-quote-part="price-note-<?php echo $lineId;?>"><?php echo hsc($priceNote);?></div>
										</td>
										<td class="num commerce2-partner-line-commission" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission'));?>" data-quote-part="commission-<?php echo $lineId;?>"><span class="commerce2-partner-amount"><?php echo cbdocprice($lineEarnings['commission'], $this->quote);?> <span class="commerce2-partner-rate">(<?php echo hsc(rtrim(rtrim($lineEarnings['commissionPercent'], '0'), '.'));?> %)</span></span></td>
										<td class="num commerce2-partner-line-overage" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_OVERAGE_SHARE', 'Your overage'));?>" data-quote-part="overage-<?php echo $lineId;?>"><span class="commerce2-partner-amount"><?php echo cbdocprice($lineEarnings['overage'], $this->quote);?> <span class="commerce2-partner-rate">(<?php echo hsc(rtrim(rtrim($lineEarnings['overagePercent'], '0'), '.'));?> %)</span></span></td>
									</tr>
								<?php } ?>
							</tbody>
							<tfoot data-quote-part="earnings-totals">
								<tr>
									<th scope="row" colspan="3" class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOU_EARN', 'You earn on this quote');?></th>
									<td colspan="2" class="num"><strong class="commerce2-partner-earnings-total"><?php echo cbdocprice($earnings['total'], $this->quote);?></strong></td>
								</tr>
								<?php if ($earnings['customerTotalNet'] !== null) { ?>
									<tr>
										<th scope="row" colspan="3" class="num"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TOTAL', 'Your customer pays, net');?></th>
										<td colspan="2" class="num commerce2-partner-customer-total"><?php echo cbdocprice($earnings['customerTotalNet'], $this->quote);?></td>
									</tr>
								<?php } ?>
							</tfoot>
						</table>
						<?php if ($this->canSetCustomerPrices) {
							// Nothing is saved until Apply: the page says when something is not applied yet, Apply sends every
							// changed price at once, Discard puts the fields back (configbox/commerce2quotepage). ?>
							<div class="commerce2-partner-earnings-actions">
								<p class="commerce2-partner-prices-dirty" data-prices-dirty data-msg-first="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICES_APPLY_FIRST', 'Please apply or discard your price changes first.'));?>" hidden><?php echo KText::_('COMMERCE2_PARTNER_PRICES_NOT_APPLIED', 'You changed prices that are not applied yet.');?></p>
								<span class="commerce2-save-state commerce2-partner-prices-state" aria-live="polite"></span>
								<button type="reset" class="cb-btn cb-btn-outline button-commerce2-reset-prices"><?php echo KText::_('COMMERCE2_PARTNER_PRICES_DISCARD', 'Discard changes');?></button>
								<button type="submit" class="cb-btn cb-btn-primary button-commerce2-set-customer-prices"><?php echo KText::_('COMMERCE2_PARTNER_PRICES_APPLY', 'Apply');?></button>
							</div>
						<?php } ?>
					</form>
				<?php } ?>

				<?php
				// The sales partner's deal with its customer (Commerce2DealService) - its own sales tracking, apart from
				// the quote's status: the stage it is in, won or lost, when it expects to close. Only the partner sees
				// it. Outside every data-quote-part, so saving prices never resets what is typed here; the page's
				// script sends it and puts the page in place (configbox/commerce2quotepage).
				if ($this->deal) {
					$deal = $this->deal;
					$dealOpen = ($deal['status'] === Commerce2DealService::STATUS_OPEN);
					$reached = true; ?>
					<form method="post" action="<?php echo hsc($this->urlDeal);?>" class="cb-card commerce2-quote-deal deal-<?php echo hsc($deal['status']);?>" data-quote-form="deal"<?php echo $this->formAttributes;?>>
						<?php echo $this->tokenField;?>
						<?php // Enter in the date field saves the date - the first submit button of a form is the one Enter presses. ?>
						<button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
						<div class="commerce2-deal-head">
							<h2 class="cb-title commerce2-deal-title"><?php echo KText::_('DEAL_TITLE', 'Your deal with the customer');?></h2>
							<span class="cb-badge<?php echo $dealBadge;?> commerce2-deal-badge deal-<?php echo hsc($deal['status']);?>"><?php echo hsc($this->dealStatusLabels[$deal['status']]);?></span>
							<?php if ($deal['probability'] !== null) { ?>
								<span class="cb-hint commerce2-deal-probability"><?php echo hsc(sprintf(KText::_('DEAL_PROBABILITY_SHORT', '%s %% likely'), $deal['probability']));?></span>
							<?php } ?>
						</div>
						<p class="cb-hint commerce2-deal-hint"><?php echo KText::_('DEAL_HINT', 'Only you see this. Keep track of where you stand with your customer - it does not change the quote.');?></p>
						<p class="cb-error-text commerce2-form-summary" data-form-issues-summary hidden></p>

						<?php if ($this->dealStages) { ?>
							<div class="cb-eyebrow commerce2-deal-stages-label" id="commerce2-deal-stages-label-<?php echo $quoteId;?>"><?php echo KText::_('DEAL_LABEL_STAGE', 'Stage');?></div>
							<ol class="commerce2-deal-stages" aria-labelledby="commerce2-deal-stages-label-<?php echo $quoteId;?>">
								<?php foreach ($this->dealStages as $stage) {
									$isCurrent = ($stage->id === $deal['stageId']);
									$state = $isCurrent ? 'is-current' : ($reached ? 'is-done' : 'is-ahead');
									if ($isCurrent) { $reached = false; }
									if ($deal['stageId'] === null) { $state = 'is-ahead'; } ?>
									<li class="commerce2-deal-stage-item <?php echo $state;?>">
										<button type="submit" name="deal_stage" value="<?php echo (int) $stage->id;?>" class="commerce2-deal-stage <?php echo $state;?>" data-stage-key="<?php echo hsc($stage->stage_key);?>"<?php echo $isCurrent ? ' aria-current="step"' : '';?><?php echo (!$dealOpen || $isCurrent) ? ' disabled' : '';?>>
											<span class="commerce2-deal-stage-name"><?php echo hsc($stage->title);?></span>
										</button>
									</li>
								<?php } ?>
							</ol>
						<?php } ?>

						<div class="commerce2-deal-row">
							<div class="commerce2-quote-field commerce2-deal-field commerce2-deal-close-date">
								<label class="cb-label" for="commerce2-deal-close-<?php echo $quoteId;?>"><?php echo KText::_('DEAL_LABEL_EXPECTED_CLOSE', 'Expected close');?></label>
								<div class="commerce2-deal-close-control">
									<input type="date" class="cb-field" id="commerce2-deal-close-<?php echo $quoteId;?>" name="deal_expected_close_date" value="<?php echo hsc((string) $deal['expectedCloseDate']);?>" />
									<button type="submit" class="cb-btn cb-btn-outline button-commerce2-deal-save-date"><?php echo KText::_('DEAL_SAVE_DATE', 'Save date');?></button>
								</div>
							</div>

							<div class="commerce2-deal-outcome">
								<?php if ($dealOpen) { ?>
									<button type="submit" name="deal_action" value="won" class="cb-btn cb-btn-outline button-commerce2-deal-won"><?php echo KText::_('DEAL_MARK_WON', 'Won');?></button>
									<details class="commerce2-deal-lost">
										<summary class="cb-btn cb-btn-outline button-commerce2-deal-lost-open"><?php echo KText::_('DEAL_MARK_LOST', 'Lost');?><?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?></summary>
										<div class="commerce2-deal-lost-panel">
											<label class="cb-label" for="commerce2-deal-lost-reason-<?php echo $quoteId;?>"><?php echo KText::_('DEAL_LOST_REASON_LABEL', 'Why was it lost? You may leave this empty.');?></label>
											<input type="text" class="cb-field" id="commerce2-deal-lost-reason-<?php echo $quoteId;?>" name="deal_lost_reason" maxlength="<?php echo Commerce2DealService::LOST_REASON_MAX_LENGTH;?>" autocomplete="off" />
											<button type="submit" name="deal_action" value="lost" class="cb-btn cb-btn-outline cb-btn-block cb-btn-danger button-commerce2-deal-lost"><?php echo KText::_('DEAL_CLOSE_AS_LOST', 'Close as lost');?></button>
										</div>
									</details>
								<?php } else { ?>
									<p class="commerce2-deal-closed-on">
										<?php echo hsc(sprintf($deal['status'] === Commerce2DealService::STATUS_WON ? KText::_('DEAL_WON_ON', 'Won on %s') : KText::_('DEAL_LOST_ON', 'Lost on %s'), $this->dealClosedOn));?>
										<?php if ($deal['lostReason'] !== null) { ?><span class="commerce2-deal-lost-reason"> - <?php echo hsc($deal['lostReason']);?></span><?php } ?>
									</p>
									<?php if ($this->dealMayReopen) { ?>
										<button type="submit" name="deal_action" value="reopen" class="cb-btn cb-btn-outline button-commerce2-deal-reopen"><?php echo KText::_('DEAL_REOPEN', 'Reopen');?></button>
									<?php } ?>
								<?php } ?>
							</div>
						</div>
					</form>
				<?php } ?>

				<?php // Who the quote is between, and its dates - what this reader may see (prepareHeaderBlock()). ?>
				<section class="cb-card commerce2-quote-facts" data-quote-part="facts">
					<div class="commerce2-quote-facts-grid">
						<div class="commerce2-quote-party commerce2-quote-customer-block">
							<div class="commerce2-quote-party-head">
								<h2 class="cb-eyebrow"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_CUSTOMER_BLOCK', 'Customer');?></h2>
								<?php if ($this->canEditCustomer) { ?>
									<button type="button" class="cb-link button-commerce2-quote-edit-customer" data-bs-target="#commerce2-quote-customer-dialog" aria-haspopup="dialog" aria-label="<?php echo hsc(KText::_('COMMERCE2_QUOTE_CUSTOMER_EDIT_LABEL', 'Edit the customer'));?>"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_EDIT', 'Edit');?></button>
								<?php } ?>
							</div>
							<?php if ($this->customerParty) { ?>
								<p class="commerce2-quote-party-lines">
									<strong class="commerce2-quote-customer-name"><?php echo hsc($this->customerParty['name']);?></strong>
									<?php if (!empty($this->customerParty['company'])) { ?><br /><?php echo hsc($this->customerParty['company']);?><?php } ?>
									<?php if (!empty($this->customerParty['email'])) { ?><br /><?php echo hsc($this->customerParty['email']);?><?php } ?>
									<?php if (!empty($this->customerParty['phone'])) { ?><br /><?php echo hsc($this->customerParty['phone']);?><?php } ?>
									<?php if (!empty($this->customerParty['taxId'])) { ?><br /><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VAT_ID', 'VAT ID');?>: <?php echo hsc($this->customerParty['taxId']);?><?php } ?>
								</p>
							<?php } else { ?>
								<p class="commerce2-quote-party-lines"><?php echo KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed');?></p>
							<?php } ?>
						</div>
						<?php if ($this->partnerInfo) { $partnerInfo = $this->partnerInfo; ?>
							<div class="commerce2-quote-party commerce2-quote-partner-block">
								<div class="commerce2-quote-party-head">
									<h2 class="cb-eyebrow"><?php echo KText::_('COMMERCE2_LABEL_SALES_PARTNER', 'Sales partner');?></h2>
								</div>
								<p class="commerce2-quote-party-lines">
									<strong class="commerce2-quote-partner-name"><?php echo hsc($partnerInfo['name']);?></strong><?php if ($partnerInfo['code'] !== '') { ?> <span class="commerce2-quote-partner-code">(<?php echo hsc($partnerInfo['code']);?>)</span><?php } ?>
									<?php if ($partnerInfo['contact'] !== '') { ?><br /><?php echo hsc($partnerInfo['contact']);?><?php } ?>
									<?php if ($partnerInfo['email'] !== '') { ?><br /><?php echo hsc($partnerInfo['email']);?><?php } ?>
									<?php if ($partnerInfo['phone'] !== '') { ?><br /><?php echo hsc($partnerInfo['phone']);?><?php } ?>
								</p>
								<?php if ($partnerInfo['manager'] !== '') { ?><p class="cb-hint commerce2-quote-partner-manager"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_MANAGER', 'Regional sales manager');?>: <?php echo hsc($partnerInfo['manager']);?></p><?php } ?>
							</div>
						<?php } ?>
						<?php // Label and date side by side; a date never wraps (it reads "Sep 30, 2026 20:00" as one). ?>
						<dl class="commerce2-quote-dates">
							<?php foreach ($this->dates as $key => $date) { ?>
								<dt class="commerce2-quote-date-<?php echo hsc($key);?>-label"><?php echo hsc($date[0]);?></dt>
								<dd class="commerce2-quote-date-<?php echo hsc($key);?>"><?php echo hsc($date[1]);?></dd>
							<?php } ?>
						</dl>
					</div>
				</section>

				<div class="commerce2-card-grid commerce2-quote-addresses">
					<section class="cb-card commerce2-card commerce2-quote-billing">
						<h2 class="cb-eyebrow commerce2-card-title"><?php echo KText::_('COMMERCE2_STORE_BILLING_ADDRESS');?></h2>
						<address class="commerce2-address-block"><?php $renderSnapshot($this->billingSnapshot); ?></address>
					</section>
					<section class="cb-card commerce2-card commerce2-quote-shipping">
						<h2 class="cb-eyebrow commerce2-card-title"><?php echo KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');?></h2>
						<address class="commerce2-address-block"><?php $renderSnapshot($this->shippingSnapshot); ?></address>
					</section>
				</div>

				<?php if ($this->quote->buyer_note !== null && trim((string) $this->quote->buyer_note) !== '') { ?>
					<section class="cb-card commerce2-quote-buyer-note">
						<h2 class="cb-eyebrow"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_YOUR_NOTE', 'Your note with the request');?></h2>
						<p><?php echo nl2br(hsc((string) $this->quote->buyer_note));?></p>
					</section>
				<?php } ?>

				<?php if ($this->revisions) { ?>
					<details class="cb-card commerce2-quote-revisions">
						<summary class="commerce2-quote-revisions-toggle"><span class="cb-title"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_EARLIER_REVISIONS', 'Earlier revisions (%s)'), count($this->revisions)));?></span><?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?></summary>
						<ol class="commerce2-quote-revision-list">
							<?php foreach ($this->revisions as $revision) { ?>
								<li class="commerce2-quote-revision-entry">
									<h3 class="commerce2-quote-revision-title"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_REVISION_N', 'Revision %s'), $revision['revision']));?></h3>
									<?php if (!empty($revision['requestedAt'])) { ?>
										<p class="cb-hint"><?php echo KText::_('COMMERCE2_QUOTE_DATE_REQUESTED', 'Prices requested');?>: <?php echo hsc(KenedoTimeHelper::getFormatted((string) $revision['requestedAt']));?></p>
									<?php } ?>
									<?php if (is_array($revision['lines'])) { ?>
										<ul class="commerce2-quote-revision-lines">
											<?php foreach ($revision['lines'] as $revisionLine) { ?>
												<li><?php echo ConfigboxCurrencyHelper::getFormattedInteger(isset($revisionLine['quantity']) ? $revisionLine['quantity'] : 1);?> × <?php echo hsc(isset($revisionLine['title']) ? (string) $revisionLine['title'] : (isset($revisionLine['productTitle']) ? (string) $revisionLine['productTitle'] : ''));?></li>
											<?php } ?>
										</ul>
									<?php } ?>
									<?php if (!empty($revision['storeMessage'])) { ?>
										<p class="cb-hint"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_STORE_MESSAGE_FROM', 'Message from %s'), $this->storeName));?>:</p>
										<p><?php echo nl2br(hsc($revision['storeMessage']));?></p>
									<?php } ?>
								</li>
							<?php } ?>
						</ol>
					</details>
				<?php } ?>

			</div>

		</div>

		<?php // Under the page only the way back; what can be done with the quote is in the bar above the title. ?>
		<div class="commerce2-doc-buttons">
			<a class="cb-btn cb-btn-outline commerce2-back-link button-commerce2-quote-back" href="<?php echo hsc($this->urlBack);?>"><?php echo hsc($this->labelBack);?></a>
		</div>

	</div>

	<?php // The customer block's "Edit" (a sales partner's open quote). ?>
	<?php if ($this->canEditCustomer) {
		$this->renderView('customerdialog');
	} ?>

</div>
