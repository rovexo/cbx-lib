<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The table of quotes: the overview's latest and the quotes tab. Reads $this->quotes, $this->quoteUrls,
 * $this->quotePdfUrls, $this->partyId, $this->dealStatusLabels, $this->dealStageTitles.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>
<div class="c2p-table-wrap cb-line-cards-wrap">
	<table class="c2p-table cb-line-cards commerce2-partner-quotes-table" data-list="quotes">
		<thead>
			<tr>
				<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
				<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></th>
				<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
				<th class="c2p-quote-deal-head"><?php echo KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal');?></th>
				<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
				<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn');?></th>
				<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->quotes as $quote) {
				$state = ConfigboxStorefrontCommerceHelper::getQuoteState($quote, (int) $this->partyId); ?>
				<tr class="commerce2-partner-quote-row status-<?php echo hsc($quote->status);?>" id="commerce2-quote-row-<?php echo (int) $quote->id;?>" data-quote-id="<?php echo (int) $quote->id;?>">
					<td>
						<a class="c2p-doc-number" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo hsc($quote->quote_number);?></a>
						<?php if (!empty($quote->customer_reference)) { ?><div class="c2p-muted"><?php echo hsc($quote->customer_reference);?></div><?php } ?>
						<?php if (ConfigboxAgentAccess::getAgentLabel($quote) !== '') { ?><div class="c2p-muted c2p-doc-author by-agent"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($quote, $this->partyId));?></div><?php } ?>
					</td>
					<td class="c2p-quote-customer" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer'));?>"><?php echo !empty($quote->customer_undisclosed) ? '<span class="c2p-muted">'.KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed').'</span>' : hsc((string) $quote->customer_name);?></td>
					<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>"><span class="cb-badge <?php echo $state['badge'];?> c2p-badge"><?php echo hsc($state['label']);?></span>
						<?php if (ConfigboxStorefrontCommerceHelper::waitsForApproval($quote)) { ?><span class="cb-badge c2p-badge commerce2-partner-quote-approval"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_APPROVAL', 'Waits for approval');?></span><?php } ?>
					</td>
					<?php // The partner's deal: won or lost, or the stage it is in and when it should close. ?>
					<td class="c2p-quote-deal" data-label="<?php echo hsc(KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal'));?>">
						<?php if (!empty($quote->deal_status) && isset($this->dealStatusLabels[$quote->deal_status])) { ?>
							<span class="cb-badge<?php echo ($quote->deal_status === Commerce2DealService::STATUS_OPEN) ? '' : ' cb-badge-quiet';?> c2p-badge c2p-deal-status"><?php echo hsc($this->dealStatusLabels[$quote->deal_status]);?></span>
							<?php if ($quote->deal_status === 'open' && !empty($quote->deal_stage_id) && isset($this->dealStageTitles[(int) $quote->deal_stage_id])) { ?>
								<span class="c2p-deal-stage"><?php echo hsc($this->dealStageTitles[(int) $quote->deal_stage_id]);?></span>
							<?php } ?>
							<?php if ($quote->deal_status === 'open' && !empty($quote->deal_expected_close_date) && substr((string) $quote->deal_expected_close_date, 0, 4) !== '0000') { ?>
								<span class="c2p-deal-stage c2p-deal-close"><?php echo hsc(sprintf(KText::_('DEAL_CLOSE_BY', 'Close by %s'), KenedoTimeHelper::getFormattedOnly($quote->deal_expected_close_date, 'date')));?></span>
							<?php } ?>
						<?php } else { ?>
							<span class="c2p-muted">—</span>
						<?php } ?>
					</td>
					<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo $quote->prices_released ? cbdocprice($quote->total_net, $quote) : '<span class="c2p-muted">'.KText::_('COMMERCE2_PARTNER_PRICES_FOLLOW', 'follows').'</span>';?></td>
					<td class="num c2p-quote-earnings" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn'));?>"><?php echo ($quote->prices_released && $quote->commission_total !== null) ? cbdocprice((float) $quote->commission_total + (float) $quote->overage_total, $quote) : '—';?></td>
					<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL'));?>"><?php echo hsc(ConfigboxStorefrontCommerceHelper::getValidUntilText($quote));?></td>
					<td class="c2p-actions">
						<a href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
						<?php if ($this->quotePdfUrls[$quote->id] !== '') { ?>
							<a class="c2p-quote-pdf" href="<?php echo $this->quotePdfUrls[$quote->id];?>" target="_blank" rel="noopener">PDF</a>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
