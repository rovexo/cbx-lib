<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuote */

// What is quoted, above the record's form. For a quote that waits for its prices this is also where
// they are released: one net unit price per line, prefilled with what the calculation says.
if ($this->quote) {
	$quote = $this->quote;
	$formId = 'cb-quote-release-'.(int) $quote['quoteId'];
	?>
	<div class="card mb-3 cb-quote-summary<?php echo $this->awaitsRelease ? ' cb-quote-awaits-release' : '';?>">
		<div class="card-body">

			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<h2 class="h5 m-0"><?php echo hsc($quote['quoteNumber']);?></h2>
				<?php if ($this->isPartnerQuote) { ?>
					<span class="badge text-bg-primary cb-quote-kind cb-quote-kind-partner"><?php echo KText::_('QUOTE_KIND_PARTNER', 'Sales partner quote');?></span>
				<?php } else { ?>
					<span class="badge text-bg-secondary cb-quote-kind cb-quote-kind-direct"><?php echo KText::_('QUOTE_KIND_DIRECT', 'Direct customer quote');?></span>
				<?php } ?>
				<?php if (in_array($quote['status'], array(Commerce2QuoteService::DECLINE_FINAL, Commerce2QuoteService::DECLINE_RETURN), true)) { ?>
					<span class="badge <?php echo ($quote['status'] === Commerce2QuoteService::DECLINE_RETURN) ? 'text-bg-warning' : 'text-bg-danger';?> cb-quote-status-badge"><?php echo hsc(ConfigboxCommerceEnums::quoteStatus()[$quote['status']] ?? $quote['status']);?></span>
				<?php } ?>
				<?php if ($this->awaitsRelease) { ?>
					<span class="badge text-bg-warning"><?php echo KText::_('COMMERCE2_QUOTE_STATUS_REQUESTED', 'Price requested');?></span>
				<?php } ?>
				<?php if (!empty($quote['expired'])) { ?>
					<span class="badge text-bg-danger cb-quote-expired-badge"><?php echo hsc(!empty($quote['validUntil']) ? sprintf(KText::_('COMMERCE2_QUOTE_EXPIRED_ON', 'Expired on %s'), KenedoTimeHelper::getFormattedOnly($quote['validUntil'], 'date')) : KText::_('COMMERCE2_QUOTE_STATUS_EXPIRED'));?></span>
				<?php } ?>
				<?php if (!empty($quote['placedByAgent'])) { ?>
					<span class="badge text-bg-info cb-quote-by-agent"><?php echo hsc(sprintf(KText::_('AGENT_DOC_BY_AGENT', 'By an AI agent: %s'), $quote['placedByAgent']));?></span>
				<?php } ?>
				<?php if (!empty($quote['storeApproval'])) {
					$storeStatus = $quote['storeApproval']['status']; ?>
					<?php if ($storeStatus === ConfigboxAgentAccess::STORE_PENDING) { ?>
						<a class="badge text-bg-warning text-decoration-none ajax-target-link cb-quote-store-approval" href="<?php echo KLink::getRoute(ConfigboxAgentAccess::getOrderQueueLink(), false);?>"><?php echo KText::_('AGENT_ORDER_STATUS_WAITING', 'Waiting for your approval');?></a>
					<?php } elseif ($storeStatus === ConfigboxAgentAccess::STORE_DECLINED) { ?>
						<span class="badge text-bg-secondary cb-quote-store-approval"><?php echo KText::_('AGENT_ORDER_STATUS_DECLINED', 'Agent order declined');?></span>
					<?php } else { ?>
						<span class="badge text-bg-success cb-quote-store-approval"><?php echo KText::_('AGENT_ORDER_STATUS_APPROVED', 'Agent order approved');?></span>
					<?php } ?>
				<?php } ?>
				<?php
				// What AI assistants did for this quote - everything that led to it, and what was done to it.
				$agentEntries = ConfigboxAgentLogHelper::countLedTo('quote', (int) $this->record->id);
				if ($agentEntries) { ?>
					<a class="btn btn-sm btn-outline-secondary ms-auto ajax-target-link cb-quote-agent-activity" href="<?php echo hsc(KLink::getRoute(ConfigboxAgentLogHelper::getAdminLink(array('ledto' => 'quote:'.(int) $this->record->id)), false));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?> <span class="badge text-bg-secondary"><?php echo (int) $agentEntries;?></span></a>
				<?php } ?>
				<div class="d-flex flex-wrap gap-2 <?php echo $agentEntries ? '' : 'ms-auto';?> cb-quote-pdf-buttons">
					<?php if ($this->urlPdfCustomer) { ?>
						<a class="btn btn-primary cb-quote-pdf-customer" href="<?php echo $this->urlPdfCustomer;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf-o me-1" aria-hidden="true"></span><?php echo KText::_('QUOTE_PDF_FOR_END_CUSTOMER', 'PDF for the end customer');?></a>
						<a class="btn btn-primary cb-quote-pdf" href="<?php echo $this->urlPdf;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf-o me-1" aria-hidden="true"></span><?php echo KText::_('QUOTE_PDF_FOR_SALES_PARTNER', 'PDF for the sales partner');?></a>
					<?php } else { ?>
						<a class="btn btn-primary cb-quote-pdf" href="<?php echo $this->urlPdf;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf-o me-1" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_QUOTE_OPEN_PDF', 'Open PDF');?></a>
					<?php } ?>
				</div>
			</div>

			<?php
			// Since when it waits for an approval - the customer's company's or the store's own.
			$approvalWaits = array();
			if (!empty($quote['approval']) && $quote['approval']['status'] === 'pending' && $quote['status'] !== 'converted') {
				$approvalWaits['cb-quote-company-approval-requested'] = KText::_('COMMERCE2_QUOTE_WAITS_FOR_COMPANY_APPROVAL', 'Waits for an approval in the customer\'s company').'. '
					.ConfigboxCommerce2Mandate::describeRequest($quote['approval']['requestedAt'], $quote['approval']['requestedBy'] ? $quote['approval']['requestedBy']['name'] : '');
			}
			if (!empty($quote['storeApproval']) && $quote['storeApproval']['status'] === ConfigboxAgentAccess::STORE_PENDING && !empty($quote['storeApproval']['requestedAt'])) {
				$approvalWaits['cb-quote-store-approval-requested'] = KText::_('AGENT_ORDER_STATUS_WAITING', 'Waiting for your approval').'. '
					.ConfigboxCommerce2Mandate::describeRequest($quote['storeApproval']['requestedAt']);
			}
			foreach ($approvalWaits as $class => $text) { ?>
				<div class="small text-body-secondary mb-2 <?php echo $class;?>"><?php echo hsc($text);?></div>
			<?php } ?>

			<?php
			// Who it is for, the sales partner and its terms, and the quote's dates - in the reader's zone.
			$factList = function(array $facts) {
				foreach ($facts as $label => $text) { ?>
					<div class="col-sm-5 text-body-secondary"><?php echo hsc($label);?></div>
					<div class="col-sm-7"><?php echo nl2br(hsc($text));?></div>
				<?php }
			};
			?>
			<div class="row g-3 small mb-3 cb-quote-parties">
				<div class="col-lg-4">
					<div class="border rounded p-2 h-100 cb-quote-customer-details">
						<div class="fw-semibold mb-1"><?php echo KText::_('COMMERCE2_DOC_LABEL_CUSTOMER');?></div>
						<?php if ($this->customerFacts) { ?>
							<div class="row g-1"><?php $factList($this->customerFacts);?></div>
						<?php } elseif (!empty($quote['customerUndisclosed'])) { ?>
							<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_UNDISCLOSED', 'Not disclosed by the sales partner');?></div>
						<?php } else { ?>
							<div class="text-body-secondary">—</div>
						<?php } ?>
					</div>
				</div>
				<div class="col-lg-4">
					<div class="border rounded p-2 h-100 cb-quote-partner-details">
						<?php if ($this->isPartnerQuote) { ?>
							<div class="fw-semibold mb-1"><?php echo KText::_('QUOTE_FACT_PARTNER', 'Sales partner');?></div>
							<div class="row g-1"><?php $factList($this->partnerFacts);?></div>
							<?php if ($this->dealFacts) { ?>
								<div class="border-top mt-2 pt-2 cb-quote-deal" data-deal-status="<?php echo hsc($this->dealStatus);?>">
									<div class="fw-semibold mb-1"><?php echo KText::_('QUOTE_DEAL_TITLE', 'The partner\'s deal with its customer');?></div>
									<div class="row g-1"><?php $factList($this->dealFacts);?></div>
									<div class="text-body-secondary mt-1"><?php echo KText::_('QUOTE_DEAL_HINT', 'The sales partner keeps this up to date in its area. It does not change the quote.');?></div>
								</div>
							<?php } ?>
						<?php } else { ?>
							<div class="fw-semibold mb-1"><?php echo KText::_('QUOTE_KIND_DIRECT', 'Direct customer quote');?></div>
							<div class="text-body-secondary"><?php echo KText::_('QUOTE_KIND_DIRECT_HINT', 'The customer asked for this quote themselves - no sales partner is involved.');?></div>
						<?php } ?>
					</div>
				</div>
				<div class="col-lg-4">
					<div class="border rounded p-2 h-100 cb-quote-dates">
						<div class="fw-semibold mb-1"><?php echo KText::_('QUOTE_DATES', 'Dates');?></div>
						<div class="row g-1">
							<?php foreach ($this->dateFacts as $fact) { ?>
								<div class="col-sm-5 text-body-secondary"><?php echo hsc($fact['label']);?></div>
								<div class="col-sm-7 <?php echo $fact['class'];?>"><?php echo hsc($fact['text']);?></div>
							<?php } ?>
						</div>
					</div>
				</div>
			</div>

			<div class="row g-3 small mb-3">
				<div class="col-md-4">
					<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_DOC_LABEL_AUTHOR');?></div>
					<div><?php echo hsc($quote['raisedBy'] ? $quote['raisedBy']['name'] : '—');?></div>
					<?php if ($quote['raisedBy'] && !empty($quote['raisedBy']['company'])) { ?><div class="cb-quote-sales-partner"><?php echo hsc($quote['raisedBy']['company']);?></div><?php } ?>
				</div>
				<div class="col-md-4">
					<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_DOC_LABEL_CUSTOMER');?></div>
					<?php if ($quote['customerUndisclosed']) { ?>
						<div class="cb-quote-customer-undisclosed"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_UNDISCLOSED', 'Not disclosed by the sales partner');?></div>
					<?php } else { ?>
						<div><?php echo hsc($quote['customer'] ? $quote['customer']['name'] : '—');?></div>
					<?php } ?>
					<?php if (!empty($quote['customerReference'])) { ?><div><?php echo KText::_('COMMERCE2_QUOTE_LABEL_REFERENCE', 'Reference');?>: <?php echo hsc($quote['customerReference']);?></div><?php } ?>
				</div>
				<div class="col-md-4">
					<?php if (!empty($quote['note'])) { ?>
						<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_BUYER_NOTE', 'Note from the buyer');?></div>
						<div class="cb-quote-buyer-note"><?php echo nl2br(hsc($quote['note']));?></div>
					<?php } ?>
					<?php if ($this->storeMessage !== '') { ?>
						<div class="text-body-secondary"><?php echo hsc($this->storeMessageLabel);?></div>
						<div class="cb-quote-store-message mb-2"><?php echo nl2br(hsc($this->storeMessage));?></div>
					<?php } ?>
					<?php if (!empty($quote['storeApproval']['note'])) { ?>
						<div class="text-body-secondary"><?php echo KText::_('AGENT_ORDER_YOUR_MESSAGE', 'Your message with the decision');?></div>
						<div class="cb-quote-store-approval-note"><?php echo nl2br(hsc($quote['storeApproval']['note']));?></div>
					<?php } ?>
				</div>
			</div>

			<?php
			// The prices: released with the panel below on a quote that waits for them, saved on their own
			// (Save prices) on any open quote - while the store lets staff set their own (ConfigboxLinePrices).
			$priceForm = ($this->awaitsRelease || $this->maySetPrices);
			$editable = ($this->maySetPrices && ConfigboxLinePrices::staffMaySetPrices());
			?>
			<?php if ($priceForm) { ?>
				<form method="post" action="<?php echo $this->awaitsRelease ? $this->urlRelease : $this->urlSetPrices;?>" id="<?php echo $formId;?>" class="<?php echo $this->awaitsRelease ? 'cb-quote-release-form' : 'cb-quote-prices-form';?>">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="id" value="<?php echo (int) $quote['quoteId'];?>" />
			<?php } ?>

<?php // The store's own prices below the list price: allowed, and said wherever the store looks at them.
			$belowList = ConfigboxLinePrices::getBelowListLines((int) $quote['quoteId']);
			if ($belowList) { ?>
				<div class="alert alert-warning cb-quote-below-list below-list-warning" role="status">
					<div class="fw-semibold"><?php echo KText::_('LINE_PRICES_BELOW_LIST_TITLE', 'Below the list price');?></div>
					<ul class="mb-0">
						<?php foreach (ConfigboxLinePrices::describeBelowList($belowList, (string) $quote['currency']) as $sentence) { ?>
							<li><?php echo hsc($sentence);?></li>
						<?php } ?>
					</ul>
				</div>
			<?php } ?>

			<table class="table table-sm align-middle mb-3 cb-quote-lines">
				<thead>
					<tr>
						<th scope="col"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
						<th scope="col" class="text-end" style="width: 5rem;"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
						<th scope="col" class="text-end" style="width: 9rem;"><?php echo KText::_('LINE_PRICES_LIST_UNIT', 'List price, net');?></th>
						<th scope="col" class="text-end" style="width: 15rem;"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?> (<?php echo hsc($quote['currency']);?>)</th>
						<th scope="col" class="text-end" style="width: 9rem;"><?php echo KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($quote['lines'] as $line) {
						$lineRow = isset($this->lineRows[(int) $line['lineId']]) ? $this->lineRows[(int) $line['lineId']] : null;
						$listUnit = $lineRow ? Commerce2QuoteService::decimal($lineRow->unit_price_net) : '';
						$own = ($lineRow && $lineRow->price_override_net !== null);
						$fieldId = $formId.'-'.(int) $line['lineId']; ?>
						<tr class="cb-quote-line<?php echo $own ? ' cb-quote-line-own' : '';?>">
							<td>
								<div class="fw-semibold"><?php echo hsc($line['title']);?></div>
								<?php if (!empty($line['configurationCode'])) { ?>
									<div class="small cb-quote-line-code"><?php echo KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code');?>: <?php echo hsc($line['configurationCode']);?></div>
								<?php } ?>
								<?php echo ConfigboxSelectionList::renderList(array_map(function($selection) {
									return array('label' => $selection['question'], 'valueHtml' => hsc($selection['value']));
								}, $line['selections']), array('listClass' => 'list-unstyled small text-body-secondary mb-0'));?>
								<?php if ($lineRow && $lineRow->partner_unit_price_net !== null) { ?>
									<div class="small text-body-secondary cb-quote-line-partner-price"><?php echo hsc(sprintf(KText::_('LINE_PRICES_PARTNER_CHARGES', 'The sales partner charges its customer %s'), Commerce2QuoteService::decimal($lineRow->partner_unit_price_net).' '.$quote['currency']));?></div>
								<?php } ?>
							</td>
							<td class="text-end"><?php echo (int) $line['quantity'];?></td>
							<td class="text-end text-body-secondary cb-quote-line-list-price"><?php echo hsc($listUnit);?></td>
							<td class="text-end">
								<?php if ($editable || ($this->awaitsRelease && ConfigboxLinePrices::staffMaySetPrices())) { ?>
									<div class="d-flex justify-content-end align-items-center gap-1">
										<label class="visually-hidden" for="<?php echo $fieldId;?>"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?></label>
										<button type="button" class="btn btn-link btn-sm p-0 text-nowrap cb-quote-reset-list"<?php echo $own ? '' : ' hidden';?>><?php echo KText::_('LINE_PRICES_RESET', 'Back to the list price');?></button>
										<input type="text" inputmode="decimal" class="form-control form-control-sm text-end cb-quote-unit-price" style="max-width: 8rem;"
										       id="<?php echo $fieldId;?>"
										       name="<?php echo hsc(ConfigboxLinePrices::fieldName((int) $line['lineId']));?>"
										       data-list-price="<?php echo hsc($listUnit);?>"
										       value="<?php echo hsc($line['unitPriceNet']);?>" />
									</div>
								<?php } else { ?>
									<?php echo hsc($line['unitPriceNet']);?>
								<?php } ?>
								<?php if ($own) { ?>
									<div class="small text-body-secondary cb-quote-line-own-note"><?php echo hsc(((float) $lineRow->price_override_net < (float) $lineRow->unit_price_net) ? KText::_('LINE_PRICES_OWN_BELOW_LIST', 'Own price, below the list price') : KText::_('LINE_PRICES_OWN', 'Own price'));?><?php echo !empty($lineRow->approver_price_by_user_id) ? ' · '.hsc(ConfigboxQuotePricing::getUserName($lineRow->approver_price_by_user_id)) : '';?></div>
								<?php } ?>
							</td>
							<td class="text-end cb-quote-line-total"><?php echo hsc($line['lineTotalNet']);?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>

			<?php if ($priceForm) { ?>
					<div class="d-flex flex-wrap align-items-end gap-3">
						<?php if ($editable) { ?>
							<div>
								<label class="form-label small mb-1" for="<?php echo $formId;?>-discount"><?php echo KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote');?> (%)</label>
								<input type="text" inputmode="decimal" class="form-control form-control-sm cb-quote-discount-pct" style="max-width: 7rem;" id="<?php echo $formId;?>-discount" name="discount_pct" value="<?php echo ($this->row && $this->row->discount_pct !== null) ? hsc(rtrim(rtrim(Commerce2QuoteService::decimal($this->row->discount_pct), '0'), '.')) : '';?>" />
							</div>
						<?php } ?>
						<?php if ($this->awaitsRelease) { ?>
							<div>
								<label class="form-label small mb-1" for="<?php echo $formId;?>-valid"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL');?></label>
								<input type="date" class="form-control form-control-sm cb-quote-valid-until" id="<?php echo $formId;?>-valid" name="valid_until" value="<?php echo hsc($this->suggestedValidUntil);?>" />
							</div>
							<button type="submit" class="btn btn-primary btn-sm cb-quote-release-button">
								<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
								<?php echo KText::_('COMMERCE2_QUOTE_RELEASE_BUTTON', 'Release prices to the customer');?>
							</button>
							<div class="small text-body-secondary flex-grow-1"><?php echo KText::_('COMMERCE2_QUOTE_RELEASE_HINT', 'The customer sees no prices until you release them. The prices shown are what the product calculates - change any of them to quote a different price.');?></div>
						<?php } else { ?>
							<button type="submit" class="btn btn-primary btn-sm cb-quote-save-prices">
								<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
								<?php echo KText::_('LINE_PRICES_SAVE', 'Save prices');?>
							</button>
							<div class="small text-body-secondary flex-grow-1"><?php echo KText::_('LINE_PRICES_HINT', 'Change a unit price to quote your own; the list price stays next to it. A discount is a percentage of the lines\' net. The customer sees the new prices as soon as you save them.');?></div>
						<?php } ?>
					</div>
				</form>
				<script>
				// Saving takes a moment (totals and taxes are rebuilt): show that it is running, and do not let it be sent twice.
				(function () {
					const form = document.getElementById(<?php echo json_encode($formId);?>);
					if (!form) { return; }
					form.addEventListener('submit', function () {
						const button = form.querySelector('.cb-quote-release-button, .cb-quote-save-prices');
						button.querySelector('.spinner-border').classList.remove('d-none');
						window.setTimeout(function () { button.disabled = true; }, 0);
					});
				})();
				</script>
			<?php } ?>

			<?php if ($this->awaitsRelease) { ?>
				<?php $declineId = 'cb-quote-decline-'.(int) $quote['quoteId']; ?>
				<form method="post" action="<?php echo $this->urlDecline;?>" id="<?php echo $declineId;?>" class="mt-3 pt-3 border-top cb-quote-decline-form">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="id" value="<?php echo (int) $quote['quoteId'];?>" />
					<div class="fw-semibold small mb-1"><?php echo KText::_('QUOTE_DECLINE_HEADING', 'Or answer without prices');?></div>
					<label class="form-label small mb-1" for="<?php echo $declineId;?>-message"><?php echo KText::_('QUOTE_DECLINE_MESSAGE', 'Message to the customer');?></label>
					<textarea class="form-control form-control-sm mb-2 cb-quote-decline-message" id="<?php echo $declineId;?>-message" name="store_message" rows="3" required></textarea>
					<div class="d-flex flex-wrap align-items-center gap-2">
						<button type="submit" name="outcome" value="returned" class="btn btn-outline-warning btn-sm cb-quote-return-button">
							<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
							<?php echo KText::_('QUOTE_RETURN_BUTTON', 'Return for changes');?>
						</button>
						<button type="submit" name="outcome" value="declined" class="btn btn-outline-danger btn-sm cb-quote-decline-button">
							<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
							<?php echo KText::_('QUOTE_DECLINE_BUTTON', 'Decline');?>
						</button>
						<div class="small text-body-secondary flex-grow-1"><?php echo KText::_('QUOTE_DECLINE_HINT', 'The customer gets your message by e-mail and sees it on the quote. Returned, they can amend the quote and ask again; declined is final - they can only copy it into a new request.');?></div>
					</div>
				</form>
				<script>
				// The answer takes a moment (the customer is e-mailed): show it is running, and do not let it be sent twice.
				(function () {
					const form = document.getElementById(<?php echo json_encode($declineId);?>);
					if (!form) { return; }
					form.addEventListener('submit', function (event) {
						const message = form.querySelector('.cb-quote-decline-message');
						if (message.value.trim() === '') {
							event.preventDefault();
							message.classList.add('is-invalid');
							message.focus();
							return;
						}
						const button = event.submitter || form.querySelector('.cb-quote-decline-button');
						button.querySelector('.spinner-border').classList.remove('d-none');
						window.setTimeout(function () { form.querySelectorAll('button[type=submit]').forEach(function (each) { each.disabled = true; }); }, 0);
					});
				})();
				</script>
			<?php } ?>
			<?php if ($this->releaseLocked) { ?>
				<div class="alert alert-secondary py-2 px-3 mb-0 small cb-quote-release-locked" role="note">
					<?php echo KText::_('COMMERCE2_QUOTE_RELEASE_LOCKED', 'This quote waits for its prices. The customer sees none until they are released.');?>
					<?php echo hsc(ConfigboxCommerce2ManagerScope::getLockedHint());?>
				</div>
			<?php } elseif (!$this->awaitsRelease && $quote['pricesReleased']) { ?>
				<div class="d-flex justify-content-end small gap-4 cb-quote-totals">
					<?php if ((float) $quote['totals']['discount'] != 0.0) { ?>
						<div class="cb-quote-discount"><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?>: <strong>-<?php echo hsc($quote['totals']['discount'].' '.$quote['currency']);?></strong></div>
					<?php } ?>
					<div><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?>: <strong><?php echo hsc($quote['totals']['net'].' '.$quote['currency']);?></strong></div>
					<?php if (!empty($quote['totals']['taxes'])) { ?>
						<?php foreach ($quote['totals']['taxes'] as $tax) { ?>
							<div class="cb-quote-tax-rate"><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate']));?>: <strong><?php echo hsc($tax['amount'].' '.$quote['currency']);?></strong></div>
						<?php } ?>
					<?php } else { ?>
						<div><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?>: <strong><?php echo hsc($quote['totals']['tax'].' '.$quote['currency']);?></strong></div>
					<?php } ?>
					<div><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?>: <strong><?php echo hsc($quote['totals']['gross'].' '.$quote['currency']);?></strong></div>
				</div>
				<?php $taxTreatment = ConfigboxTaxTreatment::forQuote((int) $quote['quoteId']); ?>
				<?php if ($taxTreatment->kind !== '') { ?>
				<div class="d-flex justify-content-end small gap-2 mt-1 text-body-secondary cb-quote-tax-treatment" data-tax-treatment="<?php echo hsc($taxTreatment->kind);?>">
					<span><?php echo KText::_('TAX_TREATMENT_LABEL', 'VAT');?>: <span class="text-body"><?php echo hsc($taxTreatment->label);?></span></span>
					<?php if ($taxTreatment->buyerVatId !== '') { ?><span><?php echo hsc(sprintf(KText::_('TAX_TREATMENT_CUSTOMER_VAT_ID', 'Customer VAT ID %s'), $taxTreatment->buyerVatId));?></span><?php } ?>
				</div>
				<?php } ?>
				<?php if (!empty($this->partnerEarnings)) { $earnings = $this->partnerEarnings; ?>
					<div class="d-flex justify-content-end small gap-4 mt-2 pt-2 border-top text-body-secondary cb-quote-partner-earnings">
						<div><?php echo KText::_('COMMERCE2_PARTNER_EARNS', 'The sales partner earns');?>: <strong class="text-body"><?php echo hsc($earnings['total'].' '.$earnings['currency']);?></strong></div>
						<div><?php echo KText::_('COMMERCE2_LABEL_COMMISSION_TOTAL', 'Commission');?>: <?php echo hsc($earnings['commission']);?></div>
						<div><?php echo KText::_('COMMERCE2_LABEL_OVERAGE_SHORT', 'Overage share');?>: <?php echo hsc($earnings['overage']);?></div>
						<?php if ($earnings['customerTotalNet'] !== null) { ?>
							<div><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_PAYS', 'Its customer pays, net');?>: <?php echo hsc($earnings['customerTotalNet']);?></div>
						<?php } ?>
					</div>
				<?php } ?>
			<?php } ?>

			<?php if ($this->detail) {
				$noteId = 'cb-quote-internal-note-form-'.(int) $quote['quoteId']; ?>
				<form method="post" action="<?php echo $this->urlInternalNote;?>" id="<?php echo $noteId;?>" class="mt-3 pt-3 border-top cb-quote-internal-note-form">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="id" value="<?php echo (int) $quote['quoteId'];?>" />
					<label class="form-label small fw-semibold mb-1" for="cb-quote-internal-note"><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></label>
					<div class="small text-body-secondary mb-1"><?php echo KText::_('QUOTE_INTERNAL_NOTE_HINT', 'Only your store\'s people see this note - never the customer or the sales partner.');?></div>
					<textarea class="form-control form-control-sm mb-2" id="cb-quote-internal-note" name="internal_note" rows="3"><?php echo hsc($this->detail['internalNote']);?></textarea>
					<div class="d-flex flex-wrap align-items-center gap-2">
						<button type="submit" class="btn btn-outline-secondary btn-sm cb-quote-internal-note-save">
							<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
							<?php echo KText::_('QUOTE_INTERNAL_NOTE_SAVE', 'Save note');?>
						</button>
						<?php if (!empty($this->detail['internalNoteAt'])) { ?>
							<span class="small text-body-secondary cb-quote-internal-note-meta"><?php echo hsc(sprintf(KText::_('QUOTE_INTERNAL_NOTE_CHANGED', 'Last changed %s by %s'), KenedoTimeHelper::getFormatted((string) $this->detail['internalNoteAt']), ($this->detail['internalNoteBy'] !== '') ? $this->detail['internalNoteBy'] : '—'));?></span>
						<?php } ?>
					</div>
				</form>
				<script>
				(function () {
					const form = document.getElementById(<?php echo json_encode($noteId);?>);
					if (!form) { return; }
					form.addEventListener('submit', function () {
						const button = form.querySelector('.cb-quote-internal-note-save');
						button.querySelector('.spinner-border').classList.remove('d-none');
						window.setTimeout(function () { button.disabled = true; }, 0);
					});
				})();
				</script>

				<?php if (!empty($this->detail['revisions'])) { ?>
					<details class="mt-3 pt-3 border-top small cb-quote-revisions">
						<summary class="fw-semibold"><?php echo hsc(sprintf(KText::_('QUOTE_REVISIONS', 'Earlier versions %s'), '('.count($this->detail['revisions']).')'));?></summary>
						<?php foreach ($this->detail['revisions'] as $revision) { ?>
							<div class="border rounded p-2 mt-2 cb-quote-revision-entry">
								<div class="fw-semibold"><?php echo hsc(KText::_('QUOTE_REVISION', 'Revision').' '.(int) $revision['revision']);?>
									<?php if (!empty($revision['requestedAt'])) { ?>· <span class="fw-normal"><?php echo hsc(KText::_('QUOTE_DATE_REQUESTED', 'Prices requested').' '.KenedoTimeHelper::getFormatted((string) $revision['requestedAt']));?></span><?php } ?>
									<?php if (!empty($revision['declinedAt'])) { ?>· <span class="fw-normal"><?php echo hsc((ConfigboxCommerceEnums::quoteStatus()[$revision['status']] ?? $revision['status']).' '.KenedoTimeHelper::getFormatted((string) $revision['declinedAt']).($revision['declinedBy'] !== '' ? ' · '.$revision['declinedBy'] : ''));?></span><?php } ?>
								</div>
								<?php if ($revision['storeMessage'] !== null) { ?>
									<div class="text-body-secondary mt-1"><?php echo nl2br(hsc($revision['storeMessage']));?></div>
								<?php } ?>
								<?php if (is_array($revision['lines'])) { ?>
									<ul class="mb-0 mt-1">
										<?php foreach ($revision['lines'] as $line) { ?>
											<li><?php echo (int) ($line['quantity'] ?? 0);?> × <?php echo hsc((string) ($line['title'] ?? ''));?><?php if (!empty($line['configurationCode'])) { ?> <span class="text-body-secondary">(<?php echo hsc((string) $line['configurationCode']);?>)</span><?php } ?></li>
										<?php } ?>
									</ul>
								<?php } ?>
							</div>
						<?php } ?>
					</details>
				<?php } ?>
			<?php } ?>

		</div>
	</div>
<?php }

require(KPATH_DETAILS_TMPL);
