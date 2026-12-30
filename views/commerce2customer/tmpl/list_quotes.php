<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The table of quotes: the overview's latest and the quotes tab's page. Reads $this->quotes, $this->quoteUrls,
 * $this->quotePdfUrls, $this->partyId, $this->showsNet, $this->listTotalLabel and $this->listShowAuthor (the column
 * "Created by", for a company account or where an AI agent made one).
 *
 * @var $this ConfigboxViewCommerce2customer
 */
?>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-customer-quotes-table" data-list="quotes">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
					<?php if ($this->listShowAuthor) { ?><th><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_BY', 'Created by');?></th><?php } ?>
					<th class="num"><?php echo hsc($this->listTotalLabel);?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->quotes as $quote) {
					$state = ConfigboxStorefrontCommerceHelper::getQuoteState($quote, (int) $this->partyId);
					$checkout = ConfigboxStorefrontCommerceHelper::getQuoteCheckout($quote, (int) $this->partyId); ?>
					<tr class="commerce2-customer-quote-row status-<?php echo hsc($quote->status);?>" id="commerce2-quote-row-<?php echo (int) $quote->id;?>" data-quote-id="<?php echo (int) $quote->id;?>">
						<td>
							<a class="c2p-doc-number" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo hsc($quote->quote_number);?></a>
							<div class="c2p-muted"><?php echo hsc(KenedoTimeHelper::getFormatted($quote->created_at, 'date'));?><?php if (!empty($quote->customer_reference)) { ?> · <?php echo hsc($quote->customer_reference);?><?php } ?></div>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
							<span class="cb-badge <?php echo $state['badge'];?> c2p-badge"><?php echo hsc($state['label']);?></span>
							<?php if (ConfigboxStorefrontCommerceHelper::waitsForApproval($quote)) { ?><span class="cb-badge c2p-badge commerce2-customer-quote-approval" title="<?php echo hsc(ConfigboxCommerce2Mandate::describeRequest(($quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING) ? $quote->approval_requested_at : $quote->store_approval_requested_at));?>"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_APPROVAL', 'Waits for approval');?></span><?php } ?>
						</td>
						<?php if ($this->listShowAuthor) { ?><td data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_COLUMN_BY', 'Created by'));?>" class="commerce2-customer-quote-author<?php echo (ConfigboxAgentAccess::getAgentLabel($quote) !== '') ? ' by-agent' : '';?>"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($quote, (int) $this->partyId, (string) $quote->author_name));?></td><?php } ?>
						<td class="num" data-label="<?php echo hsc($this->listTotalLabel);?>"><?php echo $quote->prices_released ? cbdocprice($this->showsNet ? $quote->total_net : $quote->total_gross, $quote) : '<span class="c2p-muted">'.KText::_('COMMERCE2_PARTNER_PRICES_FOLLOW', 'follows').'</span>';?></td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL'));?>"><?php echo hsc(ConfigboxStorefrontCommerceHelper::getValidUntilText($quote));?><?php if ($checkout && $checkout['daysLeft'] !== '') { ?><div class="c2p-muted commerce2-customer-quote-days-left"><?php echo hsc($checkout['daysLeft']);?></div><?php } ?></td>
						<td class="c2p-actions">
							<?php if ($checkout) { ?>
								<a class="commerce2-customer-quote-checkout" href="<?php echo $checkout['url'];?>"><?php echo hsc($checkout['label']);?></a>
							<?php } ?>
							<a class="commerce2-customer-quote-open" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
							<?php if ($this->quotePdfUrls[$quote->id] !== '') { ?>
								<a class="c2p-quote-pdf commerce2-customer-quote-pdf" href="<?php echo $this->quotePdfUrls[$quote->id];?>" target="_blank" rel="noopener">PDF</a>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
