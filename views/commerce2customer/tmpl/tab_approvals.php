<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

// What the person can decide comes first; what waits for somebody else follows.
$mine = array();
$others = array();

foreach ($this->pending as $quote) {
	if ($quote->may_decide) {
		$mine[] = $quote;
	}
	else {
		$others[] = $quote;
	}
}

$renderApprovals = function(array $quotes, $decide) { ?>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-company-approvals-table">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
					<th><?php echo KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_BY', 'Requested by');?></th>
					<th><?php echo KText::_('COMMERCE2_CUSTOMER_APPROVAL_SINCE', 'Waiting since');?></th>
					<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
					<th class="num"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT', 'Limit');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($quotes as $quote) { ?>
					<tr class="commerce2-company-approval-row<?php echo $decide ? ' is-mine' : '';?>" data-quote-id="<?php echo (int) $quote->id;?>">
						<td>
							<a class="c2p-doc-number" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo hsc($quote->quote_number);?></a>
							<?php if (!empty($quote->approval_note)) { ?><div class="c2p-muted"><?php echo hsc($quote->approval_note);?></div><?php } ?>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_BY', 'Requested by'));?>"><?php echo hsc((string) $quote->requested_by_name);?></td>
						<td class="commerce2-company-approval-requested-at" data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_APPROVAL_SINCE', 'Waiting since'));?>"><?php echo hsc($quote->approval_requested_at ? KenedoTimeHelper::getFormatted($quote->approval_requested_at) : '');?></td>
						<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo cbdocprice($quote->total_net, $quote);?></td>
						<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT', 'Limit'));?>"><?php echo cbdocprice($quote->approval_limit_net);?></td>
						<td class="c2p-actions">
							<a class="button-commerce2-open-approval<?php echo $decide ? ' cb-btn cb-btn-primary cb-btn-sm' : '';?>" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo $decide ? KText::_('COMMERCE2_COMPANY_DECIDE', 'Look at it and decide') : KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php };
?>

<section class="cb-card c2p-card commerce2-company-approvals">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('COMMERCE2_COMPANY_APPROVALS', 'Waiting for an approval');?></h2>
		<span class="cb-badge c2p-badge <?php echo $this->pending ? '' : 'cb-badge-quiet';?> commerce2-company-approvals-count"><?php echo count($this->pending);?></span>
	</div>

	<?php if (!$this->pending) { ?>
		<p class="c2p-empty commerce2-company-approvals-empty"><?php echo KText::_('COMMERCE2_CUSTOMER_NO_APPROVALS', 'Nothing is waiting. An order above somebody\'s limit shows up here, and an approver decides on it.');?></p>
	<?php } ?>

	<?php if ($mine) { ?>
		<h3 class="c2p-facts-heading commerce2-customer-approvals-mine"><?php echo KText::_('COMMERCE2_CUSTOMER_APPROVALS_MINE', 'For you to decide');?></h3>
		<?php $renderApprovals($mine, true); ?>
	<?php } ?>

	<?php if ($others) { ?>
		<h3 class="c2p-facts-heading commerce2-customer-approvals-others"><?php echo KText::_('COMMERCE2_CUSTOMER_APPROVALS_OTHERS', 'Waiting for another approver');?></h3>
		<?php $renderApprovals($others, false); ?>
	<?php } ?>

	<?php if ($this->pending) { ?>
		<p class="c2p-muted"><?php echo KText::_('COMMERCE2_CUSTOMER_APPROVALS_HINT', 'Open a quote to see what is ordered, then approve or decline it there. The person who asked is told by e-mail.');?></p>
	<?php } ?>

	<?php // Everything the person decides, in one place (ConfigboxApprovals) - this tab is a shortcut to the company's part of it.
	if ($mine || ConfigboxApprovals::mayDecideStore()) { ?>
		<p class="commerce2-customer-approvals-page"><a href="<?php echo KLink::getRoute(ConfigboxApprovals::getPageLink(), false);?>"><?php echo KText::_('APPROVALS_ALL_ON_PAGE', 'All approvals that wait for you, on one page');?></a></p>
	<?php } ?>
</section>
