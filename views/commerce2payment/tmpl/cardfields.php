<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * The card fields of the test providers and of connectors without fields of their own. configbox/cardfields formats and
 * checks the inputs by their data-card; each keeps its label, its error line and its data-message-* texts.
 */
?>
<div class="cb-card-fields commerce2-card-fields">
	<div class="cb-card-field">
		<div class="cb-float">
			<label class="cb-label" for="cc_number"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_NUMBER');?></label>
			<input class="cb-field" type="text" id="cc_number" inputmode="numeric" autocomplete="cc-number" placeholder=" " required="required" data-card="number" aria-describedby="cc_number_error" data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_NUMBER_INVALID'));?>" />
		</div>
		<p class="cb-error-text" id="cc_number_error"></p>
	</div>
	<div class="cb-card-field cb-card-field-half">
		<div class="cb-float">
			<label class="cb-label" for="cc_exp"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY');?></label>
			<input class="cb-field" type="text" id="cc_exp" inputmode="numeric" autocomplete="cc-exp" placeholder="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_HINT', 'MM/YY'));?>" required="required" data-card="exp" aria-describedby="cc_exp_error" data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_INVALID', 'Enter month and year, for example 08/29.'));?>" data-message-past="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_PAST', 'This date has passed.'));?>" />
		</div>
		<p class="cb-error-text" id="cc_exp_error"></p>
	</div>
	<div class="cb-card-field cb-card-field-half">
		<div class="cb-float">
			<label class="cb-label" for="cc_cvc"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_CVC');?></label>
			<input class="cb-field" type="text" id="cc_cvc" inputmode="numeric" autocomplete="cc-csc" placeholder=" " required="required" data-card="cvc" aria-describedby="cc_cvc_error" data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_CVC_INVALID', 'Enter the 3 or 4 digits of the security code.'));?>" />
		</div>
		<p class="cb-error-text" id="cc_cvc_error"></p>
	</div>
</div>
