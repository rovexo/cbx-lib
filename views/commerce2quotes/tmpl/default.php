<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotes */
?>
<div <?php echo $this->getViewAttributes();?>>

	<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>

	<?php if (empty($this->quotes)) { ?>

		<p class="commerce2-quotes-empty"><?php echo KText::_('COMMERCE2_STORE_QUOTES_EMPTY');?></p>

	<?php } else { ?>

		<table class="commerce2-quotes-table">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_TOTAL');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->quotes as $q) {
					$state = ConfigboxStorefrontCommerceHelper::getQuoteState($q, (int) $this->partyId);
					$checkout = ConfigboxStorefrontCommerceHelper::getQuoteCheckout($q, (int) $this->partyId); ?>
					<tr class="commerce2-quote-row status-<?php echo hsc($q->status);?>">
						<td class="commerce2-quote-number"><?php echo hsc($q->quote_number);?></td>
						<td class="commerce2-quote-status"><span class="cb-badge <?php echo $state['badge'];?>"><?php echo hsc($state['label']);?></span></td>
						<td class="commerce2-quote-total"><?php echo Commerce2QuoteService::pricesAreReleased($q) ? cbdocprice($q->total_gross, $q) : hsc(KText::_('COMMERCE2_PARTNER_PRICES_FOLLOW', 'follows'));?></td>
						<td class="commerce2-quote-valid"><?php echo hsc(ConfigboxStorefrontCommerceHelper::getValidUntilText($q));?><?php if ($checkout && $checkout['daysLeft'] !== '') { ?><div class="cb-hint commerce2-quote-days-left"><?php echo hsc($checkout['daysLeft']);?></div><?php } ?></td>
						<td class="commerce2-quote-actions">
							<?php if ($checkout) { ?>
								<a class="cb-link commerce2-quote-checkout" href="<?php echo $checkout['url'];?>"><?php echo hsc($checkout['label']);?></a>
							<?php } ?>
							<a class="cb-link" href="<?php echo $this->quoteUrls[$q->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>

	<?php } ?>

</div>
