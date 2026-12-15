<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The checkout summary's figures: the lines, the totals and the tax per rate, as the order will freeze
 * them for the addresses chosen ($this->figures, $this->taxTreatment). Rendered inside the page and, on
 * its own, as the answer of commerce2checkout::summary() when the buyer picks another address - the
 * script swaps this block in place.
 *
 * @var $this ConfigboxViewCommerce2Checkout
 */
$treatment = $this->taxTreatment;
?>
<div class="commerce2-summary-figures" data-shipping-address-id="<?php echo (int) $this->summaryShippingAddressId;?>" data-tax-treatment="<?php echo hsc($treatment ? $treatment->kind : '');?>">

	<ul class="commerce2-summary-items">
		<?php foreach ($this->cart->positions as $key => $p) { $f = $this->figures->lines[$key]; ?>
			<li class="commerce2-summary-item">
				<span class="commerce2-summary-item-qty"><?php echo (int) $p->quantity;?></span>
				<span class="commerce2-summary-item-title"><?php echo hsc($p->productTitle);?></span>
				<span class="commerce2-summary-item-price"><?php echo cbprice($this->showNetPrices ? $f->net : $f->gross);?></span>
			</li>
		<?php } ?>
	</ul>

	<dl class="commerce2-summary-totals">
		<?php
		// The customer group's discount, as the order will carry it: the lines at their regular price, then
		// the discount - the net, the tax per rate and the total below are what is left after it.
		if ($this->figures->discount != 0.0) {
			$linesGross = 0.0;
			foreach ($this->figures->lines as $f) {
				$linesGross += $f->gross;
			}
			?>
			<div class="commerce2-summary-line commerce2-summary-subtotal">
				<dt><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></dt>
				<dd><?php echo cbprice($this->showNetPrices ? $this->figures->subtotal : $linesGross);?></dd>
			</div>
			<div class="commerce2-summary-line commerce2-summary-discount">
				<dt><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></dt>
				<dd>-<?php echo cbprice($this->showNetPrices ? $this->figures->discount : $this->figures->discountGross);?></dd>
			</div>
		<?php } ?>
		<div class="commerce2-summary-line">
			<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt>
			<dd><?php echo cbprice($this->figures->net);?></dd>
		</div>
		<?php if (count($this->taxesByRate) > 0) { ?>
			<?php foreach ($this->taxesByRate as $tax) { ?>
				<div class="commerce2-summary-line commerce2-summary-tax">
					<dt><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate']));?></dt>
					<dd><?php echo cbprice($tax['amount']);?></dd>
				</div>
			<?php } ?>
		<?php } else { ?>
			<div class="commerce2-summary-line commerce2-summary-tax">
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?></dt>
				<dd><?php echo cbprice($this->figures->tax);?></dd>
			</div>
		<?php } ?>
		<div class="commerce2-summary-line commerce2-summary-grand">
			<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></dt>
			<dd><?php echo cbprice($this->figures->gross);?></dd>
		</div>
	</dl>

	<?php if ($treatment && $treatment->exempt && $treatment->note !== '') { ?>
		<p class="commerce2-summary-tax-note"><?php echo hsc($treatment->note);?></p>
	<?php } ?>

	<?php if ($this->taxBasis) { ?>
		<p class="commerce2-summary-tax-basis"><?php echo hsc($this->taxBasis['text']);?></p>
	<?php } ?>

</div>
