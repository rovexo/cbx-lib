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
				<?php foreach ($this->quotes as $q) { ?>
					<tr class="commerce2-quote-row status-<?php echo hsc($q->status);?>">
						<td class="commerce2-quote-number"><?php echo hsc($q->quote_number);?></td>
						<td class="commerce2-quote-status"><?php echo hsc(isset($this->statusLabels[$q->status]) ? $this->statusLabels[$q->status] : $q->status);?></td>
						<td class="commerce2-quote-total"><?php echo Commerce2QuoteService::pricesAreReleased($q) ? cbdocprice($q->total_gross, $q) : hsc(KText::_('COMMERCE2_PARTNER_PRICES_FOLLOW', 'follows'));?></td>
						<td class="commerce2-quote-valid"><?php echo hsc(($q->valid_until && substr((string) $q->valid_until, 0, 4) !== '0000') ? KenedoTimeHelper::getFormattedOnly((string) $q->valid_until, 'date') : '—');?></td>
						<td class="commerce2-quote-actions">
							<a class="btn btn-default" href="<?php echo $this->quoteUrls[$q->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>

	<?php } ?>

</div>
