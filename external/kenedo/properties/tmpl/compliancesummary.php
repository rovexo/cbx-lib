<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The top of the Settings section "Legal and tax": who the recommendations are for (the store's country and its
 * answers in the setup assistant), the disclaimer, and the dialog the switches use (a <template> the script
 * configbox/adminComplianceSwitches copies). Override in the customization folder: properties/tmpl/compliancesummary.php.
 *
 * Texts of the dialogs: data-compliance-texts (JSON, ConfigboxComplianceRules::getDialogTexts()).
 *
 * @var $this KenedoPropertyNote
 */

$summary = ConfigboxComplianceRules::getSummaryLine();
$assistantUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant&step=country', false);
$confirmation = ConfigboxComplianceRules::getDisclaimerConfirmationText();
$profile = ConfigboxComplianceRules::getProfile(ConfigboxComplianceRules::getStoreCountryIso());

$texts = ConfigboxComplianceRules::getDialogTexts();
?>
<div class="cb-compliance-summary" data-compliance-texts="<?php echo hsc(json_encode($texts));?>">

	<?php if ($summary !== '') { ?>
		<p class="cb-compliance-for">
			<strong><?php echo KText::_('COMPLIANCE_RECOMMENDATIONS_FOR', 'Recommendations for:');?></strong>
			<span class="cb-compliance-for-text"><?php echo hsc($summary);?></span>
		</p>
	<?php } else { ?>
		<p class="cb-compliance-for"><?php echo KText::_('COMPLIANCE_NO_COUNTRY', 'Your store has no country yet. Choose it in the setup assistant to see what the law asks of your store.');?></p>
	<?php } ?>
	<?php if (ConfigboxBackOfficePermissions::mayOpenController('adminsetupassistant')) { ?>
		<p class="cb-compliance-change"><a href="<?php echo hsc($assistantUrl);?>"><?php echo KText::_('COMPLIANCE_CHANGE_IN_ASSISTANT', 'Change in the setup assistant');?></a></p>
	<?php } ?>

	<?php if ($profile['noRules'] && $summary !== '') { ?>
		<p class="cb-compliance-no-rules"><?php echo hsc(sprintf(KText::_('COMPLIANCE_NO_RULES', 'We have no rules on file for %s yet. Everything is listed as your choice – please decide with your adviser.'), ConfigboxComplianceRules::getCountryName(ConfigboxComplianceRules::getStoreCountryIso())));?></p>
	<?php } ?>

	<div class="bs-callout bs-callout-info cb-compliance-disclaimer" role="note">
		<span class="fa fa-info-circle" aria-hidden="true"></span>
		<span class="cb-compliance-disclaimer-text"><?php echo hsc(ConfigboxComplianceRules::getDisclaimer('short'));?> <?php echo ConfigboxComplianceRules::getWhyLinkHtml();?></span>
		<?php if ($confirmation !== '') { ?>
			<span class="cb-compliance-disclaimer-confirmed"><span class="fa fa-check" aria-hidden="true"></span> <?php echo hsc($confirmation);?></span>
		<?php } ?>
		<span class="cb-compliance-last-checked"><?php echo hsc(sprintf(KText::_('COMPLIANCE_LAST_CHECKED', 'Rules last checked: %s'), KenedoTimeHelper::getFormattedOnly(ConfigboxComplianceRules::getLastChecked(), 'date')));?></span>
	</div>

	<input type="hidden" name="compliance_acknowledged" class="cb-compliance-acknowledged" value="" />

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

</div>
