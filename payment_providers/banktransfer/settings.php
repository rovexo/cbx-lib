<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for the bank-transfer provider. Rendered inside the payment-provider form; $this is
 * the settings-field context exposing a KStorage of the provider's stored settings as $settings. Input names
 * MUST match the keys from getSettingKeys().
 *
 * Each field is built like the form's own (.cb-field > .property-label + .property-body), so the
 * provider's settings read as part of the same form.
 *
 * @var object $settings KStorage of the stored provider settings (get($key))
 */
?>
<div class="commerce2-provider-settings commerce2-provider-banktransfer">
	<div class="cb-field property-type-string property-name-account_holder">
		<div class="property-label"><label for="ps_account_holder"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_HOLDER');?></label></div>
		<div class="property-body"><input class="form-control" type="text" id="ps_account_holder" name="account_holder" value="<?php echo hsc($settings->get('account_holder', ''));?>" /></div>
	</div>
	<div class="cb-field property-type-string property-name-iban">
		<div class="property-label"><label for="ps_iban"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_IBAN');?></label></div>
		<div class="property-body"><input class="form-control" type="text" id="ps_iban" name="iban" value="<?php echo hsc($settings->get('iban', ''));?>" /></div>
	</div>
	<div class="cb-field property-type-string property-name-bic">
		<div class="property-label"><label for="ps_bic"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_BIC');?></label></div>
		<div class="property-body"><input class="form-control" type="text" id="ps_bic" name="bic" value="<?php echo hsc($settings->get('bic', ''));?>" /></div>
	</div>
	<div class="cb-field property-type-string property-name-bank_name">
		<div class="property-label"><label for="ps_bank_name"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_NAME');?></label></div>
		<div class="property-body"><input class="form-control" type="text" id="ps_bank_name" name="bank_name" value="<?php echo hsc($settings->get('bank_name', ''));?>" /></div>
	</div>
	<div class="cb-field property-type-textarea property-name-instructions">
		<div class="property-label"><label for="ps_instructions"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_INSTRUCTIONS');?></label></div>
		<div class="property-body"><textarea class="form-control" id="ps_instructions" name="instructions" rows="3"><?php echo hsc($settings->get('instructions', ''));?></textarea></div>
	</div>
</div>
