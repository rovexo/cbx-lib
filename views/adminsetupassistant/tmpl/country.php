<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The setup assistant's step "Your country and the law" (type compliance): the store's country (asked in Your
 * business - or Store information where the platform has no such step, businessPlace - shown here with Change), who buys, where it delivers, and the legal and tax features the country rules list for that - each with its switch. One tick confirms
 * the disclaimer (once per store).
 *
 * Parts: country_result (the list, swapped by setupAssistant.js when an answer changes), country_row (one feature),
 * compliance_dialog (the dialogs of the switches). Each can be overridden in the customization folder.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$compliance = $this->compliance;
?>
<div class="cb-sa-compliance" data-compliance-texts="<?php echo hsc(json_encode(ConfigboxComplianceRules::getDialogTexts()));?>" data-preview-url="<?php echo hsc($compliance['previewUrl']);?>">

	<div class="bs-callout bs-callout-info cb-compliance-disclaimer" role="note">
		<span class="fa fa-info-circle" aria-hidden="true"></span>
		<span class="cb-compliance-disclaimer-text"><?php echo hsc(ConfigboxComplianceRules::getDisclaimer('short'));?></span>
	</div>

	<div class="cb-sa-country-questions">

		<div class="cb-sa-field cb-sa-country-from" data-property="country_id" data-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_COUNTRY_LABEL', 'Country of your business'));?>">
			<p class="cb-sa-country-from-label"><?php echo KText::_('SETUP_ASSISTANT_COUNTRY_IS_IN', 'Your business is in');?></p>
			<?php if ($compliance['countryId']) { ?>
				<p class="cb-sa-country-from-line">
					<span class="fa fa-globe" aria-hidden="true"></span>
					<strong class="cb-sa-country-name"><?php echo hsc($compliance['countryName']);?></strong>
					<a class="btn btn-sm btn-outline-secondary cb-sa-country-change" href="<?php echo hsc($compliance['businessUrl']);?>"><?php echo KText::_('SETUP_CHANGE', 'Change');?><span class="visually-hidden"> – <?php echo KText::_('SETUP_ASSISTANT_COUNTRY_LABEL', 'Country of your business');?></span></a>
				</p>
				<input type="hidden" name="country_id" value="<?php echo (int) $compliance['countryId'];?>" />
				<div class="form-text"><?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_COUNTRY_FROM_PLACE', 'From “%s”.'), $compliance['businessPlace']));?></div>
			<?php } else { ?>
				<p class="cb-sa-country-from-line">
					<a class="btn btn-sm btn-outline-primary cb-sa-country-change" href="<?php echo hsc($compliance['businessUrl']);?>"><?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_COUNTRY_SET_IN', 'Set it in “%s”'), $compliance['businessPlace']));?></a>
				</p>
			<?php } ?>
			<div class="cb-sa-field-error text-danger" role="alert"></div>
		</div>

		<fieldset class="cb-sa-choice-group cb-sa-buyers">
			<legend><?php echo KText::_('SETUP_ASSISTANT_BUYERS_LABEL', 'Who buys from you?');?></legend>
			<?php foreach (array(
				ConfigboxComplianceRules::BUYERS_CONSUMERS => KText::_('SETUP_ASSISTANT_BUYERS_CONSUMERS', 'Consumers'),
				ConfigboxComplianceRules::BUYERS_BUSINESSES => KText::_('SETUP_ASSISTANT_BUYERS_BUSINESSES', 'Businesses'),
				ConfigboxComplianceRules::BUYERS_BOTH => KText::_('SETUP_ASSISTANT_BUYERS_BOTH', 'Both'),
			) as $value => $label) { ?>
				<div class="form-check">
					<input class="form-check-input cb-sa-compliance-answer" type="radio" name="buyer_types" id="cb-sa-buyers-<?php echo hsc($value);?>" value="<?php echo hsc($value);?>"<?php echo ($compliance['buyers'] === $value) ? ' checked' : '';?> />
					<label class="form-check-label" for="cb-sa-buyers-<?php echo hsc($value);?>"><?php echo hsc($label);?></label>
				</div>
			<?php } ?>
			<div class="form-text"><?php echo KText::_('SETUP_ASSISTANT_BUYERS_HELP', 'The law treats consumers differently. Whether prices show with or without VAT is a separate setting.');?></div>
		</fieldset>

		<div class="cb-sa-delivery-slot">
			<?php $this->renderView('country_delivery'); ?>
		</div>

	</div>

	<div class="cb-sa-compliance-result" aria-live="polite">
		<?php $this->renderView('country_result'); ?>
	</div>

	<?php if ($compliance['confirmation'] === '') { ?>
		<div class="form-check cb-sa-disclaimer-tick cb-sa-field" data-property="compliance_disclaimer">
			<input class="form-check-input" type="checkbox" name="compliance_disclaimer" value="1" id="cb-sa-disclaimer" />
			<label class="form-check-label" for="cb-sa-disclaimer"><?php echo hsc(ConfigboxComplianceRules::getDisclaimer('tick'));?></label>
			<p class="cb-sa-field-error cb-sa-disclaimer-error" role="alert"></p>
		</div>
	<?php } else { ?>
		<p class="form-text cb-sa-disclaimer-confirmed"><span class="fa fa-check" aria-hidden="true"></span> <?php echo hsc($compliance['confirmation']);?></p>
	<?php } ?>

	<input type="hidden" name="compliance_acknowledged" class="cb-compliance-acknowledged" value="" />

	<?php $this->renderView('compliance_dialog'); ?>

</div>
