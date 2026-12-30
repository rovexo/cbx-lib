<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The checkout summary's figures: the lines, the totals and the tax per rate, as the order will freeze
 * them for the addresses chosen ($this->figures, $this->taxTreatment). Rendered inside the page and, on
 * its own, as the answer of commerce2checkout::summary() when the buyer picks another address - the
 * script swaps this block in place. Among the totals the delivery row (part 'delivery'); with delivery costs on top the
 * total says "Total without delivery". Under the totals the cart's part 'summary_vatid' (what VIES said about the VAT
 * ID, $this->summaryVatIdCheck), loaded with renderPartOf() so templates/cart/summary_vatid.php serves cart and checkout.
 * A tax-exempt customer (ConfigboxTaxTreatment::CUSTOMER_EXEMPT) reads "Tax: Tax exempt" instead of the taxes, with their
 * certificate and "valid until" under it, above the total; a second tax is a line of its own, named (taxesByRate[].name).
 * Prices with VAT (a private person, a gross group): no net total, and each tax reads "incl. 19 % VAT"
 * (getTaxLineLabel()); prices without VAT keep "Net total" and "VAT 19%".
 *
 * @var $this ConfigboxViewCommerce2Checkout
 */
$treatment = $this->taxTreatment;
?>
<div class="commerce2-summary-figures" data-shipping-address-id="<?php echo (int) $this->summaryShippingAddressId;?>" data-tax-treatment="<?php echo hsc($treatment ? $treatment->kind : '');?>" data-you-pay="<?php echo hsc($this->getYouPayText());?>">

	<?php // The total as it is shown here goes along with the order: placeOrder() asks again when it is another one by then ?>
	<input type="hidden" name="shown_total" value="<?php echo hsc($this->getShownTotal());?>">

	<?php $this->renderView('summarylines'); ?>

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
				<dd><?php echo $this->formatPrice($this->showNetPrices ? $this->figures->subtotal : $linesGross);?></dd>
			</div>
			<div class="commerce2-summary-line commerce2-summary-discount">
				<dt><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></dt>
				<dd>-<?php echo $this->formatPrice($this->showNetPrices ? $this->figures->discount : $this->figures->discountGross);?></dd>
			</div>
		<?php } ?>
		<?php // What delivery costs: included, or on top (part 'delivery') ?>
		<?php $this->renderView($this->deliveryOn ? 'deliverytotal' : 'delivery'); ?>
		<?php if ($this->showNetPrices) { ?>
			<div class="commerce2-summary-line commerce2-summary-net">
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt>
				<dd><?php echo $this->formatPrice($this->figures->net);?></dd>
			</div>
		<?php } ?>
		<?php if ($treatment && $treatment->kind === ConfigboxTaxTreatment::CUSTOMER_EXEMPT && !empty($treatment->exemption)) { ?>
			<?php // A tax-exempt customer: one line instead of the taxes, the certificate and until when it is valid under it - above the total
			$exemption = $treatment->exemption; ?>
			<div class="commerce2-summary-line commerce2-summary-tax commerce2-summary-tax-exempt">
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_TAX');?></dt>
				<dd><?php echo KText::_('CHECKOUT_TAX_EXEMPT', 'Tax exempt');?></dd>
				<dd class="cb-hint commerce2-summary-tax-note commerce2-summary-exemption">
					<?php echo hsc(($exemption->expiresOn)
						? sprintf(KText::_('CHECKOUT_EXEMPTION_CERTIFICATE_UNTIL', 'Certificate %1$s · valid until %2$s'), $exemption->certificateNumber, KenedoTimeHelper::getFormatted($exemption->expiresOn, 'date'))
						: sprintf(KText::_('CHECKOUT_EXEMPTION_CERTIFICATE', 'Certificate %s'), $exemption->certificateNumber));?>
				</dd>
			</div>
		<?php } elseif (count($this->taxesByRate) > 0) { ?>
			<?php foreach ($this->taxesByRate as $tax) { ?>
				<div class="commerce2-summary-line commerce2-summary-tax">
					<dt><?php echo hsc($this->getTaxLineLabel($tax));?></dt>
					<dd><?php echo $this->formatPrice($tax['amount']);?></dd>
				</div>
			<?php } ?>
		<?php } else { ?>
			<div class="commerce2-summary-line commerce2-summary-tax">
				<dt><?php echo $this->showNetPrices ? KText::_('COMMERCE2_STORE_TOTAL_TAX') : KText::_('CHECKOUT_TAX_INCL', 'incl. tax');?></dt>
				<dd><?php echo $this->formatPrice($this->figures->tax);?></dd>
			</div>
		<?php } ?>
		<div class="commerce2-summary-line commerce2-summary-grand">
			<dt><?php echo ($this->deliveryCostsMode === 'extra') ? KText::_('CHECKOUT_TOTAL_WITHOUT_DELIVERY', 'Total without delivery') : KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></dt>
			<dd><?php echo $this->formatPrice($this->figures->gross);?></dd>
		</div>
	</dl>

	<?php // With or without VAT, and the reserved line that says why it changed ("I'm buying as") ?>
	<?php $this->renderView('pricenote'); ?>

	<?php if ($treatment && $treatment->kind === ConfigboxTaxTreatment::CUSTOMER_EXEMPT && !empty($treatment->exemption)) {
		// The certificate is in the exempt tax line above
	} elseif ($treatment && $treatment->exempt && $treatment->note !== '') { ?>
		<p class="commerce2-summary-tax-note"><?php echo hsc($treatment->note);?></p>
	<?php } ?>

	<?php // What VIES said about the VAT ID - the cart's part, so one override serves both ?>
	<?php $this->renderPartOf('cart', 'summary_vatid'); ?>

	<?php if ($this->taxBasis) { ?>
		<p class="commerce2-summary-tax-basis"><?php echo hsc($this->taxBasis['text']);?></p>
	<?php } ?>

</div>
