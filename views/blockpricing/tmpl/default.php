<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The selections overview: one table per page, behind a header that opens and closes it (chevron,
 * aria-expanded - configbox/disclosure), then the totals. Rendered once for regular and once for
 * recurring pricing where the product has both. configurator.js (blockPricing) keeps the figures and
 * the answers current by the classes on the cells.
 *
 * @var $this ConfigboxViewBlockpricing
 */
$showFigures = ($this->canSeePricing && $this->showPrices);
$isB2c = ($this->mode == 'b2c');
$quantity = intval($this->pricing['quantity']);
?>
<div class="pricing <?php echo hsc($this->cssClass);?> pricing-product-<?php echo (int) $this->productId;?>">

	<?php if ($this->showPricingTitle && !empty($this->pricing[$this->labelKey])) { ?>
		<h3 class="cb-eyebrow pricing-title"><?php echo hsc($this->pricing[$this->labelKey]);?></h3>
	<?php } ?>

	<?php if ($this->showPages) { ?>

		<?php if ($this->pricing['total']['productPrice'] != 0 && $showFigures) { ?>
			<table class="cb-summary-table pricing-product">
				<tbody>
					<tr>
						<th scope="row" class="item-name"><?php echo hsc(KText::_('Base price'));?></th>
						<td class="cb-summary-price item-price"><?php echo cbprice($this->pricing['total'][$this->productPriceKey]);?></td>
					</tr>
				</tbody>
			</table>
		<?php } ?>

		<div class="configurator-page-list">
			<?php foreach ($this->pricing['tree']['pages'] as $pageId => $page) {
				$hasRows = ($this->showQuestions && count($page['questions']) != 0);
				$expanded = ($this->expandPages == 1 || ($this->expandPages == 2 && intval($this->pageId) == $pageId));
				$panelId = 'cb-summary-'.$this->cssClass.'-'.intval($pageId);
				?>
				<div class="configurator-page configurator-page-<?php echo intval($pageId);?>">

					<?php if ($hasRows) { ?>
						<button type="button" class="cb-disclosure cb-disclosure-row configurator-page-title" aria-expanded="<?php echo $expanded ? 'true' : 'false';?>" aria-controls="<?php echo $panelId;?>">
					<?php } else { ?>
						<div class="cb-disclosure-row cb-summary-group-static configurator-page-title">
					<?php } ?>
							<span class="item-name"><?php echo hsc($page['pageTitle']);?></span>
							<?php if ($showFigures && $this->showQuestionPrices) { ?>
								<span class="cb-summary-group-price item-price pricing-configurator-page pricing-configurator-page-<?php echo intval($pageId);?>"><?php echo cbprice($page[$this->priceKey], true, true);?></span>
							<?php } ?>
					<?php echo $hasRows ? '</button>' : '</div>';?>

					<?php if ($hasRows) { ?>
						<table class="cb-summary-table question-list" id="<?php echo $panelId;?>"<?php echo $expanded ? '' : ' hidden';?>>
							<tbody>
								<?php foreach ($page['questions'] as $questionId => $question) { ?>
									<?php if ($question['showInOverview'] == 0) continue;?>
									<tr class="<?php echo hsc($question['cssClassesList']);?>">
										<th scope="row" class="question-item-title"><?php echo hsc($question['questionTitle']);?></th>
										<?php // Unanswered: the cell stays empty and the stylesheet puts the dash in it, as configurator.js (updateSelection) does when an answer is taken back - not the type's "No file uploaded" ?>
										<td class="<?php echo hsc($question['cssClassesOutputValue']);?>"><?php /* HTML-safe already, see the view */ echo $question['showButHidden'] ? '' : $question['outputValue'];?></td>
										<?php if ($showFigures && $this->showQuestionPrices) { ?>
											<td class="cb-summary-price <?php echo hsc($question['cssClassesPrice']);?>"><?php echo cbprice($question[$this->priceKey], true, true);?></td>
										<?php } ?>
									</tr>
								<?php } ?>
							</tbody>
						</table>
					<?php } ?>

				</div>
			<?php } ?>
		</div>

	<?php } ?>

	<?php if ($showFigures) { ?>

		<table class="cb-summary-table cb-summary-totals <?php echo $isB2c ? 'totals-b2c' : 'totals-b2b';?>">
			<tbody>

				<tr class="total-per-item"<?php echo ($quantity == 1) ? ' hidden' : '';?>>
					<?php if ($isB2c) { ?>
						<th scope="row"><?php echo hsc(KText::_('SUMMARY_PRICE_PER_ITEM', 'Price per item'));?></th>
						<td class="cb-summary-price pricing-per-item-gross"><?php echo cbprice($this->pricing['total'][$this->pricePerItemGrossKey]);?></td>
					<?php } else { ?>
						<th scope="row"><?php echo hsc(KText::_('SUMMARY_NET_PRICE_PER_ITEM', 'Net price per item'));?></th>
						<td class="cb-summary-price pricing-per-item-net"><?php echo cbprice($this->pricing['total'][$this->pricePerItemNetKey]);?></td>
					<?php } ?>
				</tr>

				<?php if ($isB2c && $this->showNetInB2c) { ?>
					<tr class="total-net">
						<th scope="row"><?php echo $this->getQuantityLabel(KText::_('SUMMARY_NET_PRICE', 'Net price'), KText::_('SUMMARY_NET_PRICE_FOR_ITEMS', 'Net price for %s items'));?></th>
						<td class="cb-summary-price pricing-total-net"><?php echo cbprice($this->pricing['total'][$this->totalNetKey]);?></td>
					</tr>
				<?php } ?>

				<?php if ($isB2c && $this->isRegular && ($this->showDelivery || $this->showPayment)) { ?>
					<tr class="total-gross">
						<th scope="row"><?php echo $this->getQuantityLabel(KText::_('SUMMARY_PRICE', 'Price'), KText::_('SUMMARY_PRICE_FOR_ITEMS', 'Price for %s items'));?></th>
						<td class="cb-summary-price pricing-total-gross"><?php echo cbprice($this->pricing['total'][$this->totalGrossKey]);?></td>
					</tr>
				<?php } ?>

				<?php if (!$isB2c) { ?>
					<tr class="total-net">
						<th scope="row"><?php echo $this->getQuantityLabel(KText::_('SUMMARY_NET_PRICE', 'Net price'), KText::_('SUMMARY_NET_PRICE_FOR_ITEMS', 'Net price for %s items'));?></th>
						<td class="cb-summary-price pricing-total-net"><?php echo cbprice($this->pricing['total'][$this->totalNetKey]);?></td>
					</tr>
				<?php } ?>

				<?php if ($this->isRegular && $this->showDelivery) { ?>
					<tr class="delivery-cost"<?php echo empty($this->pricing['delivery']['title']) ? ' hidden' : '';?>>
						<th scope="row"><?php echo hsc(KText::_('Delivery'));?>: <span class="best-delivery-title"><?php echo hsc($this->pricing['delivery']['title'] ?? '');?></span></th>
						<td class="cb-summary-price pricing-total-delivery-<?php echo $isB2c ? 'gross' : 'net';?>"><?php echo isset($this->pricing['delivery'][$isB2c ? 'priceGross' : 'priceNet']) ? cbprice($this->pricing['delivery'][$isB2c ? 'priceGross' : 'priceNet']) : '';?></td>
					</tr>
				<?php } ?>

				<?php if ($this->isRegular && $this->showPayment) { ?>
					<tr class="payment-cost"<?php echo empty($this->pricing['payment']['title']) ? ' hidden' : '';?>>
						<th scope="row"><?php echo hsc(KText::_('Payment'));?>: <span class="best-payment-title"><?php echo hsc($this->pricing['payment']['title'] ?? '');?></span></th>
						<td class="cb-summary-price pricing-total-payment-<?php echo $isB2c ? 'gross' : 'net';?>"><?php echo isset($this->pricing['payment'][$isB2c ? 'priceGross' : 'priceNet']) ? cbprice($this->pricing['payment'][$isB2c ? 'priceGross' : 'priceNet']) : '';?></td>
					</tr>
				<?php } ?>

				<?php if (!$isB2c && $this->showTaxes) { ?>
					<?php if ($this->isRegular) { ?>
						<?php foreach ($this->pricing['taxes'] as $taxRate => $taxAmount) { ?>
							<tr class="taxes">
								<th scope="row"><?php echo KText::sprintf('Plus %s tax', cbtaxrate($taxRate));?></th>
								<td class="cb-summary-price pricing-taxrate-<?php echo str_replace('.', '-', $taxRate);?>"><?php echo cbprice($taxAmount);?></td>
							</tr>
						<?php } ?>
					<?php } else { ?>
						<tr class="total-tax">
							<th scope="row"><?php echo KText::sprintf('Plus %s tax', cbtaxrate($this->pricing['total']['productTaxRateRecurring']));?></th>
							<td class="cb-summary-price pricing-total-tax"><?php echo cbprice($this->pricing['total']['priceRecurringTax']);?></td>
						</tr>
					<?php } ?>
				<?php } ?>

			</tbody>
			<tfoot>

				<tr class="cb-summary-grand total-gross">
					<?php if ($this->isRegular && ($this->showDelivery || $this->showPayment)) { ?>
						<th scope="row"><?php echo $isB2c ? $this->getQuantityLabel(KText::_('SUMMARY_TOTAL', 'Total'), KText::_('SUMMARY_TOTAL_FOR_ITEMS', 'Total for %s items')) : $this->getQuantityLabel(KText::_('SUMMARY_GROSS_TOTAL', 'Gross total'), KText::_('SUMMARY_GROSS_TOTAL_FOR_ITEMS', 'Gross total for %s items'));?></th>
						<td class="cb-summary-price pricing-total-plus-extras-gross"><?php echo cbprice($this->pricing['totalPlusExtras']['priceGross']);?></td>
					<?php } else { ?>
						<th scope="row"><?php echo $isB2c ? $this->getQuantityLabel(KText::_('SUMMARY_TOTAL', 'Total'), KText::_('SUMMARY_TOTAL_FOR_ITEMS', 'Total for %s items')) : $this->getQuantityLabel(KText::_('SUMMARY_GROSS_TOTAL', 'Gross total'), KText::_('SUMMARY_GROSS_TOTAL_FOR_ITEMS', 'Gross total for %s items'));?></th>
						<td class="cb-summary-price pricing-total-gross"><?php echo cbprice($this->pricing['total'][$this->totalGrossKey]);?></td>
					<?php } ?>
				</tr>

				<?php if ($isB2c && $this->showTaxes) { ?>
					<?php if ($this->isRegular) { ?>
						<?php foreach ($this->pricing['taxes'] as $taxRate => $taxAmount) { ?>
							<tr class="taxes">
								<th scope="row"><?php echo KText::sprintf('Including %s tax', cbtaxrate($taxRate));?></th>
								<td class="cb-summary-price pricing-taxrate-<?php echo str_replace('.', '-', $taxRate);?>"><?php echo cbprice($taxAmount);?></td>
							</tr>
						<?php } ?>
					<?php } else { ?>
						<tr class="total-tax">
							<th scope="row"><?php echo KText::sprintf('Including %s tax', cbtaxrate($this->pricing['total']['productTaxRateRecurring']));?></th>
							<td class="cb-summary-price pricing-total-tax"><?php echo cbprice($this->pricing['total']['priceTax']);?></td>
						</tr>
					<?php } ?>
				<?php } ?>

			</tfoot>
		</table>

	<?php } elseif ($this->showPricesOnRequest) { ?>

		<p class="cb-notice cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>

	<?php } ?>

</div>
