<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Correcting an order's "Bought as" (ConfigboxBuyerType::correctOrder()): the two types, a required reason, what the
 * correction does and does not do, "Save the correction" (busy while it is sent) and "Cancel". configbox/adminbuyertype
 * posts it to adminbuyertype/correct and puts the fresh panel in place.
 *
 * @var $this ConfigboxViewAdminbuyertype
 */
$formId = 'cb-buyer-type-correct-'.(int) $this->docId;
$reasonId = $formId.'-reason';
?>
<div class="cb-buyer-type-correct mt-2 p-3 border rounded" id="<?php echo hsc($formId);?>" data-cb-buyer-correct-form data-params="<?php echo hsc(json_encode($this->correctParams));?>" hidden>
	<p class="fw-semibold mb-1" id="<?php echo hsc($formId);?>-label"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_BOUGHT_AS', 'Bought as'));?></p>
	<div class="cb-radio-stacked mb-2" role="radiogroup" aria-labelledby="<?php echo hsc($formId);?>-label">
		<?php foreach (ConfigboxBuyerType::getLabels() as $value => $label) { ?>
			<div class="form-check">
				<input class="form-check-input" type="radio" name="cb_buyer_type_correct_<?php echo (int) $this->docId;?>" id="<?php echo hsc($formId.'-'.$value);?>" value="<?php echo hsc($value);?>"<?php echo ($this->buyer->type === $value) ? ' checked="checked"' : '';?> />
				<label class="form-check-label" for="<?php echo hsc($formId.'-'.$value);?>"><?php echo hsc($label);?></label>
			</div>
		<?php } ?>
	</div>
	<div class="mb-2">
		<label class="form-label" for="<?php echo hsc($reasonId);?>"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_REASON', 'Reason'));?> <span aria-hidden="true">*</span></label>
		<textarea class="form-control cb-buyer-type-correct-reason" id="<?php echo hsc($reasonId);?>" rows="2" maxlength="500" required="required" aria-required="true" aria-describedby="<?php echo hsc($reasonId);?>-error"
			data-message-missing="<?php echo hsc(KText::_('BUYER_TYPE_CORRECT_REASON_MISSING', 'Please give the reason for the correction.'));?>"></textarea>
		<div class="invalid-feedback cb-buyer-type-correct-reason-error" id="<?php echo hsc($reasonId);?>-error"></div>
	</div>
	<div class="alert alert-warning py-2 mb-2 cb-buyer-type-correct-warning" role="note"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_CORRECT_WARNING', 'Changes the customer\'s withdrawal right on this order and sends nothing by itself. Prices stay as they are.'));?></div>
	<div class="d-flex gap-2">
		<button type="button" class="btn btn-sm btn-primary cb-buyer-type-correct-save" data-cb-buyer-correct-save>
			<span class="cb-idle"><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_CORRECT_SAVE', 'Save the correction'));?></span>
			<span class="cb-busy-label" hidden><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span><?php echo hsc(KText::_('BUYER_TYPE_ADMIN_CORRECT_SAVING', 'Saving...'));?></span>
		</button>
		<button type="button" class="btn btn-sm btn-outline-secondary" data-cb-buyer-correct-cancel><?php echo hsc(KText::_('BUYER_TYPE_CANCEL', 'Cancel'));?></button>
	</div>
</div>
