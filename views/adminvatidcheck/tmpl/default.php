<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The VAT ID check panel - see ConfigboxViewAdminvatidcheck. Nothing when the document has no VAT ID.
 *
 * Head: "VAT ID", the number and a badge (green confirmed, grey not verified, red not valid). Under it one line that
 * says what VIES said and when ($this->proofLine), what CBX did about the tax where the panel sits on a document
 * (quote, order, classic order: $this->isDocument()), a hint when the VIES name differs from the company and the
 * button "Check the VAT ID again" (busy: "Checking with VIES...", same size).
 *
 * Uses $this->vatId, check, badgeLabel, badgeClass, proofLine, nameMatches, companyName, recheckParams, docType.
 * The button is handled in admin.js (.trigger-vat-id-recheck): it posts to adminvatidcheck/recheck and puts the
 * answer's panel in place of this one (.cb-vat-id-check).
 *
 * @var $this ConfigboxViewAdminvatidcheck
 */
if (!$this->hasVatId()) {
	return;
}
$check = $this->check;
$status = $check ? $check->status : ConfigboxVatIdValidation::STATUS_UNCHECKED;
$notVerified = ($check && $check->notVerified);
?>
<div class="cb-vat-id-check mt-2" data-vat-id-status="<?php echo hsc($status);?>" data-doc-type="<?php echo hsc($this->docType);?>" data-doc-id="<?php echo (int) $this->docId;?>">

	<div class="cb-vat-id-check-head">
		<span class="cb-vat-id-check-label"><?php echo hsc(KText::_('VAT_ID_PANEL_LABEL', 'VAT ID'));?></span>
		<span class="cb-vat-id-check-id"><?php echo hsc($this->vatId);?></span>
		<span class="badge <?php echo hsc($this->badgeClass);?> cb-vat-id-badge" data-status="<?php echo hsc($status);?>" title="<?php echo hsc($this->statusLabel);?>"><?php echo hsc($this->badgeLabel);?></span>
	</div>

	<?php if ($this->proofLine !== '') { ?>
		<p class="cb-vat-id-check-proof text-body-secondary mb-0"><?php echo hsc($this->proofLine);?></p>
	<?php } ?>

	<?php if (!$this->nameMatches) { ?>
		<div class="alert alert-info cb-vat-id-name-differs mt-2 mb-0" role="status"><?php
			echo sprintf(hsc(KText::_('VAT_ID_PANEL_NAME_DIFFERS_ON', 'VIES has this number registered to %1$s; here it says %2$s. Check the name if it matters for the invoice.')),
				'<strong>'.hsc($check->name).'</strong>', '<strong>'.hsc($this->companyName).'</strong>');
		?></div>
	<?php } ?>

	<?php if ($notVerified && $this->isDocument()) { ?>
		<div class="alert alert-warning cb-vat-id-not-verified mt-2 mb-0" role="status">
			<?php
			if ($status === ConfigboxVatIdValidation::STATUS_VALID) {
				echo hsc(KText::_('VAT_ID_PANEL_VERIFIED_LATER', 'VAT ID not verified when this was made - VIES has confirmed it since. The tax stays as it was made; correct the invoice if the delivery is VAT-free.'));
			}
			elseif ($check->accepted) {
				echo hsc(KText::_('VAT_ID_PANEL_NOT_VERIFIED_FREE', 'This was made VAT-free on condition that VIES confirms the number. Check again later; if it is not confirmed, charge the VAT.'));
			}
			elseif ($this->docType === 'quote') {
				echo hsc(KText::_('VAT_ID_PANEL_CHARGED_QUOTE', 'VAT was charged on this quote. Check again later; if the number is confirmed, take the VAT off.'));
			}
			else {
				echo hsc(KText::_('VAT_ID_PANEL_CHARGED_ORDER', 'VAT was charged on this order. Check again later; if the number is confirmed, refund the VAT.'));
			}
			?>
		</div>
	<?php } ?>

	<div class="cb-vat-id-check-actions mt-3">
		<button type="button" class="btn btn-sm btn-outline-secondary trigger-vat-id-recheck" data-params="<?php echo hsc(json_encode($this->recheckParams));?>">
			<span class="cb-idle"><?php echo hsc(KText::_('VAT_ID_RECHECK_BUTTON', 'Check the VAT ID again'));?></span>
			<span class="cb-busy-label"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span><?php echo hsc(KText::_('VAT_ID_RECHECK_CHECKING', 'Checking with VIES...'));?></span>
		</button>
		<span class="cb-vat-id-recheck-result ms-2" role="status" aria-live="polite"></span>
	</div>

</div>
