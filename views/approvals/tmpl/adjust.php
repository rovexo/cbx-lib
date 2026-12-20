<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Adjust before deciding" of a quote that waits for prices, inside its decision form (default.php):
 * the lines' unit prices next to their list prices, the quote's discount and the store's internal note.
 * "Apply" saves them (ConfigboxControllerApprovals::adjust() - ConfigboxQuotePricing::savePrices(), the
 * same as the back office and the pricing page); releasing takes what the fields hold.
 *
 * The decision form sets, right before rendering it, $this->adjustItem (ConfigboxApprovals::getItem()) and
 * $this->adjustEntry ($this->adjust[key]) - this item's, every round anew.
 *
 * @var $this ConfigboxViewApprovals
 */
$item = $this->adjustItem;
$adjust = $this->adjustEntry;

$d = $adjust['detail'];
$quote = $d['quote'];
$currency = (string) $quote->currency;
$editable = $adjust['maySetPrices'];
$fieldPrefix = 'cb-approval-adjust-'.$item->key;
$belowList = ConfigboxLinePrices::getBelowListLines((int) $quote->id);
$totals = !empty($d['projection']['totals']) ? $d['projection']['totals'] : null;
?>
<details class="cb-approval-adjust"<?php echo ($this->open === $item->key) ? ' open="open"' : '';?>>
	<summary class="cb-approval-adjust-toggle">
		<span class="cb-approval-adjust-chevron" aria-hidden="true"></span>
		<span class="cb-approval-adjust-title"><?php echo KText::_('APPROVALS_ADJUST_TITLE', 'Adjust before deciding');?></span>
		<span class="c2p-muted cb-approval-adjust-what"><?php echo $editable
			? KText::_('APPROVALS_ADJUST_WHAT', 'Prices, discount, internal note')
			: KText::_('APPROVALS_ADJUST_WHAT_NOTE', 'Internal note');?></span>
	</summary>

	<div class="cb-approval-adjust-body">

		<?php if ($belowList) { ?>
			<div class="cb-notice cb-approval-below-list below-list-warning" role="status">
				<div class="fw-semibold"><?php echo KText::_('LINE_PRICES_BELOW_LIST_TITLE', 'Below the list price');?></div>
				<ul class="mb-0">
					<?php foreach (ConfigboxLinePrices::describeBelowList($belowList, $currency) as $sentence) { ?>
						<li><?php echo hsc($sentence);?></li>
					<?php } ?>
				</ul>
			</div>
		<?php } ?>

		<div class="c2p-table-wrap cb-line-cards-wrap">
			<table class="c2p-table cb-approval-adjust-lines cb-line-cards">
				<thead>
					<tr>
						<th><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
						<th class="text-end"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
						<th class="text-end"><?php echo KText::_('LINE_PRICES_LIST_UNIT', 'List price, net');?></th>
						<th class="text-end"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?> (<?php echo hsc($currency);?>)</th>
						<th class="text-end"><?php echo KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($d['lines'] as $line) {
						$listUnit = Commerce2QuoteService::decimal($line['calculatedUnitNet']);
						$fieldId = $fieldPrefix.'-unit-'.(int) $line['id']; ?>
						<tr class="cb-approval-adjust-line<?php echo $line['own'] ? ' is-own' : '';?>" data-line-id="<?php echo (int) $line['id'];?>">
							<td>
								<div class="fw-semibold"><?php echo hsc($line['title']);?></div>
								<?php if ($line['code'] !== '') { ?><div class="c2p-muted small"><?php echo KText::_('QUOTE_PRICING_CODE', 'Configuration code');?>: <?php echo hsc($line['code']);?></div><?php } ?>
							</td>
							<td class="text-end" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_LINE_QTY'));?>"><?php echo (int) $line['quantity'];?></td>
							<td class="text-end cb-approval-adjust-list-unit" data-label="<?php echo hsc(KText::_('LINE_PRICES_LIST_UNIT', 'List price, net'));?>"><?php echo hsc(cbdocprice($line['calculatedUnitNet'], $currency));?></td>
							<td class="text-end cb-line-cards-input" data-label="<?php echo hsc(KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net').' ('.$currency.')');?>">
								<?php if ($editable) { ?>
									<div class="cb-quote-pricing-unit-wrap">
										<label class="visually-hidden" for="<?php echo hsc($fieldId);?>"><?php echo KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');?></label>
										<input type="text" inputmode="decimal" class="cb-field cb-field-price cb-approval-unit-price" id="<?php echo hsc($fieldId);?>" name="<?php echo hsc(ConfigboxLinePrices::fieldName((int) $line['id']));?>" value="<?php echo hsc(Commerce2QuoteService::decimal($line['unitNet']));?>" data-list-price="<?php echo hsc($listUnit);?>" data-number="1" data-msg-number="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'));?>" data-msg-negative="<?php echo hsc(KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.'));?>" />
										<button type="button" class="cb-link cb-quote-pricing-reset"<?php echo $line['own'] ? '' : ' hidden';?>><?php echo KText::_('LINE_PRICES_RESET', 'Back to the list price');?></button>
									</div>
								<?php } else { ?>
									<?php echo hsc(Commerce2QuoteService::decimal($line['unitNet']));?>
								<?php } ?>
								<?php if ($line['own']) { ?>
									<div class="c2p-muted small cb-approval-adjust-own"><?php echo hsc($line['belowList'] ? KText::_('LINE_PRICES_OWN_BELOW_LIST', 'Own price, below the list price') : KText::_('LINE_PRICES_OWN', 'Own price'));?><?php echo ($line['ownBy'] !== '') ? ' · '.hsc($line['ownBy']) : '';?></div>
								<?php } ?>
							</td>
							<td class="text-end cb-approval-adjust-line-total" data-label="<?php echo hsc(KText::_('QUOTE_PRICING_LINE_TOTAL', 'Line total, net'));?>"><?php echo hsc(cbdocprice($line['totalNet'], $currency));?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>

		<?php if ($totals) { ?>
			<dl class="c2p-facts cb-facts-compact cb-approval-adjust-totals">
				<?php if ((float) $totals['discount'] != 0.0) { ?>
					<dt><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?><?php echo ($quote->discount_pct !== null) ? ' ('.hsc(rtrim(rtrim(Commerce2QuoteService::decimal($quote->discount_pct), '0'), '.')).' %)' : '';?></dt>
					<dd class="cb-approval-adjust-discount"><?php echo hsc(cbdocprice(-abs((float) $totals['discount']), $currency));?></dd>
				<?php } ?>
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt>
				<dd class="cb-approval-adjust-total-net"><?php echo hsc(cbdocprice($totals['net'], $currency));?></dd>
			</dl>
		<?php } ?>

		<div class="cb-approval-adjust-fields">
			<?php if ($editable) { ?>
				<div class="c2p-field cb-approval-adjust-discount-field">
					<label for="<?php echo hsc($fieldPrefix.'-discount');?>"><?php echo KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote');?> (%)</label>
					<input type="text" inputmode="decimal" class="cb-field cb-approval-discount-input" id="<?php echo hsc($fieldPrefix.'-discount');?>" name="discount_pct" value="<?php echo ($quote->discount_pct !== null) ? hsc(rtrim(rtrim(Commerce2QuoteService::decimal($quote->discount_pct), '0'), '.')) : '';?>" />
				</div>
			<?php } ?>
			<div class="c2p-field cb-approval-adjust-note-field">
				<label for="<?php echo hsc($fieldPrefix.'-note');?>"><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></label>
				<textarea class="cb-field cb-approval-internal-note" id="<?php echo hsc($fieldPrefix.'-note');?>" name="internal_note" rows="2"><?php echo hsc($d['internalNote']);?></textarea>
				<div class="c2p-field-hint"><?php echo KText::_('QUOTE_INTERNAL_NOTE_HINT', 'Only your store\'s people see this note - never the customer or the sales partner.');?></div>
			</div>
		</div>

		<?php if (!$editable && $adjust['pricesBlocker'] !== '') { ?>
			<p class="c2p-muted small cb-approval-adjust-locked"><?php echo hsc($adjust['pricesBlocker']);?></p>
		<?php } ?>

		<div class="cb-approval-adjust-actions">
			<button type="submit" name="adjust" value="1" class="cb-btn cb-btn-outline cb-approval-adjust-apply"><?php echo KText::_('APPROVALS_ADJUST_APPLY', 'Apply');?></button>
			<span class="c2p-muted small"><?php echo KText::_('APPROVALS_ADJUST_HINT', 'Apply saves your changes without deciding. The customer sees no prices until you release them.');?></span>
		</div>
	</div>
</details>
