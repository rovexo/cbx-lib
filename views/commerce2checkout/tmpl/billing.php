<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Section 2, the billing address: "Same as shipping" ($this->sameAsShipping), else the saved addresses (part
 * 'savedaddresses', $this->selectedBillingId) and a new one (part 'newaddress').
 */
$this->sectionKey = 'billing';
$this->sectionNumber = 2;
$this->sectionTitle = KText::_('COMMERCE2_CHECKOUT_STEP_BILLING');
?>
<section class="cb-card cb-section commerce2-section" data-section="billing" aria-labelledby="commerce2-section-title-billing">
	<?php $this->renderView('sectionhead'); ?>
	<div class="commerce2-section-body">

		<label class="cb-check commerce2-toggle">
			<input type="checkbox" id="same_as_billing" name="same_as_billing" value="1" <?php echo $this->sameAsShipping ? 'checked="checked"' : '';?> aria-controls="commerce2-billing-fields" />
			<span><?php echo KText::_('COMMERCE2_CHECKOUT_SAME_AS_SHIPPING');?></span>
		</label>

		<div class="commerce2-billing-fields" id="commerce2-billing-fields" <?php echo $this->sameAsShipping ? 'hidden="hidden"' : '';?>>
			<?php
			$this->addressGroup = 'billing';
			$this->renderView('savedaddresses');
			$this->newAddressPrefix = 'bill';
			$this->renderView('newaddress');
			?>
		</div>
	</div>
</section>
