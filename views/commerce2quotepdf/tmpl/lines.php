<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// Shared by every layout (quotes, order confirmation, invoice): the lines, the totals, the buyer's note.
// The totals name each tax rate with the net amount it is charged on - an invoice must - and an invoice the store's
// registration number for a named tax beside it ($taxRate['registration'], "GST no. …").
// A quote whose prices are not released arrives without money keys, and none are printed.
?>
<?php if (!$this->showPrices) { ?>
	<div class="notice prices-on-request"><?php echo KText::_('COMMERCE2_PDF_PRICES_ON_REQUEST', 'Prices on request. This document lists what was asked for; the prices follow once we have released them.');?></div>
<?php } ?>

<table class="lines">
	<thead>
		<tr>
			<th style="width: 6%;"><?php echo KText::_('COMMERCE2_PDF_POS', 'Pos.');?></th>
			<th><?php echo KText::_('COMMERCE2_STORE_LINE_ITEM');?></th>
			<th class="num" style="width: 9%;"><?php echo KText::_('COMMERCE2_STORE_LINE_QTY');?></th>
			<?php if ($this->showPrices) { ?>
				<th class="num" style="width: 18%;"><?php echo KText::_('COMMERCE2_PDF_UNIT_PRICE', 'Unit price');?></th>
				<th class="num" style="width: 18%;"><?php echo KText::_('COMMERCE2_PDF_LINE_TOTAL', 'Total');?></th>
			<?php } ?>
		</tr>
	</thead>
	<tbody>
		<?php
		// A line is a row for the product and one row per selection. The renderer never splits a table row
		// over two pages, so a line whose configuration is taller than a page, kept in ONE row, ran into the
		// footer and lost the rest. As rows, the page can break between them; each row says "do not break
		// after me" while the line still fits on a page (KEEP_WHOLE_UP_TO selections), so an ordinary line
		// moves to the next page as a whole. A longer one keeps its head and first selections together and
		// lets the rest run on - holding it together would again ask for more than a page.
		$keepWholeUpTo = 25;
		$columns = $this->showPrices ? 5 : 3;
		foreach ($this->quote['lines'] as $index => $line) {
			// The selections as the quote and order pages list them (by page, in the reader's language), else as
			// the document has them: rows of a page title or a question with its answer
			$selections = array();
			if (isset($line['lineId']) && isset($this->selectionGroups[(int) $line['lineId']])) {
				$groups = $this->selectionGroups[(int) $line['lineId']];
				foreach ($groups as $group) {
					if (count($groups) > 1 && $group['title'] !== '') {
						$selections[] = array('page' => $group['title']);
					}
					foreach ($group['items'] as $item) {
						$selections[] = array('question' => $item['question'], 'value' => $item['answer']);
					}
				}
			} elseif ($line['selections']) {
				$selections = array_values($line['selections']);
			}
			$rowCount = 1 + count($selections);
			$keepRows = (count($selections) <= $keepWholeUpTo) ? $rowCount - 1 : 3;
			$rowClass = function($row) use ($rowCount, $keepRows) {
				$classes = array();
				if ($row < $keepRows) { $classes[] = 'keep-with-next'; }
				if ($row === $rowCount - 1) { $classes[] = 'line-end'; }
				return implode(' ', $classes);
			};
			?>
			<tr class="line line-head <?php echo $rowClass(0);?>">
				<td><?php echo (int) $index + 1;?></td>
				<td>
					<div class="item-title"><?php echo hsc($line['title']);?></div>
					<?php if ($line['sku'] !== '') { ?><div class="sku"><?php echo hsc($line['sku']);?></div><?php } ?>
					<?php if ($this->showConfigurationCode && !empty($line['configurationCode'])) { ?><div class="sku configuration-code"><?php echo KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code');?>: <?php echo hsc($line['configurationCode']);?></div><?php } ?>
				</td>
				<td class="num"><?php echo ConfigboxCurrencyHelper::getFormattedInteger($line['quantity']);?></td>
				<?php if ($this->showPrices) { ?>
					<?php list($unitPrice, $lineTotal) = $this->linePrices($line);?>
					<td class="num unit-price"><?php echo $this->money($unitPrice);?></td>
					<td class="num line-total">
						<?php echo $this->money($lineTotal);?>
						<?php if (count($this->taxRates) > 1) { ?><div class="sku line-tax-rate"><?php echo KText::sprintf($this->b2b ? '(excl. %s tax)' : '(incl. %s tax)', cbtaxrate($line['taxRate']));?></div><?php } ?>
					</td>
				<?php } ?>
			</tr>
			<?php foreach ($selections as $selectionIndex => $selection) { ?>
				<?php if (isset($selection['page'])) { ?>
					<tr class="line-selection line-selection-page <?php echo $rowClass($selectionIndex + 1);?>">
						<td></td>
						<td class="selection-page"><?php echo hsc($selection['page']);?></td>
						<td colspan="<?php echo $columns - 2;?>"></td>
					</tr>
				<?php } else { ?>
					<tr class="line-selection <?php echo $rowClass($selectionIndex + 1);?>">
						<td></td>
						<td class="selection"><span class="question"><?php echo hsc($selection['question']);?>:</span> <?php echo hsc($selection['value']);?></td>
						<td colspan="<?php echo $columns - 2;?>"></td>
					</tr>
				<?php } ?>
			<?php } ?>
		<?php } ?>
	</tbody>
</table>

<?php if ($this->showPrices) { ?>
	<?php // One block: the totals never split over two pages ("Total" alone at the top of the next one) ?>
	<div class="totals-block">
	<table class="totals">
		<?php
		// A discount on the whole document: the lines' sum, then the discount - the net total and the tax per
		// rate below are what is left after it (each rate reduced by its share, ConfigboxDocumentDiscount).
		$documentDiscount = isset($this->quote['totals']['discount']) ? (float) $this->quote['totals']['discount'] : 0.0;
		if ($documentDiscount != 0.0) { ?>
			<tr class="subtotal">
				<td><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></td>
				<td class="num"><?php echo $this->money($this->b2b ? (float) $this->quote['totals']['net'] + $documentDiscount : (float) $this->quote['totals']['gross'] + $documentDiscount + $this->getDiscountTax());?></td>
			</tr>
			<tr class="discount">
				<td><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></td>
				<td class="num">-<?php echo $this->money($this->b2b ? $documentDiscount : $documentDiscount + $this->getDiscountTax());?></td>
			</tr>
		<?php } ?>
		<?php if ($this->b2b) { ?>
			<tr class="net">
				<td><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></td>
				<td class="num"><?php echo $this->money($this->quote['totals']['net']);?></td>
			</tr>
			<?php foreach ($this->taxRates as $taxRate) { ?>
				<tr class="tax tax-rate">
					<?php if (!empty($taxRate['name'])) { ?>
					<td><?php echo hsc(sprintf(KText::_('COMMERCE2_PDF_NAMED_TAX_PLUS_ON', 'Plus %s on %s'), Commerce2QuoteService::taxAtRateLabel($taxRate['rate'], $taxRate['name']), ConfigboxCurrencyHelper::getFormatted($taxRate['taxable'], false).' '.$this->quote['currency']).(!empty($taxRate['registration']) ? ' ('.$taxRate['registration'].')' : ''));?></td>
					<?php } else { ?>
					<td><?php echo hsc(sprintf(KText::_('COMMERCE2_PDF_TAX_PLUS_ON', 'Plus %s tax on %s'), cbtaxrate($taxRate['rate']), ConfigboxCurrencyHelper::getFormatted($taxRate['taxable'], false).' '.$this->quote['currency']));?></td>
					<?php } ?>
					<td class="num"><?php echo $this->money($taxRate['tax']);?></td>
				</tr>
			<?php } ?>
			<?php // What the host shop (Magento) adds: its shipping, and the tax on that
			if ($this->hostCharges) { ?>
				<tr class="host-shipping">
					<td><?php echo hsc($this->hostCharges['shippingTitle'] ?: KText::_('COMMERCE2_STORE_HOST_SHIPPING', 'Shipping'));?></td>
					<td class="num"><?php echo $this->money($this->hostCharges['shippingNet']);?></td>
				</tr>
				<?php if ($this->hostCharges['taxOnTop'] != 0.0) { ?>
					<tr class="tax host-shipping-tax">
						<td><?php echo KText::_('COMMERCE2_STORE_HOST_SHIPPING_TAX', 'Tax on shipping');?></td>
						<td class="num"><?php echo $this->money($this->hostCharges['taxOnTop']);?></td>
					</tr>
				<?php } ?>
			<?php } ?>
			<tr class="grand">
				<td><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></td>
				<td class="num"><?php echo $this->money($this->hostCharges ? $this->hostCharges['grandTotal'] : $this->quote['totals']['gross']);?></td>
			</tr>
		<?php } else { ?>
			<?php if ($this->hostCharges) { ?>
				<tr class="host-goods">
					<td><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></td>
					<td class="num"><?php echo $this->money($this->quote['totals']['gross']);?></td>
				</tr>
				<tr class="host-shipping">
					<td><?php echo hsc($this->hostCharges['shippingTitle'] ?: KText::_('COMMERCE2_STORE_HOST_SHIPPING', 'Shipping'));?></td>
					<td class="num"><?php echo $this->money($this->hostCharges['shippingNet'] + $this->hostCharges['taxOnTop']);?></td>
				</tr>
			<?php } ?>
			<tr class="grand">
				<td><?php echo KText::_('Total including tax');?></td>
				<td class="num"><?php echo $this->money($this->hostCharges ? $this->hostCharges['grandTotal'] : $this->quote['totals']['gross']);?></td>
			</tr>
			<?php foreach ($this->taxRates as $taxRate) { ?>
				<tr class="tax tax-rate tax-included">
					<?php if (!empty($taxRate['name'])) { ?>
					<td><?php echo hsc(sprintf(KText::_('COMMERCE2_PDF_NAMED_TAX_INCL_ON', 'Incl. %s on net %s'), Commerce2QuoteService::taxAtRateLabel($taxRate['rate'], $taxRate['name']), ConfigboxCurrencyHelper::getFormatted($taxRate['taxable'], false).' '.$this->quote['currency']).(!empty($taxRate['registration']) ? ' ('.$taxRate['registration'].')' : ''));?></td>
					<?php } else { ?>
					<td><?php echo hsc(sprintf(KText::_('COMMERCE2_PDF_TAX_INCL_ON', 'Incl. %s tax on net %s'), cbtaxrate($taxRate['rate']), ConfigboxCurrencyHelper::getFormatted($taxRate['taxable'], false).' '.$this->quote['currency']));?></td>
					<?php } ?>
					<td class="num"><?php echo $this->money($taxRate['tax']);?></td>
				</tr>
			<?php } ?>
			<?php if ($this->hostCharges && $this->hostCharges['taxOnTop'] != 0.0) { ?>
				<tr class="tax tax-included host-shipping-tax">
					<td><?php echo KText::_('COMMERCE2_STORE_HOST_SHIPPING_TAX', 'Tax on shipping');?></td>
					<td class="num"><?php echo $this->money($this->hostCharges['taxOnTop']);?></td>
				</tr>
			<?php } ?>
		<?php } ?>
	</table>
	</div>
<?php } ?>

<?php if ($this->showPrices && $this->taxTreatment && $this->taxTreatment->note !== '') { ?>
	<div class="tax-exemption-note">
		<div><?php echo hsc($this->taxTreatment->note);?></div>
		<?php if ($this->taxTreatment->sellerVatId !== '') { ?><div><?php echo hsc(sprintf(KText::_('TAX_TREATMENT_SELLER_VAT_ID', 'Our VAT ID %s'), $this->taxTreatment->sellerVatId));?></div><?php } ?>
		<?php if ($this->taxTreatment->buyerVatId !== '') { ?><div><?php echo hsc(sprintf(KText::_('TAX_TREATMENT_CUSTOMER_VAT_ID', 'Customer VAT ID %s'), $this->taxTreatment->buyerVatId));?></div><?php } ?>
		<?php $vatIdCheck = $this->taxTreatment->vatIdCheck; ?>
		<?php $proof = $vatIdCheck ? $this->vatIdProofLine($vatIdCheck->status, $vatIdCheck->checkedAt, $vatIdCheck->ref) : ''; ?>
		<?php if ($proof !== '') { ?><div class="cb-vat-id-check-line"><?php echo hsc($proof);?></div><?php } ?>
	</div>
<?php } ?>

<?php if (!empty($this->quote['note']) && $this->layout !== 'customer') { ?>
	<div class="buyer-note">
		<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_YOUR_NOTE', 'Your note');?></div>
		<div><?php echo nl2br(hsc($this->quote['note']));?></div>
	</div>
<?php } ?>

<?php
// A quote says that it binds nobody yet; the order confirmation and the invoice do not. Its validity is
// in the details at the top (meta.php) and not repeated here.
if (in_array($this->layout, array('default', 'partner', 'customer'), true)) { ?>
	<div class="non-binding-note"><?php echo KText::_('COMMERCE2_QUOTE_NON_BINDING', 'This quote is non-binding.');?></div>
<?php } ?>
