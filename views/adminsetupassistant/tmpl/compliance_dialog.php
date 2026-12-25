<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog of the legal and tax switches (configbox/adminComplianceSwitches copies the <template>). The Settings
 * screen has the same in properties/tmpl/compliancesummary.php.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<template class="cb-compliance-dialog-template">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade cb-compliance-dialog" tabindex="-1" aria-hidden="true">
			<div class="modal-dialog">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title cb-compliance-dialog-title"></h2>
						<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
					</div>
					<div class="modal-body">
						<div class="alert alert-warning cb-compliance-dialog-warning" hidden></div>
						<p class="cb-compliance-dialog-text"></p>
						<p class="cb-compliance-dialog-detail" hidden></p>
						<div class="form-check cb-compliance-dialog-tick" hidden>
							<input class="form-check-input" type="checkbox" id="cb-compliance-dialog-tick" />
							<label class="form-check-label" for="cb-compliance-dialog-tick"><?php echo KText::_('COMPLIANCE_DIALOG_TICK', 'I have checked with my adviser that my store does not need it.');?></label>
						</div>
						<p class="form-text cb-compliance-dialog-disclaimer" hidden><?php echo hsc(ConfigboxComplianceRules::getDisclaimer('short'));?></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-outline-secondary cb-dialog-cancel" data-bs-dismiss="modal"></button>
						<button type="button" class="btn btn-primary cb-dialog-confirm"></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>
