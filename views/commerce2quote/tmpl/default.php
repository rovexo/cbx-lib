<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quote */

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

/*
 * The page's script (configbox/commerce2quotepage) sends the forms below without leaving the page.
 * After a save it puts the parts marked data-quote-part in place from the page as the server renders
 * it now - figures and texts only, never a field somebody may be typing in. Each field it saves on its
 * own has a .commerce2-save-state next to it for "Saving" / "Saved".
 */
$saveState = '<span class="commerce2-save-state" aria-live="polite"></span>';
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php
	// The page's buttons in one bar above the title: Back on the left; on the right what can be done with
	// the quote - its PDF (side by side for a partner: the company's own copy and the customer's), amend
	// it, copy it into a new one, and the order it became. Each is on the page once; under the page there
	// is only Back again, next to accepting.
	?>
	<div class="commerce2-quote-topbar">
		<a class="btn btn-outline-secondary commerce2-back-link button-commerce2-quote-back-top" href="<?php echo hsc($this->urlBack);?>"><?php echo hsc($this->labelBack);?></a>
		<div class="commerce2-quote-titlebar commerce2-quote-toolbar">
			<?php if ($this->urlOrder !== '') { ?>
				<a class="btn btn-primary button-commerce2-quote-order" href="<?php echo hsc($this->urlOrder);?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_SHOW_ORDER', 'Show the order');?></a>
			<?php } ?>
			<a class="btn btn-outline-secondary button-commerce2-quote-pdf commerce2-quote-pdf-top" href="<?php echo hsc($this->urlPdf);?>" target="_blank" rel="noopener"><?php echo ($this->urlCustomerPdf !== '') ? KText::_('COMMERCE2_PARTNER_OWN_PDF', 'Quote for my company') : KText::_('COMMERCE2_STORE_QUOTE_PDF', 'Download as PDF');?></a>
			<?php if ($this->urlCustomerPdf !== '') { ?>
				<a class="btn btn-outline-secondary button-commerce2-customer-pdf commerce2-quote-pdf-top" href="<?php echo hsc($this->urlCustomerPdf);?>" target="_blank" rel="noopener"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_PDF', 'Quote for my customer');?></a>
			<?php } ?>
			<?php // Amend: a quote the store returned for changes; Copy: any quote with lines. ?>
			<?php if ($this->canAmend) { ?>
				<form method="post" action="<?php echo hsc($this->urlAmend);?>" class="commerce2-amend-form commerce2-busy-form">
					<?php echo $this->tokenField;?>
					<button type="submit" class="btn btn-primary button-commerce2-amend-quote"><span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_QUOTE_AMEND', 'Amend');?></button>
				</form>
			<?php } ?>
			<?php if ($this->canCopy) { ?>
				<form method="post" action="<?php echo hsc($this->urlCopy);?>" class="commerce2-copy-form commerce2-busy-form">
					<?php echo $this->tokenField;?>
					<button type="submit" class="btn <?php echo $this->isExpired ? 'btn-primary' : 'btn-outline-secondary';?> button-commerce2-copy-quote"><span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_QUOTE_COPY', 'Copy into a new quote');?></button>
				</form>
			<?php } ?>
		</div>
	</div>

	<h1 class="page-title commerce2-quote-title"><?php echo hsc($this->getPageTitle());?> <?php echo hsc($this->quote->quote_number);?></h1>

	<?php if ($this->notice !== '') { ?>
		<p class="alert alert-success commerce2-quote-notice" role="status"><?php echo hsc($this->notice);?></p>
	<?php } ?>

	<?php
	// Where the quote stands, in one panel coloured by it: the status, how long it is valid (or since when
	// it is not), the order it became with the way there, the buyer's reference - and that a quote binds
	// nobody yet.
	$statusLabel = isset($this->statusLabels[$this->quote->status]) ? $this->statusLabels[$this->quote->status] : $this->quote->status;
	?>
	<div class="commerce2-quote-status-panel commerce2-quote-meta status-<?php echo hsc($this->quote->status);?>" data-quote-part="meta">
		<div class="commerce2-quote-status-row">
			<div class="commerce2-quote-status-cell">
				<div class="commerce2-quote-panel-label"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_STATUS', 'Status');?></div>
				<span class="commerce2-quote-status status-<?php echo hsc($this->quote->status);?>"><?php echo hsc($statusLabel);?></span>
			</div>
			<?php if ($this->validUntil !== '' && $this->quote->status !== 'converted') { ?>
				<div class="commerce2-quote-status-cell commerce2-quote-validity">
					<div class="commerce2-quote-panel-label"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></div>
					<?php if ($this->isExpired) { ?>
						<div class="commerce2-quote-valid commerce2-quote-expired-badge"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_EXPIRED_ON', 'Expired on %s'), $this->validUntil));?></div>
					<?php } else { ?>
						<div class="commerce2-quote-valid"><span class="commerce2-quote-valid-date"><?php echo hsc($this->validUntil);?></span><?php if ($this->validityLeft !== '') { ?> <span class="commerce2-quote-valid-left"><?php echo hsc($this->validityLeft);?></span><?php } ?></div>
					<?php } ?>
				</div>
			<?php } ?>
			<?php if ($this->deal) { ?>
				<div class="commerce2-quote-status-cell commerce2-quote-deal-cell">
					<div class="commerce2-quote-panel-label"><?php echo KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal');?></div>
					<span class="commerce2-deal-badge deal-<?php echo hsc($this->deal['status']);?>"><?php echo hsc($this->dealStatusLabels[$this->deal['status']]);?></span>
					<?php if ($this->deal['status'] === Commerce2DealService::STATUS_OPEN && $this->deal['stageName'] !== null) { ?>
						<span class="commerce2-deal-cell-stage"><?php echo hsc($this->deal['stageName']);?></span>
					<?php } ?>
				</div>
			<?php } ?>
			<?php if ($this->urlOrder !== '') { ?>
				<div class="commerce2-quote-status-cell commerce2-quote-ordered">
					<div class="commerce2-quote-panel-label"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_ORDER', 'Order');?></div>
					<a class="commerce2-quote-order-link" href="<?php echo hsc($this->urlOrder);?>"><?php echo hsc($this->orderNumber !== '' ? sprintf(KText::_('COMMERCE2_QUOTE_SHOW_ORDER_N', 'Show order %s'), $this->orderNumber) : KText::_('COMMERCE2_STORE_QUOTE_SHOW_ORDER', 'Show the order'));?> &rarr;</a>
				</div>
			<?php } ?>
		</div>
		<?php
		$hasAuthor = (ConfigboxAgentAccess::getAgentLabel($this->quote) !== '');
		$hasAgentLink = (ConfigboxUserHelper::getUserId() && ConfigboxAgentLogHelper::countLedTo('quote', (int) $this->quote->id, (int) ConfigboxUserHelper::getUserId()));
		if ($hasAuthor || $hasAgentLink || !empty($this->quote->customer_reference) || !empty($this->quote->cost_center)) { ?>
			<div class="commerce2-quote-meta-items">
				<?php if ($hasAuthor) { ?>
					<span class="commerce2-quote-author by-agent"><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_BY', 'Created by');?>: <?php echo hsc(ConfigboxAgentAccess::getAuthorLine($this->quote, $this->partyId));?></span>
				<?php } ?>
				<?php // The signed-in person's own assistant's steps towards this quote - their own list, narrowed. ?>
				<?php if ($hasAgentLink) { ?>
					<a class="commerce2-quote-agent-activity" href="<?php echo hsc(ConfigboxAgentLogHelper::getAccountLedToLink('quote', (int) $this->quote->id));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?></a>
				<?php } ?>
				<?php if (!empty($this->quote->customer_reference)) { ?>
					<span class="commerce2-quote-reference"><?php echo KText::_('COMMERCE2_STORE_YOUR_REFERENCE', 'Your reference');?>: <?php echo hsc($this->quote->customer_reference);?></span>
				<?php } ?>
				<?php if (!empty($this->quote->cost_center)) { ?>
					<span class="commerce2-quote-cost-center"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER', 'Cost centre');?>: <?php echo hsc($this->quote->cost_center);?></span>
				<?php } ?>
			</div>
		<?php } ?>
		<?php if ($this->quote->status !== 'converted') { ?>
			<p class="commerce2-quote-non-binding"><?php echo KText::_('COMMERCE2_QUOTE_NON_BINDING', 'This quote is non-binding.');?></p>
		<?php } ?>
	</div>

	<?php
	// The sales partner's deal with its customer (Commerce2DealService) - its own sales tracking, apart from
	// the quote's status above: the stage it is in, won or lost, when it expects to close. Only the partner
	// sees it. Outside every data-quote-part, so saving prices never resets what is typed here; the page's
	// script sends it and puts the page in place (configbox/commerce2quotepage).
	if ($this->deal) {
		$deal = $this->deal;
		$dealOpen = ($deal['status'] === Commerce2DealService::STATUS_OPEN);
		$quoteId = (int) $this->quote->id;
		$reached = true; ?>
		<form method="post" action="<?php echo hsc($this->urlDeal);?>" class="commerce2-quote-deal deal-<?php echo hsc($deal['status']);?>" data-quote-form="deal"<?php echo $this->formAttributes;?>>
			<?php echo $this->tokenField;?>
			<?php // Enter in the date field saves the date - the first submit button of a form is the one Enter presses. ?>
			<button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
			<div class="commerce2-deal-head">
				<h2 class="commerce2-deal-title"><?php echo KText::_('DEAL_TITLE', 'Your deal with the customer');?></h2>
				<span class="commerce2-deal-badge deal-<?php echo hsc($deal['status']);?>"><?php echo hsc($this->dealStatusLabels[$deal['status']]);?></span>
				<?php if ($deal['probability'] !== null) { ?>
					<span class="commerce2-deal-probability"><?php echo hsc(sprintf(KText::_('DEAL_PROBABILITY_SHORT', '%s %% likely'), $deal['probability']));?></span>
				<?php } ?>
			</div>
			<p class="commerce2-deal-hint"><?php echo KText::_('DEAL_HINT', 'Only you see this. Keep track of where you stand with your customer - it does not change the quote.');?></p>
			<p class="commerce2-form-summary" data-form-issues-summary hidden></p>

			<?php if ($this->dealStages) { ?>
				<div class="commerce2-deal-stages-label" id="commerce2-deal-stages-label-<?php echo $quoteId;?>"><?php echo KText::_('DEAL_LABEL_STAGE', 'Stage');?></div>
				<ol class="commerce2-deal-stages" aria-labelledby="commerce2-deal-stages-label-<?php echo $quoteId;?>">
					<?php foreach ($this->dealStages as $stage) {
						$isCurrent = ($stage->id === $deal['stageId']);
						$state = $isCurrent ? 'is-current' : ($reached ? 'is-done' : 'is-ahead');
						if ($isCurrent) { $reached = false; }
						if ($deal['stageId'] === null) { $state = 'is-ahead'; } ?>
						<li class="commerce2-deal-stage-item <?php echo $state;?>">
							<button type="submit" name="deal_stage" value="<?php echo (int) $stage->id;?>" class="commerce2-deal-stage <?php echo $state;?>" data-stage-key="<?php echo hsc($stage->stage_key);?>"<?php echo $isCurrent ? ' aria-current="step"' : '';?><?php echo (!$dealOpen || $isCurrent) ? ' disabled' : '';?>>
								<span class="c2p-spinner" aria-hidden="true"></span><span class="commerce2-deal-stage-name"><?php echo hsc($stage->title);?></span>
							</button>
						</li>
					<?php } ?>
				</ol>
			<?php } ?>

			<div class="commerce2-deal-row">
				<div class="commerce2-deal-field commerce2-deal-close-date">
					<label for="commerce2-deal-close-<?php echo $quoteId;?>"><?php echo KText::_('DEAL_LABEL_EXPECTED_CLOSE', 'Expected close');?></label>
					<div class="commerce2-deal-close-control">
						<input type="date" class="form-control" id="commerce2-deal-close-<?php echo $quoteId;?>" name="deal_expected_close_date" value="<?php echo hsc((string) $deal['expectedCloseDate']);?>" />
						<button type="submit" class="btn btn-outline-secondary button-commerce2-deal-save-date"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('DEAL_SAVE_DATE', 'Save date');?></button>
					</div>
				</div>

				<div class="commerce2-deal-outcome">
					<?php if ($dealOpen) { ?>
						<button type="submit" name="deal_action" value="won" class="btn btn-success button-commerce2-deal-won"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('DEAL_MARK_WON', 'Won');?></button>
						<details class="commerce2-deal-lost">
							<summary class="btn btn-outline-secondary button-commerce2-deal-lost-open"><?php echo KText::_('DEAL_MARK_LOST', 'Lost');?></summary>
							<div class="commerce2-deal-lost-panel">
								<label for="commerce2-deal-lost-reason-<?php echo $quoteId;?>"><?php echo KText::_('DEAL_LOST_REASON_LABEL', 'Why was it lost? You may leave this empty.');?></label>
								<input type="text" class="form-control" id="commerce2-deal-lost-reason-<?php echo $quoteId;?>" name="deal_lost_reason" maxlength="<?php echo Commerce2DealService::LOST_REASON_MAX_LENGTH;?>" autocomplete="off" />
								<button type="submit" name="deal_action" value="lost" class="btn btn-danger button-commerce2-deal-lost"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('DEAL_CLOSE_AS_LOST', 'Close as lost');?></button>
							</div>
						</details>
					<?php } else { ?>
						<p class="commerce2-deal-closed-on">
							<?php echo hsc(sprintf($deal['status'] === Commerce2DealService::STATUS_WON ? KText::_('DEAL_WON_ON', 'Won on %s') : KText::_('DEAL_LOST_ON', 'Lost on %s'), $this->dealClosedOn));?>
							<?php if ($deal['lostReason'] !== null) { ?><span class="commerce2-deal-lost-reason"> - <?php echo hsc($deal['lostReason']);?></span><?php } ?>
						</p>
						<?php if ($this->dealMayReopen) { ?>
							<button type="submit" name="deal_action" value="reopen" class="btn btn-outline-secondary button-commerce2-deal-reopen"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('DEAL_REOPEN', 'Reopen');?></button>
						<?php } ?>
					<?php } ?>
				</div>
			</div>
		</form>
	<?php } ?>

	<?php
	// Who the quote is between, its dates - what this reader may see (prepareHeaderBlock()).
	?>
	<div class="commerce2-quote-section commerce2-quote-facts" data-quote-part="facts">
		<?php if ($this->isPartnerQuote || $this->revision > 1) { ?>
			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<?php if ($this->isPartnerQuote) { ?>
					<span class="badge text-bg-primary commerce2-quote-kind commerce2-quote-kind-partner"><?php echo KText::_('COMMERCE2_QUOTE_KIND_PARTNER', 'Sales partner quote');?></span>
				<?php } ?>
				<?php if ($this->revision > 1) { ?>
					<span class="badge text-bg-info commerce2-quote-revision"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_REVISION_N', 'Revision %s'), $this->revision));?></span>
				<?php } ?>
			</div>
		<?php } ?>

		<div class="commerce2-quote-facts-grid">
			<div class="commerce2-quote-customer-block">
				<div class="commerce2-quote-panel-label"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_CUSTOMER_BLOCK', 'Customer');?></div>
				<?php if ($this->customerParty) { ?>
					<div class="fw-semibold commerce2-quote-customer-name"><?php echo hsc($this->customerParty['name']);?></div>
					<?php if (!empty($this->customerParty['company'])) { ?><div><?php echo hsc($this->customerParty['company']);?></div><?php } ?>
					<?php if (!empty($this->customerParty['email'])) { ?><div><?php echo hsc($this->customerParty['email']);?></div><?php } ?>
					<?php if (!empty($this->customerParty['phone'])) { ?><div><?php echo hsc($this->customerParty['phone']);?></div><?php } ?>
					<?php if (!empty($this->customerParty['taxId'])) { ?><div><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VAT_ID', 'VAT ID');?>: <?php echo hsc($this->customerParty['taxId']);?></div><?php } ?>
				<?php } else { ?>
					<div><?php echo KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed');?></div>
				<?php } ?>
			</div>
			<?php if ($this->partnerInfo) { $partnerInfo = $this->partnerInfo; ?>
				<div class="commerce2-quote-partner-block">
					<div class="commerce2-quote-panel-label"><?php echo KText::_('COMMERCE2_LABEL_SALES_PARTNER', 'Sales partner');?></div>
					<div class="fw-semibold commerce2-quote-partner-name"><?php echo hsc($partnerInfo['name']);?><?php if ($partnerInfo['code'] !== '') { ?> <span class="text-body-secondary commerce2-quote-partner-code">(<?php echo hsc($partnerInfo['code']);?>)</span><?php } ?></div>
					<?php if ($partnerInfo['contact'] !== '') { ?><div><?php echo hsc($partnerInfo['contact']);?></div><?php } ?>
					<?php if ($partnerInfo['email'] !== '') { ?><div><?php echo hsc($partnerInfo['email']);?></div><?php } ?>
					<?php if ($partnerInfo['phone'] !== '') { ?><div><?php echo hsc($partnerInfo['phone']);?></div><?php } ?>
					<?php if ($partnerInfo['manager'] !== '') { ?><div class="commerce2-quote-partner-manager"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_MANAGER', 'Regional sales manager');?>: <?php echo hsc($partnerInfo['manager']);?></div><?php } ?>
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
	</div>

	<?php if ($this->storeMessage !== '') { ?>
		<div class="alert alert-info commerce2-quote-store-message" role="note">
			<div class="fw-semibold mb-1"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_STORE_MESSAGE_FROM', 'Message from %s'), $this->storeName));?></div>
			<div class="commerce2-quote-store-message-text"><?php echo nl2br(hsc($this->storeMessage));?></div>
			<?php if ($this->canAmend) { ?>
				<div class="small mt-2"><?php echo KText::_('COMMERCE2_QUOTE_RETURNED_HINT', 'Amend the quote to change what is needed and ask for prices again - it keeps its number.');?></div>
			<?php } elseif ($this->quote->status === Commerce2QuoteService::DECLINE_FINAL) { ?>
				<div class="small mt-2"><?php echo KText::_('COMMERCE2_QUOTE_DECLINED_HINT', 'You can copy the quote into a new request and change it there.');?></div>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->quote->buyer_note !== null && trim((string) $this->quote->buyer_note) !== '') { ?>
		<div class="commerce2-quote-section commerce2-quote-buyer-note">
			<div class="commerce2-quote-panel-label"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_YOUR_NOTE', 'Your note with the request');?></div>
			<div><?php echo nl2br(hsc((string) $this->quote->buyer_note));?></div>
		</div>
	<?php } ?>

	<?php if ($this->revisions) { ?>
		<details class="mb-3 commerce2-quote-revisions">
			<summary><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_EARLIER_REVISIONS', 'Earlier revisions (%s)'), count($this->revisions)));?></summary>
			<?php foreach ($this->revisions as $revision) { ?>
				<div class="card mt-2 commerce2-quote-revision-entry">
					<div class="card-body small">
						<div class="fw-semibold"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_REVISION_N', 'Revision %s'), $revision['revision']));?></div>
						<?php if (!empty($revision['requestedAt'])) { ?>
							<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_QUOTE_DATE_REQUESTED', 'Prices requested');?>: <?php echo hsc(KenedoTimeHelper::getFormatted((string) $revision['requestedAt']));?></div>
						<?php } ?>
						<?php if (is_array($revision['lines'])) { ?>
							<ul class="mb-1">
								<?php foreach ($revision['lines'] as $revisionLine) { ?>
									<li><?php echo (int) (isset($revisionLine['quantity']) ? $revisionLine['quantity'] : 1);?> × <?php echo hsc(isset($revisionLine['title']) ? (string) $revisionLine['title'] : (isset($revisionLine['productTitle']) ? (string) $revisionLine['productTitle'] : ''));?></li>
								<?php } ?>
							</ul>
						<?php } ?>
						<?php if (!empty($revision['storeMessage'])) { ?>
							<div class="text-body-secondary"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTE_STORE_MESSAGE_FROM', 'Message from %s'), $this->storeName));?>:</div>
							<div><?php echo nl2br(hsc($revision['storeMessage']));?></div>
						<?php } ?>
					</div>
				</div>
			<?php } ?>
		</details>
	<?php } ?>

	<div class="commerce2-quote-header">
		<?php if (!empty($this->quote->customer_undisclosed)) { ?>
			<p class="commerce2-quote-for-customer commerce2-quote-customer-undisclosed"><?php echo KText::_('COMMERCE2_STORE_QUOTE_FOR_CUSTOMER', 'For customer');?>: <strong><?php echo KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed');?></strong></p>
		<?php } ?>
		<?php if ($this->forCustomer) { ?>
			<p class="commerce2-quote-for-customer"><?php echo KText::_('COMMERCE2_STORE_QUOTE_FOR_CUSTOMER', 'For customer');?>: <strong><?php echo hsc($this->forCustomer['name']);?></strong></p>
		<?php } ?>

		<?php if (!$this->showPrices) { ?>
			<p class="commerce2-quote-awaiting-prices alert alert-info"><?php echo KText::_('COMMERCE2_STORE_QUOTE_AWAITING_PRICES', 'We have received your request and are preparing the prices. You will find them here as soon as they are released.');?></p>
		<?php } ?>

		<div class="commerce2-quote-addresses">
			<div class="commerce2-quote-billing">
				<h3><?php echo KText::_('COMMERCE2_STORE_BILLING_ADDRESS');?></h3>
				<p><?php $renderSnapshot($this->billingSnapshot); ?></p>
			</div>
			<div class="commerce2-quote-shipping">
				<h3><?php echo KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');?></h3>
				<p><?php $renderSnapshot($this->shippingSnapshot); ?></p>
			</div>
		</div>
	</div>

	<table class="commerce2-quote-lines">
		<thead>
			<tr>
				<th><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
				<th><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
				<?php if ($this->showPrices) { ?>
					<th><?php echo KText::_('COMMERCE2_STORE_LINE_NET');?></th>
					<th class="col-tax-rate"><?php echo KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_LINE_TAX');?></th>
				<?php } ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->lines as $line) {
				$snap = json_decode((string) $line->product_snapshot, true);
				$title = (is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id);
			?>
				<tr class="commerce2-quote-line">
					<td class="commerce2-line-item">
						<strong><?php echo hsc($title);?></strong>
						<?php if (!empty($line->configuration_code) && CbSettings::getInstance()->get('show_configuration_code') == '1') { ?>
							<div class="commerce2-line-code"><?php echo KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code');?>: <?php echo hsc($line->configuration_code);?></div>
						<?php } ?>
						<?php echo ConfigboxSelectionList::renderList(ConfigboxSelectionList::fromLineConfigs(isset($this->configsByLine[$line->id]) ? $this->configsByLine[$line->id] : array()),array('listClass' => 'commerce2-line-config'));?>
					</td>
					<td class="commerce2-line-qty" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo (int) $line->quantity;?></td>
					<?php if ($this->showPrices) { ?>
						<td class="commerce2-line-net" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_NET'));?>"><?php echo cbdocprice($line->line_total_net, $this->quote);?></td>
						<td class="commerce2-tax-rate" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX_RATE', 'Tax rate'));?>"><?php echo ($line->tax_rate !== null) ? cbtaxrate(round((float) $line->tax_rate, 2)) : '';?></td>
						<td class="commerce2-line-tax" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_TAX'));?>"><?php echo cbdocprice($line->tax_amount, $this->quote);?></td>
					<?php } ?>
				</tr>
			<?php } ?>
		</tbody>
		<?php if ($this->showPrices) { ?>
		<tfoot>
			<?php // A discount on the whole quote: the lines' sum, the discount, then the net it leaves (taxed per rate below)
			if ((float) $this->quote->total_discount != 0.0) { ?>
				<tr class="commerce2-quote-totals commerce2-quote-subtotal">
					<td colspan="3"></td>
					<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></td>
					<td class="commerce2-total-subtotal"><?php echo cbdocprice((float) $this->quote->total_net + (float) $this->quote->total_discount, $this->quote);?></td>
				</tr>
				<tr class="commerce2-quote-totals commerce2-quote-discount">
					<td colspan="3"></td>
					<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></td>
					<td class="commerce2-total-discount">-<?php echo cbdocprice($this->quote->total_discount, $this->quote);?></td>
				</tr>
			<?php } ?>
			<tr class="commerce2-quote-totals">
				<td colspan="3"></td>
				<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></td>
				<td class="commerce2-total-net"><?php echo cbdocprice($this->quote->total_net, $this->quote);?></td>
			</tr>
			<?php // The tax per frozen rate, the rate next to each amount; a tax-free quote keeps its one total row
			if (count($this->taxesByRate) > 0) { ?>
				<?php foreach ($this->taxesByRate as $tax) { ?>
					<tr class="commerce2-quote-totals commerce2-quote-tax-rate">
						<td colspan="3"></td>
						<td class="commerce2-total-label"><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate']));?></td>
						<td class="commerce2-total-tax"><?php echo cbdocprice($tax['amount'], $this->quote);?></td>
					</tr>
				<?php } ?>
			<?php } else { ?>
				<tr class="commerce2-quote-totals">
					<td colspan="3"></td>
					<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?></td>
					<td class="commerce2-total-tax"><?php echo cbdocprice($this->quote->total_tax, $this->quote);?></td>
				</tr>
			<?php } ?>
			<tr class="commerce2-quote-totals commerce2-quote-grand">
				<td colspan="3"></td>
				<td class="commerce2-total-label"><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></td>
				<td class="commerce2-total-gross"><strong><?php echo cbdocprice($this->quote->total_gross, $this->quote);?></strong></td>
			</tr>
		</tfoot>
		<?php } ?>
	</table>

	<?php if ($this->partnerEarnings) {
		$earnings = $this->partnerEarnings; ?>
		<form method="post" action="<?php echo hsc($this->urlSetCustomerPrices);?>" class="commerce2-partner-earnings" data-quote-form="prices"<?php echo $this->formAttributes;?>>
			<?php echo $this->tokenField;?>
			<h3><?php echo KText::_('COMMERCE2_PARTNER_EARNINGS_TITLE', 'Your price to the customer, and what you earn');?></h3>
			<p class="commerce2-partner-earnings-hint"><?php echo KText::_('COMMERCE2_PARTNER_EARNINGS_HINT', 'Only you see this. Enter what you charge your customer where it is more than our price - the customer copy of the quote then prints your prices.');?></p>
			<?php if (!$this->partnerMayChangePrices) { ?>
				<p class="commerce2-partner-earnings-hint commerce2-partner-prices-denied"><?php echo hsc(ConfigboxLinePrices::getPartnerRefusal());?></p>
			<?php } ?>
			<?php if ($this->canSetCustomerPrices) { ?>
				<p class="commerce2-partner-earnings-hint commerce2-partner-apply-hint"><?php echo KText::_('COMMERCE2_PARTNER_PRICES_APPLY_HINT', 'Change your prices, then press Apply - Enter works too. Leave a field empty to print our price.');?></p>
			<?php } ?>
			<p class="commerce2-form-summary" data-form-issues-summary hidden></p>
			<table class="commerce2-partner-earnings-table">
				<thead>
					<tr>
						<th><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_OUR_UNIT_PRICE', 'Our unit price');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission');?></th>
						<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_OVERAGE_SHARE', 'Your overage');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->lines as $line) {
						$snap = json_decode((string) $line->product_snapshot, true);
						$lineEarnings = isset($earnings['lines'][(int) $line->id]) ? $earnings['lines'][(int) $line->id] : null;
						if (!$lineEarnings) { continue; }
						$lineId = (int) $line->id; ?>
						<tr class="commerce2-partner-earnings-line" data-line-id="<?php echo $lineId;?>">
							<td class="commerce2-partner-line-item"><?php echo hsc((is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id));?> <span class="commerce2-partner-qty">× <?php echo (int) $line->quantity;?></span></td>
							<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_OUR_UNIT_PRICE', 'Our unit price'));?>"><?php echo cbdocprice(Commerce2QuoteService::effectiveUnitNet($line), $this->quote);?></td>
							<td class="num commerce2-partner-price-cell" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price'));?>">
								<?php if ($this->canSetCustomerPrices) { ?>
									<input type="text" inputmode="decimal" autocomplete="off" class="form-control commerce2-partner-price-input" name="<?php echo hsc(Commerce2CommissionService::customerPriceFieldName($lineId));?>" value="<?php echo hsc(Commerce2CommissionService::formatCustomerPriceInput($lineEarnings['customerUnitPriceNet']));?>" placeholder="<?php echo hsc(Commerce2CommissionService::formatCustomerPriceInput(Commerce2CommissionService::getCustomerPriceFloor($line, (string) $this->quote->currency)['unit']));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price'));?>"<?php echo $this->getCustomerPriceAttributes($line);?> />
								<?php } else { ?>
									<?php echo ($lineEarnings['customerUnitPriceNet'] !== null) ? cbdocprice($lineEarnings['customerUnitPriceNet'], $this->quote) : '—';?>
								<?php } ?>
								<?php $priceNote = $this->getCustomerPriceNote($line); ?>
								<div class="commerce2-partner-price-note" data-quote-part="price-note-<?php echo $lineId;?>"><?php echo hsc($priceNote);?></div>
							</td>
							<td class="num commerce2-partner-line-commission" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission'));?>" data-quote-part="commission-<?php echo $lineId;?>"><?php echo cbdocprice($lineEarnings['commission'], $this->quote);?> <span class="commerce2-partner-rate">(<?php echo hsc(rtrim(rtrim($lineEarnings['commissionPercent'], '0'), '.'));?> %)</span></td>
							<td class="num commerce2-partner-line-overage" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_OVERAGE_SHARE', 'Your overage'));?>" data-quote-part="overage-<?php echo $lineId;?>"><?php echo cbdocprice($lineEarnings['overage'], $this->quote);?> <span class="commerce2-partner-rate">(<?php echo hsc(rtrim(rtrim($lineEarnings['overagePercent'], '0'), '.'));?> %)</span></td>
						</tr>
					<?php } ?>
				</tbody>
				<tfoot data-quote-part="earnings-totals">
					<tr>
						<td colspan="3" class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOU_EARN', 'You earn on this quote');?></td>
						<td colspan="2" class="num"><strong class="commerce2-partner-earnings-total"><?php echo cbdocprice($earnings['total'], $this->quote);?></strong></td>
					</tr>
					<?php if ($earnings['customerTotalNet'] !== null) { ?>
						<tr>
							<td colspan="3" class="num"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TOTAL', 'Your customer pays, net');?></td>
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
					<button type="reset" class="btn btn-outline-secondary button-commerce2-reset-prices"><?php echo KText::_('COMMERCE2_PARTNER_PRICES_DISCARD', 'Discard changes');?></button>
					<button type="submit" class="btn btn-primary button-commerce2-set-customer-prices"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_PARTNER_PRICES_APPLY', 'Apply');?></button>
				</div>
			<?php } ?>
		</form>
	<?php } ?>

	<?php
	// An AI agent placed this as an order and the store looks at those before it accepts them.
	$storeApproval = ConfigboxAgentAccess::projectStoreApproval($this->quote);
	if ($storeApproval && $this->quote->status !== 'converted' && $storeApproval['status'] !== ConfigboxAgentAccess::STORE_APPROVED) { ?>
		<div class="commerce2-approval commerce2-store-approval commerce2-store-approval-<?php echo hsc($storeApproval['status']);?><?php echo ($storeApproval['status'] === ConfigboxAgentAccess::STORE_DECLINED) ? ' commerce2-approval-declined' : '';?>">
			<?php if ($storeApproval['status'] === ConfigboxAgentAccess::STORE_PENDING) { ?>
				<h2 class="commerce2-approval-title"><?php echo KText::_('AGENT_QUOTE_STORE_WAITING_TITLE', 'This order waits for our approval');?></h2>
				<p class="commerce2-approval-text"><?php echo hsc(sprintf(KText::_('AGENT_QUOTE_STORE_WAITING_TEXT', 'Your AI assistant %s placed it. We look at every order an AI assistant places before we accept it - it is not ordered yet. We will write to you as soon as it is decided.'), ConfigboxAgentAccess::getAgentLabel($this->quote)));?></p>
				<?php $requested = ConfigboxCommerce2Mandate::describeRequest(isset($storeApproval['requestedAt']) ? $storeApproval['requestedAt'] : '');
				if ($requested !== '') { ?><p class="commerce2-approval-requested commerce2-store-approval-requested"><?php echo hsc($requested);?></p><?php } ?>
			<?php } else { ?>
				<h2 class="commerce2-approval-title"><?php echo KText::_('AGENT_QUOTE_STORE_DECLINED_TITLE', 'We did not accept this order');?></h2>
				<p class="commerce2-approval-text"><?php echo hsc(sprintf(KText::_('AGENT_QUOTE_STORE_DECLINED_TEXT', 'Your AI assistant %s placed it and we declined it. Nothing was ordered. The quote is still yours - you can order it yourself.'), ConfigboxAgentAccess::getAgentLabel($this->quote)));?></p>
				<?php if (!empty($storeApproval['note'])) { ?><p class="commerce2-approval-note"><?php echo nl2br(hsc($storeApproval['note']));?></p><?php } ?>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->approval && $this->quote->status !== 'converted') { ?>
		<div class="commerce2-approval commerce2-approval-<?php echo hsc($this->approval['status']);?>">
			<?php if ($this->approval['status'] === 'pending') { ?>
				<h2 class="commerce2-approval-title"><?php echo KText::_('COMMERCE2_APPROVAL_WAITING_TITLE', 'This order waits for an approval');?></h2>
				<p class="commerce2-approval-text">
					<?php echo hsc(sprintf(KText::_('COMMERCE2_APPROVAL_WAITING_TEXT', '%s wants to order this. It is above the limit of %s net, so somebody has to approve it first.'), $this->approval['requestedBy'] ? $this->approval['requestedBy']['name'] : '', cbdocprice((float) $this->approval['limitNet'])));?>
				</p>
				<?php $requested = ConfigboxCommerce2Mandate::describeRequest($this->approval['requestedAt'], $this->approval['requestedBy'] ? $this->approval['requestedBy']['name'] : '');
				if ($requested !== '') { ?><p class="commerce2-approval-requested"><?php echo hsc($requested);?></p><?php } ?>
				<?php if (!empty($this->approval['note'])) { ?><p class="commerce2-approval-note"><?php echo hsc($this->approval['note']);?></p><?php } ?>
				<?php if ($this->canDecideApproval) { ?>
					<form method="post" action="<?php echo hsc($this->urlDecideApproval);?>" class="commerce2-approval-form" data-quote-form="approval"<?php echo $this->formAttributes;?>>
						<?php echo $this->tokenField;?>
						<p class="commerce2-form-summary" data-form-issues-summary hidden></p>
						<label class="commerce2-approval-note-label"><?php echo KText::_('COMMERCE2_APPROVAL_NOTE', 'A note for your colleague (optional)');?>
							<input type="text" class="form-control" name="decision_note" maxlength="500" />
						</label>
						<button type="submit" name="decision" value="approve" class="btn btn-primary button-commerce2-approve"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_APPROVAL_APPROVE', 'Approve and order');?></button>
						<button type="submit" name="decision" value="decline" class="btn btn-outline-secondary button-commerce2-decline"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_APPROVAL_DECLINE', 'Decline');?></button>
					</form>
				<?php } else { ?>
					<p class="commerce2-approval-blocker"><?php echo hsc($this->approvalBlocker);?></p>
				<?php } ?>
			<?php } elseif ($this->approval['status'] === 'declined') { ?>
				<h2 class="commerce2-approval-title"><?php echo KText::_('COMMERCE2_APPROVAL_DECLINED_TITLE', 'The approval was declined');?></h2>
				<p class="commerce2-approval-text">
					<?php echo hsc(!empty($this->approval['decidedBy']) ? $this->approval['decidedBy']['name'] : '');?><?php if (!empty($this->approval['decisionNote'])) { ?>: <?php echo hsc($this->approval['decisionNote']);?><?php } ?>
				</p>
			<?php } ?>
		</div>
	<?php } ?>

	<div class="commerce2-quote-detail-actions">
		<?php if ($this->canAccept) {
			$quoteId = (int) $this->quote->id; ?>
			<form method="post" action="<?php echo hsc($this->urlAccept);?>" class="commerce2-accept-form" data-quote-form="accept" data-details-url="<?php echo hsc($this->urlSaveDetails);?>"<?php echo $this->formAttributes;?>>
				<?php echo $this->tokenField;?>
				<p class="commerce2-form-summary" data-form-issues-summary hidden></p>
				<div class="commerce2-accept-field commerce2-accept-reference">
					<label for="commerce2-customer-reference-<?php echo $quoteId;?>"><?php echo KText::_('COMMERCE2_STORE_YOUR_ORDER_REFERENCE', 'Your order reference (optional)');?></label>
					<div class="commerce2-accept-control">
						<input type="text" class="form-control" id="commerce2-customer-reference-<?php echo $quoteId;?>" name="customer_reference" maxlength="<?php echo Commerce2QuoteService::REFERENCE_MAX_LENGTH;?>" autocomplete="off" data-autosave="1" value="<?php echo hsc((string) $this->quote->customer_reference);?>" />
						<?php echo $saveState;?>
					</div>
				</div>
				<div class="commerce2-accept-field commerce2-accept-cost-center">
					<label for="commerce2-cost-center-<?php echo $quoteId;?>"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER_OPTIONAL', 'Cost centre (optional)');?></label>
					<div class="commerce2-accept-control">
						<input type="text" class="form-control" id="commerce2-cost-center-<?php echo $quoteId;?>" name="cost_center" maxlength="<?php echo Commerce2QuoteService::COST_CENTER_MAX_LENGTH;?>" autocomplete="off" data-autosave="1" value="<?php echo hsc((string) $this->quote->cost_center);?>" />
						<?php echo $saveState;?>
					</div>
				</div>
				<button type="submit" class="btn btn-primary button-commerce2-accept-quote"><span class="c2p-spinner" aria-hidden="true"></span><?php echo $this->mandateExcess ? KText::_('COMMERCE2_APPROVAL_ASK', 'Ask for approval') : hsc($this->acceptLabel);?></button>
				<?php if ($this->acceptForCustomer && !$this->mandateExcess) { ?>
					<p class="commerce2-accept-partner-hint"><?php echo KText::_('COMMERCE2_PARTNER_ACCEPT_HINT', 'Did your customer accept your offer? This places a binding order with us at our prices to you, and your deal counts as won.');?></p>
				<?php } ?>
				<?php if ($this->mandateExcess) { ?>
					<p class="commerce2-accept-needs-approval"><?php echo hsc($this->mandateExcess['text']);?> <?php echo KText::_('COMMERCE2_APPROVAL_WILL_WAIT', 'Your order will wait until somebody has approved it.');?></p>
				<?php } ?>
			</form>
		<?php } elseif ($this->acceptBlocker !== '' && $this->quote->status !== 'converted') { ?>
			<p class="commerce2-accept-blocker<?php echo $this->isExpired ? ' alert alert-warning commerce2-accept-blocker-expired' : '';?>"><?php echo hsc($this->acceptBlocker);?></p>
		<?php } ?>
		<?php // Under the page only the way back; what can be done with the quote is in the bar above the title. ?>
		<div class="commerce2-doc-buttons">
			<a class="btn btn-outline-secondary commerce2-back-link button-commerce2-quote-back" href="<?php echo hsc($this->urlBack);?>"><?php echo hsc($this->labelBack);?></a>
		</div>
	</div>

	<?php if ($this->canAmend || $this->canCopy) { ?>
	<script>
	// Amend and Copy rebuild every line in a new cart - a moment's work: say it is running, and do not let it be sent twice.
	(function () {
		document.querySelectorAll('.commerce2-busy-form').forEach((form) => {
			if (form.dataset.busyBound) { return; }
			form.dataset.busyBound = '1';
			form.addEventListener('submit', () => {
				const button = form.querySelector('button[type="submit"]');
				button.querySelector('.spinner-border').classList.remove('d-none');
				window.setTimeout(() => { button.disabled = true; }, 0);
			});
		});
	})();
	</script>
	<?php } ?>

</div>
