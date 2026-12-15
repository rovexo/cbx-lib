<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewApprovals */

$outcomeLabels = array(
	'approved' => KText::_('APPROVALS_OUTCOME_APPROVED', 'Approved'),
	'declined' => KText::_('APPROVALS_OUTCOME_DECLINED', 'Declined'),
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="c2p-portal-head cb-approvals-head">
		<h1><?php echo KText::_('APPROVALS_PAGE_TITLE', 'Approvals');?></h1>
		<span class="c2p-badge <?php echo $this->total ? 'c2p-badge-pending' : '';?> cb-approvals-total"><?php echo (int) $this->total;?></span>
	</div>
	<p class="c2p-lede"><?php echo KText::_('APPROVALS_PAGE_INTRO', 'Everything that waits for your decision. Others may have been told as well - whoever decides first decides, and the person who asked is told by e-mail.');?></p>

	<?php if (count($this->filters) > 1 || $this->kind !== '') { ?>
		<nav class="c2p-tabs cb-approvals-filter" aria-label="<?php echo hsc(KText::_('APPROVALS_FILTER_LABEL', 'Show'));?>">
			<a class="c2p-tab<?php echo ($this->kind === '') ? ' is-active' : '';?>" href="<?php echo $this->urlPage;?>"<?php echo ($this->kind === '') ? ' aria-current="page"' : '';?>><?php echo KText::_('APPROVALS_FILTER_ALL', 'All');?> (<?php echo (int) $this->total;?>)</a>
			<?php foreach ($this->filters as $type => $label) { ?>
				<a class="c2p-tab<?php echo ($this->kind === $type) ? ' is-active' : '';?>" data-kind="<?php echo hsc($type);?>" href="<?php echo KLink::getRoute(ConfigboxApprovals::getPageLink().'&kind='.$type, false);?>"<?php echo ($this->kind === $type) ? ' aria-current="page"' : '';?>><?php echo hsc($label);?></a>
			<?php } ?>
		</nav>
	<?php } ?>

	<?php if (!$this->groups) { ?>
		<section class="c2p-card cb-approvals-empty">
			<p class="c2p-empty"><?php echo KText::_('APPROVALS_NOTHING_WAITS', 'Nothing waits for your decision.');?></p>
		</section>
	<?php } ?>

	<?php foreach ($this->groups as $type => $group) { ?>
		<section class="c2p-card cb-approvals-group" data-kind="<?php echo hsc($type);?>">
			<div class="c2p-card-head">
				<h2><?php echo hsc($group['label']);?></h2>
				<span class="c2p-badge c2p-badge-pending"><?php echo count($group['items']);?></span>
				<?php if ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE && $this->urlPricingList !== '') { ?>
					<a class="cb-approvals-pricing-list" href="<?php echo hsc($this->urlPricingList);?>"><?php echo KText::_('APPROVALS_ALL_QUOTES_WAITING', 'All quotes waiting for prices');?></a>
				<?php } ?>
			</div>

			<?php foreach ($group['items'] as $item) {
				$formName = 'approval-'.$item->key;
				$canDecline = in_array('decline', $item->decisions, true);
				$isQuoteRequest = ($item->type === ConfigboxApprovals::TYPE_PRICE_RELEASE);
				$adjust = isset($this->adjust[$item->key]) ? $this->adjust[$item->key] : null;
				?>
				<article class="cb-approval-item" id="approval-<?php echo hsc($item->key);?>" data-approval="<?php echo hsc($item->key);?>" data-kind="<?php echo hsc($item->type);?>" data-approval-id="<?php echo (int) $item->id;?>">

					<div class="cb-approval-item-head">
						<h3 class="cb-approval-item-title"><?php echo hsc($item->title);?></h3>
						<?php if ($item->subtitle !== '') { ?><span class="c2p-muted cb-approval-item-subtitle"><?php echo hsc($item->subtitle);?></span><?php } ?>
						<?php if ($item->amount !== '') { ?><span class="cb-approval-item-amount"><?php echo hsc($item->amount);?></span><?php } ?>
					</div>

					<?php // Labels in a narrow column, each value right after its label; stacked on a phone. ?>
					<dl class="c2p-facts cb-facts-compact cb-approval-item-facts">
						<?php if ($item->requestedAt !== '') { ?>
							<dt><?php echo KText::_('APPROVALS_REQUESTED_ON', 'Requested on');?></dt>
							<dd class="cb-approval-item-requested-at"><?php echo hsc(KenedoTimeHelper::getFormatted($item->requestedAt));?></dd>
						<?php } ?>
						<?php if ($item->requestedBy !== '') { ?>
							<dt><?php echo KText::_('APPROVALS_REQUESTED_BY', 'Requested by');?></dt>
							<dd class="cb-approval-item-requested-by"><?php echo hsc($item->requestedBy);?></dd>
						<?php } ?>
						<?php foreach ($item->facts as $label => $text) { ?>
							<dt><?php echo hsc($label);?></dt>
							<dd><?php echo hsc($text);?></dd>
						<?php } ?>
						<?php if ($item->said !== '') { ?>
							<dt class="cb-approval-item-said-label"><?php echo KText::_('APPROVALS_THEIR_MESSAGE', 'Their message');?></dt>
							<dd class="cb-approval-item-said"><?php echo nl2br(hsc($item->said));?></dd>
						<?php } ?>
					</dl>

					<?php if ($item->link !== '') { ?>
						<p class="cb-approval-item-links">
							<a class="cb-approval-item-open" href="<?php echo hsc($this->linkTo($item->link));?>"><?php echo KText::_('APPROVALS_LOOK_CLOSER', 'Look at it in full');?></a>
						</p>
					<?php } ?>

					<form method="post" action="<?php echo $this->urlPage;?>" class="c2p-form cb-approval-decide<?php echo ($adjust && $adjust['detail']) ? ' has-adjust' : '';?>"<?php echo ConfigboxXhrFormHelper::getFormAttributes($formName);?>>
						<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="act" value="decide" />
						<input type="hidden" name="approval_type" value="<?php echo hsc($item->type);?>" />
						<input type="hidden" name="approval_id" value="<?php echo (int) $item->id;?>" />

						<?php if ($item->type === ConfigboxApprovals::TYPE_SALES_PARTNER || $item->type === ConfigboxApprovals::TYPE_DIRECT_CUSTOMER) {
							$companies = ($item->type === ConfigboxApprovals::TYPE_SALES_PARTNER) ? $this->partners : $this->customerCompanies;
							$selectId = 'cb-approval-company-'.$item->key;
							?>
							<div class="cb-approval-company">
								<label for="<?php echo hsc($selectId);?>"><?php echo ($item->type === ConfigboxApprovals::TYPE_SALES_PARTNER)
									? KText::_('COMMERCE2_PARTNER_CHOICE_WORKS_FOR', 'Approve as an employee of')
									: KText::_('APPROVALS_COMPANY_JOINS', 'Approve for the company account');?></label>
								<?php // Searchable (configbox/approvals): the list grows with the store's companies. ?>
								<select id="<?php echo hsc($selectId);?>" name="existing_partner_id" class="form-select cb-approval-company-select" data-always-search="1">
									<option value="0" selected="selected"><?php echo hsc(sprintf(KText::_('APPROVALS_COMPANY_NEW', 'A new company: %s'), $item->subtitle));?></option>
									<?php foreach ($companies as $companyId => $companyName) { ?>
										<option value="<?php echo (int) $companyId;?>"><?php echo hsc($companyName);?></option>
									<?php } ?>
								</select>
								<input type="hidden" name="mode" value="new" class="cb-approval-mode" />
								<input type="hidden" name="company_name" value="<?php echo hsc($item->subtitle);?>" />
							</div>
						<?php } ?>

						<?php if ($adjust && $adjust['detail']) {
							// "Adjust before deciding": the quote's prices, discount and note (adjust.php).
							require(__DIR__.'/adjust.php');
						} ?>

						<?php if ($canDecline) { ?>
							<div class="cb-approval-note">
								<label for="<?php echo hsc('cb-approval-note-'.$item->key);?>"><?php echo $isQuoteRequest
									? KText::_('APPROVALS_NOTE_LABEL_QUOTE', 'Message to the customer (needed to return or decline)')
									: KText::_('APPROVALS_NOTE_LABEL', 'Message to the person who asked (optional)');?></label>
								<textarea id="<?php echo hsc('cb-approval-note-'.$item->key);?>" name="decision_note" rows="2" class="form-control"></textarea>
							</div>
						<?php } ?>

						<?php if ($isQuoteRequest && $adjust) { ?>
							<div class="cb-approval-valid-until">
								<label for="<?php echo hsc('cb-approval-valid-'.$item->key);?>"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL', 'Valid until');?></label>
								<input type="date" class="form-control cb-approval-valid-until-input" id="<?php echo hsc('cb-approval-valid-'.$item->key);?>" name="valid_until" value="<?php echo hsc($adjust['suggestedValidUntil']);?>" />
							</div>
						<?php } ?>

						<div class="c2p-form-actions cb-approval-actions">
							<button type="submit" name="decision" value="approve" class="btn btn-primary cb-approval-approve"><span class="c2p-spinner" aria-hidden="true"></span><?php echo $isQuoteRequest ? KText::_('COMMERCE2_QUOTE_RELEASE_BUTTON', 'Release prices to the customer') : KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?></button>
							<?php if ($canDecline && $isQuoteRequest) { ?>
								<button type="submit" name="decision" value="return" class="btn btn-outline-secondary cb-approval-return"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('QUOTE_DECLINE_RETURN', 'Return for changes');?></button>
							<?php } ?>
							<?php if ($canDecline) { ?>
								<button type="submit" name="decision" value="decline" class="btn btn-outline-secondary cb-approval-decline"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('APPROVALS_DECLINE', 'Decline');?></button>
							<?php } ?>
						</div>
					</form>
				</article>
			<?php } ?>
		</section>
	<?php } ?>

	<?php if ($this->history) { ?>
		<section class="c2p-card cb-approvals-history">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('APPROVALS_HISTORY_TITLE', 'Decided lately');?></h2>
			</div>
			<div class="c2p-table-wrap">
				<table class="c2p-table">
					<thead>
						<tr>
							<th><?php echo KText::_('APPROVALS_HISTORY_KIND', 'Kind');?></th>
							<th><?php echo KText::_('APPROVALS_HISTORY_WHAT', 'What');?></th>
							<th><?php echo KText::_('APPROVALS_HISTORY_OUTCOME', 'Decision');?></th>
							<th><?php echo KText::_('APPROVALS_HISTORY_BY', 'By');?></th>
							<th><?php echo KText::_('APPROVALS_HISTORY_WHEN', 'When');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->history as $entry) {
							$backOfficeUrl = ($entry->link === '' && $entry->backOfficeLink !== '') ? ConfigboxApprovals::getBackOfficeUrl($entry->backOfficeLink) : '';
							?>
							<tr class="cb-approvals-history-row" data-kind="<?php echo hsc($entry->type);?>">
								<td><?php echo hsc($entry->typeLabel);?></td>
								<td>
									<?php if ($entry->link !== '') { ?>
										<a class="cb-approvals-history-link" href="<?php echo hsc($this->linkTo($entry->link));?>"><?php echo hsc($entry->title);?></a>
									<?php } elseif ($backOfficeUrl !== '') { ?>
										<a class="cb-approvals-history-link cb-approvals-history-backoffice" href="<?php echo hsc($backOfficeUrl);?>" target="_blank" rel="noopener" title="<?php echo hsc(KText::_('APPROVALS_OPENS_BACK_OFFICE', 'Opens in the back office, in a new tab'));?>"><?php echo hsc($entry->title);?></a>
									<?php } else { ?>
										<?php echo hsc($entry->title);?>
									<?php } ?>
									<?php echo ($entry->subtitle !== '') ? ' <span class="c2p-muted">'.hsc($entry->subtitle).'</span>' : '';?>
								</td>
								<td><span class="c2p-badge <?php echo ($entry->outcome === 'approved') ? 'c2p-badge-completed' : 'c2p-badge-cancelled';?>"><?php echo hsc($outcomeLabels[$entry->outcome]);?></span></td>
								<td><?php echo hsc($entry->decidedBy);?></td>
								<td><?php echo hsc($entry->decidedAt !== '' ? KenedoTimeHelper::getFormatted($entry->decidedAt) : '');?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		</section>
	<?php } ?>

	<?php if ($this->urlCustomerArea !== '') { ?>
		<p class="c2p-muted cb-approvals-back"><a href="<?php echo $this->urlCustomerArea;?>"><?php echo KText::_('APPROVALS_TO_CUSTOMER_AREA', 'To your customer area');?></a></p>
	<?php } ?>
</div>
