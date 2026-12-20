<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCheckoutpayment
 *
 * The checkout's payment section - only where there is a choice. Reloaded on its own after the address or
 * the delivery changes (the methods and their fees depend on both); its number is a CSS counter (checkout.css).
 */
?>
<?php if (count($this->options) > 1) { ?>
	<section class="cb-card cb-section cb-checkout-section" id="subview-payment" aria-labelledby="cb-checkout-payment-title">
		<div class="cb-section-head">
			<h2 class="cb-section-title" id="cb-checkout-payment-title"><span class="cb-section-number" aria-hidden="true"></span><?php echo KText::_('CHECKOUT_SECTION_PAYMENT', 'Payment');?></h2>
		</div>
		<ul class="cb-options list-options">
			<?php foreach ($this->options as $option) {
				$hint = isset($option->description) ? trim(strip_tags((string) $option->description)) : '';
				?>
				<li>
					<label class="cb-option option-label" for="payment-option-<?php echo (int) $option->id;?>">
						<input class="option-control" id="payment-option-<?php echo (int) $option->id;?>" type="radio" name="payment_id" value="<?php echo (int) $option->id;?>" <?php echo ($option->id == $this->selected) ? 'checked="checked"' : '';?> />
						<span class="cb-option-text">
							<span class="cb-option-title option-title"><?php echo hsc($option->title);?></span>
							<?php if ($hint !== '') { ?>
								<span class="cb-option-hint"><?php echo hsc($hint);?></span>
							<?php } ?>
						</span>
						<span class="cb-option-aside option-price"><?php echo ($option->priceNet != 0) ? cbprice(($this->mode == 'b2b') ? $option->priceNet : $option->priceGross, true, true) : '';?></span>
					</label>
				</li>
			<?php } ?>
		</ul>
	</section>
<?php } ?>
