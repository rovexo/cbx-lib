<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Section 3, the payment method: one radio per method ($this->paymentProviders; each carries billedByInvoice and
 * paysOnline, the button's words follow the latter), the one chosen $this->selectedProviderId. Without any method
 * the store takes no order: the notice says so. Somebody who orders on account ($this->ordersOnAccount: a sales
 * partner, a company whose group says so) chooses nothing: $this->onAccountNote says how it is paid.
 */
$this->sectionKey = 'payment';
$this->sectionNumber = 3 + $this->deliverySections;
$this->sectionTitle = KText::_('COMMERCE2_CHECKOUT_STEP_PAYMENT');
?>
<section class="cb-card cb-section commerce2-section" data-section="payment" aria-labelledby="commerce2-section-title-payment">
	<?php $this->renderView('sectionhead'); ?>
	<div class="commerce2-section-body">

		<?php if ($this->ordersOnAccount) { ?>
			<p class="cb-notice commerce2-on-account" data-review-payment="<?php echo hsc($this->onAccountLabel);?>"><?php echo hsc($this->onAccountNote);?></p>
		<?php } elseif (empty($this->paymentProviders)) { ?>
			<p class="cb-notice commerce2-no-payment" tabindex="-1"><?php echo KText::_('COMMERCE2_CHECKOUT_NO_PAYMENT_METHODS');?></p>
		<?php } else { ?>
			<div class="cb-options commerce2-payment-methods" role="radiogroup" aria-labelledby="commerce2-section-title-payment" aria-describedby="commerce2-payment-message">
				<?php foreach ($this->paymentProviders as $p) { ?>
					<label class="cb-option commerce2-payment-method">
						<input type="radio" name="payment_provider_id" value="<?php echo (int) $p->id;?>" <?php echo ((int) $p->id === (int) $this->selectedProviderId) ? 'checked="checked"' : '';?> data-required="1" data-billed-by-invoice="<?php echo $p->billedByInvoice ? 1 : 0;?>" data-pays-online="<?php echo $p->paysOnline ? 1 : 0;?>" />
						<span class="cb-option-text">
							<span class="cb-option-title commerce2-payment-name"><?php echo hsc($p->title);?></span>
						</span>
					</label>
				<?php } ?>
			</div>
		<?php } ?>

		<p class="cb-error-text commerce2-payment-message" id="commerce2-payment-message" role="alert"></p>
	</div>
</section>
