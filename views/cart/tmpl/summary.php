<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCart */
// Net or gross: the customer group's B2B/B2C mode through the one rule (ConfigboxPrices::groupShowsNet)
$showNet = ConfigboxPrices::groupShowsNet($this->cart->groupData->b2b_mode);
// With Commerce on: the figures the quote or order will get, taxed for the customer's default address
// (ConfigboxViewCart::$commercePreview) - lines, discount, tax per rate and the VAT-free note follow them
$commerce = $this->commerceFigures;
$commerceTreatment = $commerce ? $this->commercePreview->treatment : null;
$hasDiscount = $commerce ? ($commerce->discount != 0.0) : ($this->cart->totalDiscountNet != 0 or $this->cart->totalDiscountRecurringNet != 0);
$isVatFree = $commerce ? (bool) $commerceTreatment->exempt : (bool) $this->cart->isVatFree;
?>

<table class="cart-summary cart-summary-<?php echo ($showNet) ? 'b2b':'b2c';?> table">
	<thead>

		<tr>
			<th class="item-quantity"><?php echo KText::_('Quantity');?></th>
			<th class="item-name"><?php echo KText::_('Position');?></th>

			<?php if ($this->displayPricing) { ?>

				<?php if ($this->cart->usesRecurring) { ?>
					<th class="item-price item-price-recurring"><?php echo hsc($this->cart->labelRecurring);?></th>
				<?php } ?>

				<th class="item-price"><?php echo hsc($this->cart->labelRegular);?></th>

			<?php } ?>
		</tr>

	</thead>

	<tbody>

		<?php // Each position ?>

		<?php foreach ($this->cart->positions as $positionId => $position) { ?>
			<tr class="position-row" data-position-id="<?php echo intval($position->id);?>">
				<td class="item-quantity">
					<span class="position-quantity"><?php echo intval($position->quantity);?></span>
					<?php
					// A question can DRIVE this line's quantity (providesCartQuantity); such a type
					// may keep the quantity editable here (the edit routes through its selection) or
					// reserve it for the configurator — then the edit control is withheld.
					$quantityQuestion = ConfigboxQuestion::getCartQuantityQuestion($position->prod_id);
					$canEditQuantity = ($quantityQuestion === null || $quantityQuestion->allowsCartQuantityEdit());
					?>
					<?php if ($this->canEditOrder) { ?>
						<?php if ($canEditQuantity) { ?>
							<a class="trigger-edit-quantity fa fa-edit" title="<?php echo KText::_('Change Quantity');?>"></a>
						<?php } ?>
						<a class="trigger-remove-position fa fa-times trigger-ga-track-remove-position"  data-position-id="<?php echo intval($position->id);?>" title="<?php echo KText::_('Remove');?>" href="<?php echo $this->positionUrls[$positionId]['urlRemove'];?>"></a>
						<?php if ($canEditQuantity) { ?>
						<span class="quantity-edit-wrapper">
                            <label for="qty-<?php echo intval($position->id);?>">
							<input class="quantity-edit-box" id="qty-<?php echo intval($position->id);?>" type="text" value="<?php echo intval($position->quantity);?>" />
							<a class="trigger-store-quantity fa fa-check"></a>
							<a class="trigger-cancel-quantity-edit fa fa-times"></a>
						</span>
						<?php } ?>
					<?php } ?>
				</td>
				<td class="item-name">
					<span class="product-title"><?php echo hsc($position->productTitle);?></span>
					<a class="trigger-show-position-details fa fa-info-circle" tabindex="0"></a>
				</td>

				<?php if ($this->displayPricing) { ?>

					<?php if ($this->cart->usesRecurring) { ?>
						<td class="item-price item-price-recurring">
							<span class="recurring-interval"><?php echo hsc($position->productData->recurring_interval);?></span>
							<span class="order-recurring-price"><?php echo cbprice( ($showNet) ? $position->totalUnreducedRecurringNet : $position->totalUnreducedRecurringGross );?></span>
						</td>
					<?php } ?>
					<td class="item-price"><?php echo cbprice( $commerce ? (($showNet) ? $commerce->lines[$positionId]->net : $commerce->lines[$positionId]->gross) : (($showNet) ? $position->totalUnreducedNet : $position->totalUnreducedGross) );?></td>

				<?php } ?>
			</tr>
		<?php } ?>

		<?php // The discount ?>

		<?php if ($hasDiscount) { ?>
			<tr class="sub-total sub-total-discount">
				<td class="item-quantity"></td>
				<td class="item-name">
					<?php // A customer group's discount without a title of its own still needs a name: "(-8%)" alone read as nothing ?>
					<?php $discountTitle = trim($this->cart->discount->title.' '.$this->cart->discountRecurring->title); ?>
					<span class="discount-title"><?php echo hsc(($discountTitle !== '') ? $discountTitle : KText::_('CART_DISCOUNT_FALLBACK', 'Discount'));?></span>
					<?php if ($this->cart->discount->percentage) { ?>
						<span class="discount-percentage"><?php echo KText::sprintf( ($this->cart->usesRecurring) ? '(%s regular, %s recurring)' : '(%s)' , cbtaxrate($this->cart->discount->percentage), cbtaxrate($this->cart->discountRecurring->percentage));?></span>
					<?php } ?>
				</td>

				<?php if ($this->displayPricing) { ?>

					<?php if ($this->cart->usesRecurring) { ?>
						<td class="item-price item-price-recurring"><?php echo cbprice( ($showNet) ? $this->cart->totalDiscountRecurringNet : $this->cart->totalDiscountRecurringGross );?></td>
					<?php } ?>
					<td class="item-price"><?php echo cbprice( $commerce ? -(($showNet) ? $commerce->discount : $commerce->discountGross) : (($showNet) ? $this->cart->totalDiscountNet : $this->cart->totalDiscountGross) );?></td>

				<?php } ?>

			</tr>
		<?php } ?>

		<?php // The product subtotal (only when there's more than one product or a discount applies ?>

		<?php if ($this->displayPricing) { ?>

			<?php if (count($this->cart->positions) > 1 || $hasDiscount) { ?>
				<tr class="sub-total sub-total-merchandise">
					<td class="item-quantity"></td>
					<td class="item-name"><?php echo KText::_('Subtotal Products');?></td>
					<?php if ($this->cart->usesRecurring) { ?>
						<td class="item-price item-price-recurring"><?php echo cbprice( ($showNet) ? $this->cart->totalRecurringNet : $this->cart->totalRecurringGross );?></td>
					<?php } ?>
					<td class="item-price"><?php echo cbprice( $commerce ? (($showNet) ? $commerce->net : $commerce->gross) : (($showNet) ? $this->cart->totalNet : $this->cart->totalGross) );?></td>
				</tr>
			<?php } ?>

		<?php } ?>

		<?php // Delivery details ?>

		<?php if ($this->cart->delivery && $this->deliveryIsDisabled == 0) { ?>
			<tr class="sub-total sub-total-delivery">
				<td class="item-quantity"></td>
				<td class="item-name" colspan="<?php echo (1 + intval($this->cart->usesRecurring));?>">

					<?php if ($this->cart->delivery->priceNet != 0) { ?>
						<span class="delivery-text"><?php echo KText::_('Plus delivery');?></span>
					<?php } else { ?>
						<span class="delivery-text"><?php echo KText::_('Delivery:');?></span>
					<?php } ?>

					<span class="delivery-title"><?php echo hsc($this->cart->delivery->title);?></span>

					<span class="delivery-time"><?php echo ($this->cart->delivery->deliverytime) ? KText::sprintf('Delivery time %s days',$this->cart->delivery->deliverytime) : '';?></span>

					<span class="delivery-tooltip">
						<a class="fa fa-info-circle cb-popover"
						   aria-label="<?php echo KText::_('Details');?>"
						   role="button"
						   tabindex="0"
						   data-toggle="popover"
						   data-trigger="hover"
						   data-placement="top"
						   data-html="true"
						   data-content="<?php echo hsc( KText::_('This is method is automatically chosen. At checkout you can choose alternatives.'));?>">
						</a>
					</span>

				</td>

				<?php if ($this->displayPricing) { ?>
					<td class="item-price item-price-payable"><?php echo cbprice( ($showNet) ? $this->cart->delivery->priceNet : $this->cart->delivery->priceGross, true );?></td>
				<?php } ?>

			</tr>
		<?php } ?>

		<?php // Payment details ?>

		<?php if ($this->cart->payment) { ?>
			<tr class="sub-total sub-total-payment">
				<td class="item-quantity"></td>
				<td class="item-name" colspan="<?php echo (1 + intval($this->cart->usesRecurring));?>">

					<?php if ($this->cart->payment->priceNet != 0) { ?>
						<span class="payment-text"><?php echo KText::_('Plus payment fee');?></span>
					<?php } else { ?>
						<span class="payment-text"><?php echo KText::_('Payment method');?>:</span>
					<?php } ?>

					<span class="payment-title"><?php echo hsc($this->cart->payment->title);?></span>

					<span class="payment-tooltip">
						<a class="fa fa-info-circle cb-popover"
						   aria-label="<?php echo KText::_('Details');?>"
						   role="button"
						   tabindex="0"
						   data-toggle="popover"
						   data-trigger="hover"
						   data-placement="top"
						   data-html="true"
						   data-content="<?php echo hsc( KText::_('This is method is automatically chosen. At checkout you can choose alternatives.'));?>">
						</a>
					</span>

				</td>

				<?php if ($this->displayPricing) { ?>
					<td class="item-price item-price-payable"><?php echo cbprice( ($showNet) ? $this->cart->payment->priceNet : $this->cart->payment->priceGross );?></td>
				<?php } ?>

			</tr>
		<?php } ?>

		<?php // Tax summary ?>

		<?php if ($this->displayPricing && $commerce && !$isVatFree) { ?>
			<?php foreach ($commerce->taxesByRate as $tax) { ?>
				<tr class="sub-total sub-total-tax">
					<td class="item-quantity"></td>
					<td class="item-name">
						<span class="tax-rate-name"><?php echo KText::sprintf((($showNet) ? 'Plus':'Incl.').' %s tax', cbtaxrate($tax['rate']));?></span>
					</td>
					<?php if ($this->cart->usesRecurring) { ?>
						<td class="item-price item-price-recurring"></td>
					<?php } ?>
					<td class="item-price"><?php echo cbprice( $tax['amount'] );?></td>
				</tr>
			<?php } ?>
		<?php } elseif ($this->displayPricing && !$commerce && $this->cart->isVatFree == false) { ?>
			<?php foreach ($this->cart->taxes as $taxRate=>$tax) { ?>
				<tr class="sub-total sub-total-tax">
					<td class="item-quantity"></td>
					<td class="item-name">
						<span class="tax-rate-name"><?php echo KText::sprintf((($showNet) ? 'Plus':'Incl.').' %s tax', cbtaxrate($taxRate));?></span>
						<span class="tax-rate-tooltip">
							<a class="fa fa-info-circle cb-popover"
							   aria-label="<?php echo KText::_('Details');?>"
							   role="button"
							   tabindex="0"
							   data-toggle="popover"
							   data-placement="top"
							   data-html="true"
							   data-content="<?php echo hsc( KText::_('The tax rate may change when you enter your billing and delivery address.'));?>">
							</a>
						</span>
					</td>

					<?php if ($this->displayPricing) { ?>
						<?php if ($this->cart->usesRecurring) { ?>
							<td class="item-price item-price-recurring"><?php echo cbprice( $tax['recurring'] );?></td>
						<?php } ?>
						<td class="item-price"><?php echo cbprice( $tax['regular'] );?></td>
					<?php } ?>
				</tr>
			<?php } ?>
		<?php } ?>


		<?php // Total ?>

		<?php if ($this->displayPricing) { ?>

			<tr class="grand-total">
				<td class="item-quantity"></td>
				<td class="item-name"><?php echo KText::_('Payable amount');?></td>

				<?php if ($this->cart->usesRecurring) { ?>
					<td class="item-price item-price-recurring"><?php echo cbprice( $this->cart->totalRecurringGross);?></td>
				<?php } ?>

				<td class="item-price"><?php echo cbprice( $this->totalPayable );?></td>
			</tr>

			<?php // VAT free notice ?>

			<?php if ($commerce && $isVatFree) { ?>
				<tr class="total-no-tax-notice">
					<td class="item-name" colspan="<?php echo (3 + intval($this->cart->usesRecurring));?>">
						<span class="no-tax-notice"><?php echo hsc($commerceTreatment->note !== '' ? $commerceTreatment->note : KText::_('No tax is charged. The tax liability is shifted to the recipient of the supply.'));?></span>
						<?php if ($commerceTreatment->buyerVatId !== '') { ?><span class="vat-in"><?php echo KText::sprintf('Customer VAT IN: %s', hsc($commerceTreatment->buyerVatId));?></span><?php } ?>
					</td>
				</tr>
			<?php } elseif (!$commerce && $this->cart->isVatFree) { ?>
				<tr class="total-no-tax-notice">
					<td class="item-name" colspan="<?php echo (3 + intval($this->cart->usesRecurring));?>">
						<span class="no-tax-notice"><?php echo hsc(!empty($this->cart->taxTreatment->note) ? $this->cart->taxTreatment->note : KText::_('No tax is charged. The tax liability is shifted to the recipient of the supply.'));?></span>
						<?php if ($this->cart->userInfo->vat_number) { ?><span class="vat-in"><?php echo KText::sprintf('Customer VAT IN: %s', hsc($this->cart->userInfo->vat_number));?></span><?php } ?>
					</td>
				</tr>
			<?php } ?>

			<?php // Which address the tax is for (Commerce): the default one until the customer chooses at checkout ?>
			<?php if ($commerce) { ?>
				<tr class="commerce2-tax-basis" data-tax-treatment="<?php echo hsc($commerceTreatment->kind);?>" data-address-id="<?php echo (int) $this->commerceTaxBasis['addressId'];?>">
					<td class="item-name" colspan="<?php echo (3 + intval($this->cart->usesRecurring));?>">
						<span class="tax-basis-text"><?php echo hsc($this->commerceTaxBasis['text']);?></span>
					</td>
				</tr>
			<?php } ?>

		<?php } ?>

	</tbody>
</table>

<div class="wrapper-position-modals">
	<?php $this->renderView('positions'); ?>
</div>

<?php
if ($this->useGaEnhancedTracking) {
	$this->renderView('metadata');
}
