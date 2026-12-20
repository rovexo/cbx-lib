<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCheckoutdelivery
 *
 * The checkout's delivery section - only where there is a choice. Reloaded on its own after the address
 * changes (the methods depend on where it goes); its number is a CSS counter (checkout.css).
 */
?>
<?php if (count($this->options) > 1) { ?>
	<section class="cb-card cb-section cb-checkout-section" id="subview-delivery" aria-labelledby="cb-checkout-delivery-title">
		<div class="cb-section-head">
			<h2 class="cb-section-title" id="cb-checkout-delivery-title"><span class="cb-section-number" aria-hidden="true"></span><?php echo KText::_('CHECKOUT_SECTION_DELIVERY', 'Delivery');?></h2>
		</div>
		<ul class="cb-options list-options">
			<?php foreach ($this->options as $option) { ?>
				<li>
					<label class="cb-option option-label" for="delivery-option-<?php echo (int) $option->id;?>">
						<input class="option-control" id="delivery-option-<?php echo (int) $option->id;?>" type="radio" name="delivery_id" value="<?php echo (int) $option->id;?>" <?php echo ($option->id == $this->selected) ? 'checked="checked"' : '';?> />
						<span class="cb-option-text">
							<span class="cb-option-title option-title"><?php echo hsc($option->title);?></span>
							<?php if (!empty($option->deliverytime)) { ?>
								<span class="cb-option-hint"><?php echo KText::sprintf('Delivery time %s days', $option->deliverytime);?></span>
							<?php } ?>
						</span>
						<span class="cb-option-aside option-price"><?php echo ($option->priceNet != 0) ? cbprice(($this->mode == 'b2b') ? $option->priceNet : $option->priceGross, true, true) : '';?></span>
					</label>
				</li>
			<?php } ?>
		</ul>
	</section>
<?php } ?>
