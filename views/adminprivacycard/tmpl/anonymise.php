<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Anonymise on a deletion request", folded (a chevron, aria-expanded): what happens and what is kept, that it cannot
 * be undone, the tick that confirms who is asking, an optional request reference, and the buttons "Anonymise now" and
 * "Cancel" (folds it again). configbox/adminPrivacy keeps the button off until the tick is set, then posts the fields
 * as a plain form (POST and form token; the page comes back with the result) and shows that it is working.
 *
 * Not a <form>: the card sits inside the customer screen's own form, and a form inside a form is dropped by the
 * browser. The fields carry data-name instead of name, so saving the customer screen does not post them.
 *
 * @var ConfigboxViewAdminprivacycard $this
 */
$formId = 'cb-privacy-anonymise-'.$this->subjectParam.'-'.(int) $this->subjectId;
?>
<details class="mt-3 cb-fold cb-privacy-anonymise">
	<summary class="cb-fold-summary cb-privacy-anonymise-toggle" aria-expanded="false" aria-controls="<?php echo hsc($formId);?>">
		<span class="cb-fold-chevron" aria-hidden="true"></span>
		<span class="cb-privacy-anonymise-title"><?php echo KText::_('PRIVACY_ANONYMISE_BUTTON', 'Anonymise on a deletion request');?></span>
	</summary>

	<div class="cb-privacy-anonymise-form" id="<?php echo hsc($formId);?>" data-action="<?php echo hsc($this->urlAnonymise);?>">
		<input type="hidden" data-name="<?php echo hsc(ConfigboxFormTokenHelper::FIELD_NAME);?>" value="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>" />
		<input type="hidden" data-name="<?php echo hsc($this->subjectParam);?>" value="<?php echo (int) $this->subjectId;?>" />
		<input type="hidden" data-name="return" value="<?php echo hsc($this->returnUrlEncoded);?>" />

		<p class="small mb-2"><?php echo hsc(sprintf(KText::_('PRIVACY_ANONYMISE_SUMMARY', 'Removes name, addresses, e-mail, phone, uploaded files, carts, chats and the sign-in. Orders stay for your tax records: those of the last %d years keep the name and addresses, older ones lose them. The website account itself isn\'t removed here – delete it in the website\'s user management.'), $this->retentionYears));?></p>

		<p class="alert alert-danger small py-2 px-3 mb-2 cb-privacy-anonymise-warning" role="note"><?php echo KText::_('PRIVACY_ANONYMISE_UNDONE', 'This can\'t be undone.');?></p>

		<div class="form-check mb-2">
			<input class="form-check-input cb-privacy-confirm" type="checkbox" data-name="confirmed" value="1" id="<?php echo hsc($formId);?>-confirm" />
			<label class="form-check-label small" for="<?php echo hsc($formId);?>-confirm"><?php echo KText::_('PRIVACY_ANONYMISE_CONFIRM_WHO', 'I have checked who is asking for the deletion');?></label>
		</div>

		<label class="form-label small mb-1" for="<?php echo hsc($formId);?>-reference"><?php echo KText::_('PRIVACY_ANONYMISE_REFERENCE_SHORT', 'Request reference (optional)');?></label>
		<input type="text" class="form-control form-control-sm mb-1 cb-privacy-reference" id="<?php echo hsc($formId);?>-reference" data-name="reference" maxlength="190" aria-describedby="<?php echo hsc($formId);?>-reference-hint" />
		<p class="form-text small mt-0 mb-2" id="<?php echo hsc($formId);?>-reference-hint"><?php echo KText::_('PRIVACY_ANONYMISE_REFERENCE_HINT', 'Your own reference, without personal data.');?></p>

		<div class="d-flex flex-wrap gap-2">
			<button type="button" class="btn btn-sm btn-danger cb-privacy-anonymise-submit" disabled>
				<span class="spinner-border spinner-border-sm d-none cb-privacy-busy" aria-hidden="true"></span>
				<?php echo KText::_('PRIVACY_ANONYMISE_SUBMIT', 'Anonymise now');?>
			</button>
			<button type="button" class="btn btn-sm btn-outline-secondary cb-privacy-anonymise-cancel"><?php echo KText::_('PRIVACY_ANONYMISE_CANCEL', 'Cancel');?></button>
		</div>
	</div>
</details>
