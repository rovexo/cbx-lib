<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * One card per cart line: picture, title and price, the main selections as chips, all selections with
 * their prices behind a disclosure, the quantity and Change / Copy / Remove. A removed line gives way to
 * "<Product> removed. Undo" for a few seconds before it is removed (configbox/cart::removeLine).
 *
 * The parts marked data-cart-swap change with the quantity: after a quantity change cart.js fetches this
 * view again (reloadCartSummary, part=lines) and replaces exactly those parts, so an opened list of
 * selections stays open and the quantity field keeps its focus.
 */
$showNet = $this->isB2b;
$commerce = $this->commerceFigures;
?>
<div class="cart-positions cb-cart-positions">

	<?php foreach ($this->cart->positions as $positionId => $position) {

		// Which prices the line shows (ConfigboxViewCart::$shownPrices) - and then, the recurring column only
		// for a line that has recurring prices
		$shown = $this->shownPrices[$positionId];
		$usesRecurring = ($position->usesRecurring && $shown['recurring']);
		$showsSelectionRecurring = ($position->usesRecurring && $shown['questionsRecurring']);
		$showsLinePrices = ($shown['regular'] || $usesRecurring);

		$selections = array_values(array_filter((array) $position->selections, function($selection) {
			return (bool) $selection->showInOverviews;
		}));
		// The main selections as chips: the store's number of them (Settings, "Quote and order pages")
		$chips = ConfigboxSelectionList::split($selections)['shown'];
		$detailsId = 'cart-position-details-'.intval($position->id);

		$linePrice = $commerce
			? ($showNet ? $commerce->lines[$positionId]->net : $commerce->lines[$positionId]->gross)
			: ($showNet ? $position->totalUnreducedNet : $position->totalUnreducedGross);
		$lineRecurring = $showNet ? $position->totalUnreducedRecurringNet : $position->totalUnreducedRecurringGross;

		// A question can DRIVE this line's quantity (providesCartQuantity); such a type may keep the quantity
		// editable here (the edit routes through its selection) or reserve it for the configurator.
		$quantityQuestion = ConfigboxQuestion::getCartQuantityQuestion($position->prod_id);
		$canEditQuantity = $this->canEditOrder && ($quantityQuestion === null || $quantityQuestion->allowsCartQuantityEdit());
		$quantityId = 'cart-quantity-'.intval($position->id);
		$quantityMax = (int) $this->quantityMaximums[$positionId];
		?>

		<article class="cb-card cb-cart-line cart-position-item position-row" id="cart-position-<?php echo intval($position->id);?>" data-position-id="<?php echo intval($position->id);?>">

			<div class="cb-cart-line-picture cart-position-product-image" aria-hidden="true">
				<?php echo $this->positionImages[$positionId]; ?>
			</div>

			<div class="cb-cart-line-body">

				<div class="cb-cart-line-head">
					<h2 class="cb-cart-line-title product-title"><?php echo hsc($position->productTitle);?></h2>
					<?php if ($showsLinePrices) { ?>
						<p class="cb-cart-line-prices" data-cart-swap="price-<?php echo intval($position->id);?>">
							<?php if ($shown['regular']) { ?>
								<span class="cb-cart-line-price item-price"><?php echo cbprice($linePrice);?></span>
							<?php } ?>
							<?php if ($usesRecurring && $lineRecurring) { ?>
								<span class="cb-cart-line-recurring order-recurring-price"><?php echo cbprice($lineRecurring);?> <span class="recurring-interval"><?php echo hsc($position->productData->recurring_interval);?></span></span>
							<?php } ?>
						</p>
					<?php } ?>
				</div>

				<div class="cb-cart-line-code" data-cart-swap="code-<?php echo intval($position->id);?>"><?php echo ConfigboxSelectionList::renderCode($position->configurationCode ?? '');?></div>

				<?php if (count($chips)) { ?>
					<ul class="cb-cart-chips">
						<?php foreach ($chips as $selection) { ?>
							<li class="cb-cart-chip" title="<?php /* outputValue is HTML already: back to text, then escaped once */ echo hsc($selection->questionTitle.': '.html_entity_decode(strip_tags($selection->outputValue), ENT_QUOTES, 'UTF-8'));?>"><?php /* HTML-safe already, see the view */ echo $selection->outputValue;?></li>
						<?php } ?>
					</ul>
				<?php } ?>

				<?php
				if (!empty($this->checkoutIssues[$positionId])) {
					$this->lineIssues = $this->checkoutIssues[$positionId];
					$this->renderView('lineissues');
				}
				?>

				<?php if (count($selections) || $showsLinePrices) { ?>
					<button type="button" class="cb-disclosure cb-cart-details-toggle" aria-expanded="false" aria-controls="<?php echo $detailsId;?>"><?php echo $showsLinePrices ? KText::_('CART_ALL_SELECTIONS', 'All selections and prices') : KText::_('Your Selections');?></button>

					<div class="cb-cart-details" id="<?php echo $detailsId;?>" hidden="hidden">
						<table class="cb-summary-table cart-position-configuration cart-position-configuration-product-<?php echo intval($position->productData->id);?>" data-cart-swap="details-<?php echo intval($position->id);?>">

							<?php if ($usesRecurring) { ?>
								<thead>
									<tr>
										<td></td>
										<th scope="col" class="cb-summary-price selection-list-price-recurring"><?php echo hsc($position->productData->priceLabelRecurring);?></th>
										<?php if ($shown['regular']) { ?>
											<th scope="col" class="cb-summary-price selection-list-price"><?php echo hsc($position->productData->priceLabel);?></th>
										<?php } ?>
									</tr>
								</thead>
							<?php } ?>

							<tbody>
								<?php if (($shown['regular'] && $position->productBasePriceNet) || ($usesRecurring && $position->productBasePriceRecurringNet)) { ?>
									<tr class="selection-base-price">
										<th scope="row"><?php echo (count($selections)) ? KText::_('Base price') : KText::_('Price');?></th>
										<?php if ($usesRecurring) { ?>
											<td class="cb-summary-price selection-price-recurring"><?php echo cbprice($showNet ? $position->productBasePriceRecurringNet : $position->productBasePriceRecurringGross, true, true);?></td>
										<?php } ?>
										<?php if ($shown['regular']) { ?>
											<td class="cb-summary-price selection-price"><?php echo cbprice($showNet ? $position->productBasePriceNet : $position->productBasePriceGross, true, true);?></td>
										<?php } ?>
									</tr>
								<?php } ?>

								<?php foreach ($selections as $selection) { ?>
									<tr class="cb-cart-selection type-<?php echo hsc($selection->type);?>">
										<th scope="row" class="selections">
											<span class="selection-question-title"><?php echo hsc($selection->questionTitle);?></span>
											<span class="selection-output-value"><?php /* HTML-safe already, see the view */ echo $selection->outputValue;?></span>
										</th>
										<?php // With "Show question prices" off the cells stay empty: the columns are those of the totals below ?>
										<?php if ($usesRecurring) { ?>
											<td class="cb-summary-price selection-price-recurring"><?php echo $showsSelectionRecurring ? cbprice($showNet ? $selection->priceRecurringNet : $selection->priceRecurringGross, true, true) : '';?></td>
										<?php } ?>
										<?php if ($shown['regular']) { ?>
											<td class="cb-summary-price selection-price"><?php echo $shown['questions'] ? cbprice($showNet ? $selection->priceNet : $selection->priceGross, true, true) : '';?></td>
										<?php } ?>
									</tr>
								<?php } ?>
							</tbody>

							<?php if ($showsLinePrices) { ?>
								<tfoot>
									<?php if ($position->quantity > 1) { ?>
										<tr class="selection-list-total-unit-price">
											<th scope="row"><?php echo KText::_('Price per item');?></th>
											<?php if ($usesRecurring) { ?>
												<td class="cb-summary-price"><?php echo cbprice(($showNet ? $position->totalUnreducedRecurringNet : $position->totalUnreducedRecurringGross) / $position->quantity, true, true);?></td>
											<?php } ?>
											<?php if ($shown['regular']) { ?>
												<td class="cb-summary-price"><?php echo cbprice(($showNet ? $position->totalUnreducedNet : $position->totalUnreducedGross) / $position->quantity);?></td>
											<?php } ?>
										</tr>
									<?php } ?>
									<tr class="selection-list-total">
										<th scope="row"><?php echo KText::_('Total');?></th>
										<?php if ($usesRecurring) { ?>
											<td class="cb-summary-price"><?php echo cbprice($showNet ? $position->totalUnreducedRecurringNet : $position->totalUnreducedRecurringGross, true, true);?></td>
										<?php } ?>
										<?php if ($shown['regular']) { ?>
											<td class="cb-summary-price"><?php echo cbprice($showNet ? $position->totalUnreducedNet : $position->totalUnreducedGross);?></td>
										<?php } ?>
									</tr>
								</tfoot>
							<?php } ?>

						</table>
					</div>
				<?php } ?>

				<div class="cb-cart-line-foot">

					<?php if ($canEditQuantity) { ?>
						<?php // Whole numbers from 1 to the line's maximum; a number outside is refused under the stepper (cart.js) ?>
						<div class="cb-cart-quantity-box">
							<div class="cb-stepper cb-cart-stepper">
								<button type="button" class="cb-field-btn trigger-step-down" aria-label="<?php echo hsc(KText::_('QUANTITY_FEWER', 'One fewer'));?>" aria-controls="<?php echo $quantityId;?>"<?php echo ((int) $position->quantity <= 1) ? ' disabled="disabled"' : '';?>><?php echo ConfigboxStorefrontIconHelper::get('minus');?></button>
								<input class="cb-field cb-cart-quantity position-quantity" type="text" inputmode="numeric" pattern="[0-9]*" id="<?php echo $quantityId;?>" value="<?php echo intval($position->quantity);?>" data-stored-quantity="<?php echo intval($position->quantity);?>" data-max="<?php echo $quantityMax;?>" data-range-message="<?php echo hsc(ConfigboxCartQuantity::getRangeMessage($quantityMax));?>" aria-label="<?php echo hsc(KText::_('Quantity'));?>" />
								<button type="button" class="cb-field-btn trigger-step-up" aria-label="<?php echo hsc(KText::_('QUANTITY_MORE', 'One more'));?>" aria-controls="<?php echo $quantityId;?>"<?php echo ((int) $position->quantity >= $quantityMax) ? ' disabled="disabled"' : '';?>><?php echo ConfigboxStorefrontIconHelper::get('plus');?></button>
							</div>
							<p class="cb-error-text cb-cart-quantity-error" id="<?php echo $quantityId;?>-error" aria-live="polite"></p>
						</div>
					<?php } else { ?>
						<p class="cb-cart-quantity-text"><?php echo KText::_('Quantity');?>: <span class="position-quantity"><?php echo ConfigboxCurrencyHelper::getFormattedInteger($position->quantity);?></span></p>
					<?php } ?>

					<?php if ($this->canEditOrder) { ?>
						<?php // Change opens the line in the configurator (a link); Copy and Remove change the cart, so they
						      // are buttons of a POST form with the form token - they work without JavaScript, too. With it,
						      // configbox/cart sends them itself, and Remove waits a moment for an Undo. ?>
						<div class="cb-cart-line-actions">
							<?php if ($position->isConfigurable) { ?>
								<a rel="nofollow" class="cb-link button-edit-product" href="<?php echo $this->positionUrls[$position->id]['urlEdit'];?>"><?php echo KText::_('Change');?></a>
								<form class="cb-line-action-form" method="post" action="<?php echo $this->positionUrls[$position->id]['urlCopy'];?>">
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<button type="submit" class="cb-link button-copy-product"><?php echo KText::_('Copy');?></button>
								</form>
							<?php } ?>
							<form class="cb-line-action-form" method="post" action="<?php echo $this->positionUrls[$position->id]['urlRemove'];?>">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<button type="submit" class="cb-link cb-link-quiet button-remove-product trigger-ga-track-remove-position" data-position-id="<?php echo intval($position->id);?>"><?php echo KText::_('Remove');?></button>
							</form>
						</div>
					<?php } ?>

				</div>

			</div>

		</article>

	<?php } ?>

</div>
