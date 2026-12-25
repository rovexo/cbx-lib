<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCheckout */
?>
<div class="agreements">
	<?php if ($this->confirmTerms) { ?>
		<div class="agreement-terms cb-checkout-agreement">
			<label class="cb-check" for="agreement-terms">
				<input type="checkbox" id="agreement-terms" name="agreement-terms" value="1" />
				<span><?php echo KText::_('I have read and agree to the terms and conditions.');?></span>
			</label>
			<button type="button" class="cb-link cb-link-quiet trigger-show-terms" aria-haspopup="dialog"><?php echo KText::_('Terms and conditions');?></button>
		</div>
	<?php } ?>

	<?php if ($this->confirmRefundPolicy) { ?>
		<div class="agreement-refund-policy cb-checkout-agreement">
			<label class="cb-check" for="agreement-refund-policy">
				<input type="checkbox" id="agreement-refund-policy" name="agreement-refund-policy" value="1" />
				<span><?php echo KText::_('I have read and agree to the refund policy.');?></span>
			</label>
			<button type="button" class="cb-link cb-link-quiet trigger-show-refund-policy" aria-haspopup="dialog"><?php echo KText::_('Refund Policy');?></button>
		</div>
	<?php } ?>
</div>
