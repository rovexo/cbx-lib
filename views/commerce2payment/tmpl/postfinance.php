<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * PostFinance Checkout on our page: its payment methods, and under the chosen one the place for PostFinance's fields
 * (configbox/payments/postfinanceframe fills it; a method without fields leaves it empty).
 */
$methods = (array) ($this->clientPayload['methods'] ?? array());
?>
<div class="cb-options commerce2-postfinance-methods" role="radiogroup" aria-labelledby="commerce2-payment-form-title">
	<?php foreach ($methods as $i => $method) { ?>
		<div class="commerce2-postfinance-method">
			<label class="cb-option">
				<input type="radio" name="postfinance_method" value="<?php echo (int) $method['id'];?>" autocomplete="off"<?php echo ($i === 0) ? ' checked="checked"' : '';?> />
				<span class="cb-option-text">
					<span class="cb-option-title"><?php echo hsc($method['title']);?></span>
					<?php if ($method['description'] !== '') { ?>
						<span class="cb-option-hint"><?php echo hsc($method['description']);?></span>
					<?php } ?>
				</span>
				<?php if ($method['image'] !== '') { ?>
					<img class="commerce2-postfinance-logo" src="<?php echo hsc($method['image']);?>" alt="" />
				<?php } ?>
			</label>
			<div class="commerce2-postfinance-fields" id="commerce2-postfinance-fields-<?php echo (int) $method['id'];?>" data-method="<?php echo (int) $method['id'];?>" hidden="hidden"></div>
		</div>
	<?php } ?>
</div>
