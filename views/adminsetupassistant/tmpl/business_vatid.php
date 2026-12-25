<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Your business, under the VAT ID: what VIES said the last time it was asked (Confirmed by VIES, Not confirmed, Not
 * checked yet), and what the save button says while it asks ("Checking with VIES…", configbox/setupAssistant reads
 * data-cb-sa-busy-text). The check itself runs when the step is saved (ConfigboxSetupStepBusiness::validate()).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$check = isset($this->stepData['vatCheck']) ? $this->stepData['vatCheck'] : null;
$badges = array(
	'valid' => array('success', 'fa-check', KText::_('SETUP_ASSISTANT_VATID_CONFIRMED', 'Confirmed by VIES')),
	'invalid' => array('danger', 'fa-times', KText::_('SETUP_ASSISTANT_VATID_INVALID', 'Not confirmed by VIES')),
	'bad_input' => array('danger', 'fa-times', KText::_('SETUP_ASSISTANT_VATID_INVALID', 'Not confirmed by VIES')),
	'unavailable' => array('warning', 'fa-clock', KText::_('SETUP_ASSISTANT_VATID_UNREACHED', 'Not confirmed yet – VIES could not be reached')),
);
$badge = ($check && isset($badges[$check->status])) ? $badges[$check->status] : null;
?>
<div class="cb-sa-vatid-state" data-cb-sa-busy-text="<?php echo hsc(KText::_('SETUP_BUSINESS_VATID_CHECKING', 'Checking with VIES…'));?>" data-cb-sa-busy-field="shopuid"<?php if ($check) { ?> data-cb-sa-vatid="<?php echo hsc($check->status);?>"<?php } ?>>
	<?php if ($badge) { ?>
		<p class="cb-sa-vatid-result cb-sa-vatid-result--<?php echo hsc($badge[0]);?>"><span class="fa <?php echo hsc($badge[1]);?>" aria-hidden="true"></span> <?php echo hsc($badge[2]);?></p>
	<?php } ?>
</div>
