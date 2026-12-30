<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a quote that waits for prices opens to: its lines with the list price and the store's own, the discount,
 * how long it is valid and what it comes to. configbox/approvals works the totals out while somebody types;
 * releasing or "Save for later" takes what the fields hold (ConfigboxQuotePricing), and the server's figures count.
 *
 * Hooks: .cb-approval-line[data-line-id][data-delivery], input.cb-approval-unit-price[data-list-price], .cb-approval-discount-input,
 * .cb-approval-valid-until-input, [data-quote-total], [data-line-total], [data-calculated][data-cart-discount].
 *
 * @var $this ConfigboxViewApprovals
 */
$item = $this->item;
$adjust = isset($this->adjust[$item->key]) ? $this->adjust[$item->key] : null;

if (!$adjust || !$adjust['detail']) {
	$this->renderView('facts');
	return;
}

$d = $adjust['detail'];
$quote = $d['quote'];
$currency = (string) $quote->currency;
$editable = $adjust['maySetPrices'];
$prefix = 'cb-approval-'.$item->key;
$total = !empty($d['projection']['totals']) ? (float) $d['projection']['totals']['net'] : (float) $quote->total_net;
// The customer-group discount the cart carried, a fixed amount (ConfigboxDocumentDiscount::amountFor): the quote
// as calculated already had it, and it stays whatever prices are typed.
$cartDiscount = (isset($quote->cart_discount) && $quote->cart_discount !== null) ? (float) $quote->cart_discount : (float) ($quote->total_discount ?? 0);
$calculated = 0.0 - $cartDiscount;
foreach ($d['lines'] as $line) {
	$calculated += (float) $line['calculatedUnitNet'] * (int) $line['quantity'];
}
$changed = (abs($total - $calculated) >= 0.005);
$requested = ($item->requestedBy !== '')
	? sprintf(KText::_('APPROVALS_REQUESTED_BY_ON', 'Requested by %1$s on %2$s'), $item->requestedBy, KenedoTimeHelper::getFormatted($item->requestedAt, 'date'))
	: KText::_('APPROVALS_REQUESTED_ON', 'Requested on').' '.KenedoTimeHelper::getFormatted($item->requestedAt, 'date');
?>
<div class="cb-approval-quote" data-money-sample="<?php echo hsc(cbdocprice(1234.56, $currency));?>">

	<div class="cb-approval-quote-head">
		<span class="cb-approvals-muted"><?php echo hsc($requested);?></span>
		<?php if ($item->link !== '') { ?><a class="cb-link cb-approval-item-open" href="<?php echo hsc($this->linkTo($item->link));?>"><?php echo KText::_('APPROVALS_SEE_QUOTE', 'See the whole quote');?></a><?php } ?>
	</div>

	<?php if (trim((string) $quote->buyer_note) !== '') { ?>
		<p class="cb-approval-quote-note"><strong><?php echo KText::_('COMMERCE2_QUOTE_LABEL_BUYER_NOTE', 'Note from the buyer');?></strong><br><?php echo nl2br(hsc((string) $quote->buyer_note));?></p>
	<?php } ?>

	<table class="cb-approvals-table cb-approval-lines">
		<thead>
			<tr>
				<th scope="col"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
				<th scope="col"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
				<th scope="col"><?php echo KText::_('APPROVALS_LIST_PRICE', 'List price');?></th>
				<th scope="col"><?php echo KText::_('APPROVALS_YOUR_PRICE', 'Your price');?></th>
				<th scope="col"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($d['lines'] as $line) { ?>
				<tr class="cb-approval-line" data-line-id="<?php echo (int) $line['id'];?>" data-quantity="<?php echo (int) $line['quantity'];?>"<?php echo !empty($line['delivery']) ? ' data-delivery="1"' : '';?>>
					<td>
						<span class="cb-approval-line-title"><?php echo hsc($line['title']);?></span>
						<?php if ($line['code'] !== '') { ?><span class="cb-approvals-muted cb-approval-line-code"><?php echo hsc($line['code']);?></span><?php } ?>
						<span class="cb-approvals-muted cb-approval-line-below below-list-warning"<?php echo $line['belowList'] ? '' : ' hidden="hidden"';?>><?php echo KText::_('LINE_PRICES_BELOW_LIST_TITLE', 'Below the list price');?></span>
					</td>
					<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo (int) $line['quantity'];?></td>
					<td data-label="<?php echo hsc(KText::_('APPROVALS_LIST_PRICE', 'List price'));?>"><?php echo hsc(cbdocprice($line['calculatedUnitNet'], $currency));?></td>
					<td class="cb-approval-line-price" data-label="<?php echo hsc(KText::_('APPROVALS_YOUR_PRICE', 'Your price'));?>">
						<?php if ($editable) { ?>
							<input type="text" inputmode="decimal" class="cb-field cb-approval-unit-price" name="<?php echo hsc(ConfigboxLinePrices::fieldName((int) $line['id']));?>" aria-label="<?php echo hsc(sprintf(KText::_('APPROVALS_YOUR_PRICE_FOR', 'Your price for %s'), $line['title']));?>" value="<?php echo hsc(Commerce2QuoteService::decimal($line['unitNet']));?>" data-list-price="<?php echo hsc(Commerce2QuoteService::decimal($line['calculatedUnitNet']));?>" data-number="1" data-msg-number="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'));?>" data-msg-negative="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.'));?>" />
							<button type="button" class="cb-link cb-quote-pricing-reset"<?php echo $line['own'] ? '' : ' hidden="hidden"';?>><?php echo KText::_('LINE_PRICES_RESET', 'Back to the list price');?></button>
						<?php } else { ?>
							<?php echo hsc(cbdocprice($line['unitNet'], $currency));?>
						<?php } ?>
						<?php if ($line['own'] && $line['ownBy'] !== '') { ?><span class="cb-approvals-muted cb-approval-line-own"><?php echo hsc(KText::_('LINE_PRICES_OWN', 'Own price').' · '.$line['ownBy']);?></span><?php } ?>
					</td>
					<td data-line-total data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo hsc(cbdocprice($line['totalNet'], $currency));?></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>

	<div class="cb-approval-quote-foot">
		<div class="cb-approval-quote-fields">
			<?php if ($editable) { ?>
				<div class="cb-approval-quote-field">
					<label class="cb-label" for="<?php echo hsc($prefix.'-discount');?>"><?php echo KText::_('APPROVALS_DISCOUNT_PERCENT', 'Discount, %');?></label>
					<input type="text" inputmode="decimal" class="cb-field cb-approval-discount-input" id="<?php echo hsc($prefix.'-discount');?>" name="discount_pct" value="<?php echo ($quote->discount_pct !== null) ? hsc(rtrim(rtrim(Commerce2QuoteService::decimal($quote->discount_pct), '0'), '.')) : '';?>" />
				</div>
			<?php } ?>
			<div class="cb-approval-quote-field">
				<label class="cb-label" for="<?php echo hsc($prefix.'-valid');?>"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL', 'Valid until');?></label>
				<input type="date" class="cb-field cb-approval-valid-until-input" id="<?php echo hsc($prefix.'-valid');?>" name="valid_until" value="<?php echo hsc($adjust['suggestedValidUntil']);?>" />
			</div>
		</div>
		<dl class="cb-approval-quote-totals" data-calculated="<?php echo hsc(sprintf('%.4F', $calculated));?>" data-cart-discount="<?php echo hsc(sprintf('%.4F', $cartDiscount));?>">
			<dt class="cb-approvals-muted" data-quote-changed<?php echo $changed ? '' : ' hidden="hidden"';?>><?php echo KText::_('APPROVALS_FACT_CALCULATED', 'As calculated');?></dt>
			<dd class="cb-approvals-muted" data-quote-changed<?php echo $changed ? '' : ' hidden="hidden"';?>><?php echo hsc(cbdocprice($calculated, $currency));?></dd>
			<dt class="cb-approvals-muted" data-quote-changed<?php echo $changed ? '' : ' hidden="hidden"';?>><?php echo KText::_('APPROVALS_YOUR_CHANGES', 'Your changes');?></dt>
			<dd class="cb-approvals-muted" data-quote-changed data-quote-difference<?php echo $changed ? '' : ' hidden="hidden"';?>><?php echo hsc((($total < $calculated) ? '−' : '+').' '.cbdocprice(abs($total - $calculated), $currency));?></dd>
			<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt>
			<dd class="cb-approval-quote-total" data-quote-total><?php echo hsc(cbdocprice($total, $currency));?></dd>
		</dl>
	</div>

	<?php if (!$editable && $adjust['pricesBlocker'] !== '') { ?><p class="cb-approvals-muted cb-approval-prices-locked"><?php echo hsc($adjust['pricesBlocker']);?></p><?php } ?>
</div>
