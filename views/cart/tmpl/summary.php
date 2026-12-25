<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The summary card's figures. Rendered with the page and on its own as the answer of
 * cart::reloadCartSummary - after a quantity change on the cart page, and under an open classic checkout
 * whenever the address, delivery or payment changes (the delivery and payment fees are rows of their own).
 * Without a total: the sentence that says why (nototal.php), or nothing where this customer sees no prices at all.
 *
 * With Commerce on, the figures are the ones the quote or order made from this cart would get, taxed for
 * the customer's default address (ConfigboxViewCart::$commercePreview); the line below says which address.
 */
// Asked for without a cart (a session that has none, or an emptied one): say so, figures there are none
if (empty($this->cart) || empty($this->cart->positions)) { ?>
	<div class="cart-summary cart-summary-empty">
		<p class="cb-hint"><?php echo KText::_('You have no products in your cart.');?></p>
	</div>
	<?php
	return;
}
// Net or gross: the customer group's B2B/B2C mode through the one rule (ConfigboxPrices::groupShowsNet)
$showNet = ConfigboxPrices::groupShowsNet($this->cart->groupData->b2b_mode, ConfigboxBuyerType::getCurrent());
$commerce = $this->commerceFigures;
$commerceTreatment = $commerce ? $this->commercePreview->treatment : null;
$hasDiscount = $commerce ? ($commerce->discount != 0.0) : ($this->cart->totalDiscountNet != 0 or $this->cart->totalDiscountRecurringNet != 0);
$isVatFree = $commerce ? (bool) $commerceTreatment->exempt : (bool) $this->cart->isVatFree;
$recurring = ($this->cart->usesRecurring && $this->displayRecurringPricing);
// The cart page itself, not the figures under an open checkout: only there do the "chosen for you" hints apply
$onCartPage = $this->mayReleaseAbandonedCheckout || KRequest::getInt('commerce_figures', 0) === 1;

// The lines before the discount
$linesTotal = 0.0;
foreach ($this->cart->positions as $positionId => $position) {
	$linesTotal += $commerce
		? ($showNet ? $commerce->lines[$positionId]->net : $commerce->lines[$positionId]->gross)
		: ($showNet ? $position->totalUnreducedNet : $position->totalUnreducedGross);
}
?>
<div class="cart-summary cart-summary-<?php echo $showNet ? 'b2b' : 'b2c';?><?php echo ($this->displayPricing || $this->noTotalSentence !== '') ? '' : ' cart-summary-no-figures';?>">

	<?php if ($this->displayPricing) { ?>

		<table class="cb-summary-table cb-cart-summary-table">

			<?php if ($recurring) { ?>
				<thead>
					<tr>
						<td></td>
						<th scope="col" class="cb-summary-price item-price-recurring"><?php echo hsc($this->cart->labelRecurring);?></th>
						<th scope="col" class="cb-summary-price"><?php echo hsc($this->cart->labelRegular);?></th>
					</tr>
				</thead>
			<?php } ?>

			<tbody>

				<?php if ($hasDiscount) { ?>
					<tr class="sub-total sub-total-lines">
						<th scope="row"><?php echo KText::_('Products');?></th>
						<?php if ($recurring) { ?>
							<td class="cb-summary-price item-price item-price-recurring"><?php echo cbprice($showNet ? $this->cart->totalUnreducedRecurringNet : $this->cart->totalUnreducedRecurringGross);?></td>
						<?php } ?>
						<td class="cb-summary-price item-price"><?php echo cbprice($linesTotal);?></td>
					</tr>
					<tr class="sub-total sub-total-discount">
						<?php // A customer group's discount without a title of its own still needs a name: "(-8%)" alone read as nothing ?>
						<?php $discountTitle = trim($this->cart->discount->title.' '.$this->cart->discountRecurring->title); ?>
						<th scope="row">
							<span class="discount-title"><?php echo hsc(($discountTitle !== '') ? $discountTitle : KText::_('CART_DISCOUNT_FALLBACK', 'Discount'));?></span>
							<?php if ($this->cart->discount->percentage) { ?>
								<span class="discount-percentage"><?php echo KText::sprintf($recurring ? '(%s regular, %s recurring)' : '(%s)', cbtaxrate($this->cart->discount->percentage), cbtaxrate($this->cart->discountRecurring->percentage));?></span>
							<?php } ?>
						</th>
						<?php if ($recurring) { ?>
							<td class="cb-summary-price item-price item-price-recurring"><?php echo cbprice($showNet ? $this->cart->totalDiscountRecurringNet : $this->cart->totalDiscountRecurringGross);?></td>
						<?php } ?>
						<td class="cb-summary-price item-price"><?php echo cbprice($commerce ? -($showNet ? $commerce->discount : $commerce->discountGross) : ($showNet ? $this->cart->totalDiscountNet : $this->cart->totalDiscountGross));?></td>
					</tr>
				<?php } ?>

				<tr class="sub-total sub-total-merchandise">
					<th scope="row"><?php echo $showNet ? KText::_('Net price') : KText::_('CART_SUBTOTAL', 'Subtotal');?></th>
					<?php if ($recurring) { ?>
						<td class="cb-summary-price item-price item-price-recurring"><?php echo cbprice($showNet ? $this->cart->totalRecurringNet : $this->cart->totalRecurringGross);?></td>
					<?php } ?>
					<td class="cb-summary-price item-price"><?php echo cbprice($commerce ? ($showNet ? $commerce->net : $commerce->gross) : ($showNet ? $this->cart->totalNet : $this->cart->totalGross));?></td>
				</tr>

				<?php if ($this->cart->delivery && $this->deliveryIsDisabled == 0) { ?>
					<tr class="sub-total sub-total-delivery">
						<th scope="row">
							<span class="delivery-text"><?php echo ($this->cart->delivery->priceNet != 0) ? KText::_('Plus delivery') : KText::_('Delivery:');?></span>
							<span class="delivery-title"><?php echo hsc($this->cart->delivery->title);?></span>
							<?php if ($this->cart->delivery->deliverytime) { ?>
								<span class="cb-hint delivery-time"><?php echo KText::sprintf('Delivery time %s days', $this->cart->delivery->deliverytime);?></span>
							<?php } ?>
						</th>
						<?php if ($recurring) { ?>
							<td class="cb-summary-price item-price-recurring"></td>
						<?php } ?>
						<td class="cb-summary-price item-price item-price-payable"><?php echo cbprice($showNet ? $this->cart->delivery->priceNet : $this->cart->delivery->priceGross, true);?></td>
					</tr>
				<?php } ?>

				<?php if ($this->cart->payment) { ?>
					<tr class="sub-total sub-total-payment">
						<th scope="row">
							<span class="payment-text"><?php echo ($this->cart->payment->priceNet != 0) ? KText::_('Plus payment fee') : KText::_('Payment method').':';?></span>
							<span class="payment-title"><?php echo hsc($this->cart->payment->title);?></span>
						</th>
						<?php if ($recurring) { ?>
							<td class="cb-summary-price item-price-recurring"></td>
						<?php } ?>
						<td class="cb-summary-price item-price item-price-payable"><?php echo cbprice($showNet ? $this->cart->payment->priceNet : $this->cart->payment->priceGross);?></td>
					</tr>
				<?php } ?>

				<?php if ($commerce && !$isVatFree) { ?>
					<?php foreach ($this->commerceTaxRows as $tax) { ?>
						<tr class="sub-total sub-total-tax">
							<th scope="row"><span class="tax-rate-name"><?php if (!empty($tax['name'])) { echo hsc(sprintf($showNet ? KText::_('TAX_NAMED_PLUS', 'Plus %s') : KText::_('TAX_NAMED_INCL', 'Incl. %s'), Commerce2QuoteService::taxAtRateLabel($tax['rate'], $tax['name']))); } else { echo KText::sprintf(($showNet ? 'Plus' : 'Incl.').' %s tax', cbtaxrate($tax['rate'])); } ?></span></th>
							<?php if ($recurring) { ?>
								<td class="cb-summary-price item-price-recurring"></td>
							<?php } ?>
							<td class="cb-summary-price item-price"><?php echo cbprice($tax['amount']);?></td>
						</tr>
					<?php } ?>
				<?php } elseif (!$commerce && !$isVatFree) { ?>
					<?php foreach ($this->cart->taxes as $taxRate => $tax) { ?>
						<tr class="sub-total sub-total-tax">
							<th scope="row"><span class="tax-rate-name"><?php echo KText::sprintf(($showNet ? 'Plus' : 'Incl.').' %s tax', cbtaxrate($taxRate));?></span></th>
							<?php if ($recurring) { ?>
								<td class="cb-summary-price item-price item-price-recurring"><?php echo cbprice($tax['recurring']);?></td>
							<?php } ?>
							<td class="cb-summary-price item-price"><?php echo cbprice($tax['regular']);?></td>
						</tr>
					<?php } ?>
				<?php } ?>

			</tbody>

			<tfoot>
				<tr class="grand-total cb-summary-total">
					<th scope="row"><?php echo KText::_('Payable amount');?></th>
					<?php if ($recurring) { ?>
						<td class="cb-summary-price item-price item-price-recurring"><?php echo cbprice($this->cart->totalRecurringGross);?></td>
					<?php } ?>
					<td class="cb-summary-price item-price"><?php echo cbprice($this->totalPayable);?></td>
				</tr>
			</tfoot>

		</table>

		<?php if ($isVatFree) { ?>
			<p class="cb-hint total-no-tax-notice">
				<span class="no-tax-notice"><?php echo hsc($commerce
					? ($commerceTreatment->note !== '' ? $commerceTreatment->note : KText::_('No tax is charged. The tax liability is shifted to the recipient of the supply.'))
					: (!empty($this->cart->taxTreatment->note) ? $this->cart->taxTreatment->note : KText::_('No tax is charged. The tax liability is shifted to the recipient of the supply.')));?></span>
				<?php $vatIn = $commerce ? $commerceTreatment->buyerVatId : (string) $this->cart->userInfo->vat_number; ?>
				<?php if ($vatIn !== '') { ?><span class="vat-in"><?php echo KText::sprintf('Customer VAT IN: %s', hsc($vatIn));?></span><?php } ?>
			</p>
		<?php } ?>

		<?php
		// What the VIES check of the customer's VAT ID means for this order, when it did not confirm it (part summary_vatid)
		$this->summaryVatIdCheck = $commerce ? $commerceTreatment->vatIdCheck : (!empty($this->cart->taxTreatment->vatIdCheck) ? $this->cart->taxTreatment->vatIdCheck : null);
		$this->renderView('summary_vatid');
		?>

		<?php
		// ONE hint under the total. The cart page adds that delivery and payment were chosen for the customer;
		// the tax part is the classic "may change with your address", or with Commerce which address the tax is
		// for (the default one until the customer chooses at checkout).
		$methodsChosen = (($this->cart->delivery && $this->deliveryIsDisabled == 0) || $this->cart->payment);
		if ($commerce) { ?>
			<p class="cb-hint commerce2-tax-basis" data-tax-treatment="<?php echo hsc($commerceTreatment->kind);?>" data-address-id="<?php echo (int) $this->commerceTaxBasis['addressId'];?>">
				<?php if ($onCartPage && $methodsChosen) { ?>
					<span class="cart-summary-hint"><?php echo KText::_('CART_HINT_METHODS', 'Delivery and payment are preselected; you can change both at checkout.');?></span>
				<?php } ?>
				<span class="tax-basis-text"><?php echo hsc($this->commerceTaxBasis['text']);?></span>
			</p>
		<?php } elseif ($onCartPage) { ?>
			<p class="cb-hint cart-summary-hint"><?php echo $methodsChosen
				? KText::_('CART_HINT_METHODS_AND_TAX', 'Delivery and payment are preselected; you can change both at checkout. Tax may change with your address.')
				: KText::_('CART_HINT_TAX', 'Tax may change with your address.');?></p>
		<?php } ?>

	<?php } elseif ($this->noTotalSentence !== '') { ?>

		<?php $this->renderView('nototal'); ?>

	<?php } ?>

</div>
