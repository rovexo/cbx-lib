<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The prices of a quote, in a panel of their own with their own button: released to the customer on a quote that
 * waits for them, saved (Save prices) on any other open quote while the store lets staff set their own
 * (ConfigboxLinePrices). The record's form below saves everything else.
 *
 * Uses $this->quote, row, lineRows, awaitsRelease, showsPriceForm, hasPriceFields, maySetPrices, belowListSentences,
 * suggestedValidUntil, urlRelease, urlSetPrices. The script configbox/quotelineprices works on every
 * input[data-list-price] (a unit price field and its list price) and the button cb-quote-reset-list (or
 * cb-quote-pricing-reset) in the SAME parent element as the field: an override keeps both in one element.
 * configbox/quoteRecord shows the busy state on every form inside .cb-quote-summary.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
$formId = 'cb-quote-release-'.(int) $quote['quoteId'];
$money = function($amount) use ($quote) {
	return hsc(ConfigboxCurrencyHelper::getFormattedIn($amount, $quote['currency']));
};
?>
<section class="cb-doc-prices">
<?php if ($this->showsPriceForm) { ?>
	<form method="post" action="<?php echo $this->awaitsRelease ? $this->urlRelease : $this->urlSetPrices;?>" id="<?php echo $formId;?>" class="<?php echo $this->awaitsRelease ? 'cb-quote-release-form' : 'cb-quote-prices-form';?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="id" value="<?php echo (int) $quote['quoteId'];?>" />
<?php } ?>

<?php // The store's own prices below the list price: allowed, and said wherever the store looks at them. ?>
<?php if ($this->belowListSentences) { ?>
	<div class="alert alert-warning cb-quote-below-list below-list-warning" role="status">
		<div class="fw-semibold"><?php echo KText::_('LINE_PRICES_BELOW_LIST_TITLE', 'Below the list price');?></div>
		<ul class="mb-0">
			<?php foreach ($this->belowListSentences as $sentence) { ?>
				<li><?php echo hsc($sentence);?></li>
			<?php } ?>
		</ul>
	</div>
<?php } ?>

<div class="table-responsive">
<table class="table table-sm mb-0 cb-quote-lines">
	<thead>
		<tr>
			<th scope="col"><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
			<th scope="col" class="text-end cb-quote-col-qty"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
			<th scope="col" class="text-end cb-quote-col-amount"><?php echo KText::_('LINE_PRICES_LIST_UNIT', 'List price, net');?></th>
			<th scope="col" class="text-end cb-quote-col-unit<?php echo $this->hasPriceFields ? ' cb-quote-col-unit--edit' : '';?>"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?> (<?php echo hsc($quote['currency']);?>)</th>
			<th scope="col" class="text-end cb-quote-col-amount"><?php echo KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net');?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($quote['lines'] as $line) {
			$lineRow = isset($this->lineRows[(int) $line['lineId']]) ? $this->lineRows[(int) $line['lineId']] : null;
			$listUnit = $lineRow ? Commerce2QuoteService::decimal($lineRow->unit_price_net) : '';
			$own = ($lineRow && $lineRow->price_override_net !== null);
			// The quote's delivery is set in the box "Delivery" below (part 'delivery'), not priced here
			$isDelivery = ($lineRow && isset($lineRow->line_kind) && $lineRow->line_kind === 'delivery');
			$fieldId = $formId.'-'.(int) $line['lineId']; ?>
			<tr class="cb-quote-line<?php echo $own ? ' cb-quote-line-own' : '';?><?php echo $isDelivery ? ' cb-quote-line-delivery' : '';?>">
				<td>
					<div class="fw-semibold"><?php echo hsc($line['title']);?></div>
					<?php if (!empty($line['sku'])) { ?>
						<div class="small cb-quote-line-sku"><?php echo KText::_('ORDER_LINE_SKU', 'SKU');?>: <?php echo hsc($line['sku']);?></div>
					<?php } ?>
					<?php echo $this->getLineCodeHtml($line['lineId']);?>
					<?php echo $this->getLineSelectionsHtml($line['lineId']);?>
					<?php if ($lineRow && $lineRow->partner_unit_price_net !== null) { ?>
						<div class="small text-body-secondary cb-quote-line-partner-price"><?php echo hsc(sprintf(KText::_('LINE_PRICES_PARTNER_CHARGES', 'The sales partner charges its customer %s'), ConfigboxCurrencyHelper::getFormattedIn($lineRow->partner_unit_price_net, $quote['currency'])));?></div>
					<?php } ?>
				</td>
				<td class="text-end"><?php echo (int) $line['quantity'];?></td>
				<td class="text-end text-nowrap text-body-secondary cb-quote-line-list-price"><?php echo ($listUnit !== '') ? $money($listUnit) : '';?></td>
				<td class="text-end">
					<?php if ($this->hasPriceFields && !$isDelivery) { ?>
						<div class="d-flex flex-column align-items-end gap-1">
							<label class="visually-hidden" for="<?php echo $fieldId;?>"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?></label>
							<input type="text" inputmode="decimal" class="form-control text-end cb-quote-unit-price"
							       id="<?php echo $fieldId;?>"
							       name="<?php echo hsc(ConfigboxLinePrices::fieldName((int) $line['lineId']));?>"
							       data-list-price="<?php echo hsc($listUnit);?>"
							       value="<?php echo hsc($line['unitPriceNet']);?>" />
							<button type="button" class="btn btn-link btn-sm p-0 text-nowrap cb-quote-reset-list"<?php echo $own ? '' : ' hidden';?>><?php echo KText::_('LINE_PRICES_RESET', 'Back to the list price');?></button>
						</div>
					<?php } else { ?>
						<span class="text-nowrap"><?php echo $money($line['unitPriceNet']);?></span>
					<?php } ?>
					<?php if ($own) { ?>
						<div class="small text-body-secondary cb-quote-line-own-note"><?php echo hsc(((float) $lineRow->price_override_net < (float) $lineRow->unit_price_net) ? KText::_('LINE_PRICES_OWN_BELOW_LIST', 'Own price, below the list price') : KText::_('LINE_PRICES_OWN', 'Own price'));?><?php echo !empty($lineRow->approver_price_by_user_id) ? ' · '.hsc(\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Pricing\QuotePricing\PricerNames::class)->getLinePricerName($lineRow)) : '';?></div>
					<?php } ?>
				</td>
				<td class="text-end text-nowrap cb-quote-line-total"><?php echo $money($line['lineTotalNet']);?></td>
			</tr>
		<?php } ?>
	</tbody>
</table>
</div>

<?php if ($this->showsPriceForm) { ?>
		<div class="cb-doc-actions">
			<?php if ($this->maySetPrices && $this->hasPriceFields) { ?>
				<div>
					<label class="form-label mb-1" for="<?php echo $formId;?>-discount"><?php echo KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote');?> (%)</label>
					<input type="text" inputmode="decimal" class="form-control cb-quote-discount-pct" id="<?php echo $formId;?>-discount" name="discount_pct" value="<?php echo ($this->row && $this->row->discount_pct !== null) ? hsc(rtrim(rtrim(Commerce2QuoteService::decimal($this->row->discount_pct), '0'), '.')) : '';?>" />
				</div>
			<?php } ?>
			<?php if ($this->awaitsRelease) { ?>
				<div>
					<label class="form-label mb-1" for="<?php echo $formId;?>-valid"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL');?></label>
					<input type="date" class="form-control cb-quote-valid-until" id="<?php echo $formId;?>-valid" name="valid_until" value="<?php echo hsc($this->suggestedValidUntil);?>" />
				</div>
				<button type="submit" class="btn btn-primary cb-quote-release-button">
					<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
					<?php echo KText::_('COMMERCE2_QUOTE_RELEASE_BUTTON', 'Release prices to the customer');?>
				</button>
				<div class="text-body-secondary cb-doc-hint"><?php echo KText::_('COMMERCE2_QUOTE_RELEASE_HINT', 'The customer sees no prices until you release them. The prices shown are what the product calculates - change any of them to quote a different price.');?></div>
			<?php } else { ?>
				<button type="submit" class="btn btn-primary cb-quote-save-prices">
					<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
					<?php echo KText::_('LINE_PRICES_SAVE', 'Save prices');?>
				</button>
				<div class="text-body-secondary cb-doc-hint"><?php echo KText::_('LINE_PRICES_HINT', 'Change a unit price to quote your own; the list price stays next to it. A discount is a percentage of the lines\' net. The customer sees the new prices as soon as you save them.');?></div>
			<?php } ?>
		</div>
	</form>
<?php } ?>

</section>
