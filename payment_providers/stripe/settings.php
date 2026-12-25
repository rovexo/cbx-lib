<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for the Stripe provider. $settings is a KStorage of the stored config. Input names
 * MUST match getSettingKeys(): secret_key, publishable_key, webhook_secret, input_mode, agent_profile, method_*.
 *
 * Each field is built like the form's own (.cb-field > .property-label + .property-body), so the
 * provider's settings read as part of the same form.
 *
 * @var object $settings
 */
?>
<div class="commerce2-provider-settings commerce2-provider-stripe">
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_STRIPE_MODE_HINT');?></p>

	<?php $secretState = (array) $settings->get('__secret_state', array()); ?>
	<?php echo Commerce2ProviderSecrets::renderField('ps_secret_key', 'secret_key', KText::_('COMMERCE2_PAYMENT_STRIPE_SECRET_KEY'), $secretState['secret_key'] ?? null, true, KText::_('PAYMENTS_STRIPE_SECRET_KEY_HELP'));?>
	<div class="cb-field property-type-string property-name-publishable_key">
		<div class="property-label"><label for="ps_publishable_key"><?php echo KText::_('COMMERCE2_PAYMENT_STRIPE_PUBLISHABLE_KEY');?></label></div>
		<div class="property-body"><input class="form-control" type="text" id="ps_publishable_key" name="publishable_key" value="<?php echo hsc($settings->get('publishable_key', ''));?>" />
			<div class="form-text"><?php echo KText::_('PAYMENTS_STRIPE_PUBLISHABLE_KEY_HELP');?></div>
		</div>
	</div>

	<?php $inputMode = ($settings->get('input_mode', 'redirect') === 'embedded') ? 'embedded' : 'redirect';?>
	<div class="cb-field property-type-string property-name-input_mode">
		<div class="property-label"><label for="ps_stripe_input_mode"><?php echo KText::_('PAYMENTS_STRIPE_INPUT_MODE');?></label></div>
		<div class="property-body">
			<select class="form-select" id="ps_stripe_input_mode" name="input_mode">
				<option value="redirect"<?php echo ($inputMode === 'redirect') ? ' selected="selected"' : '';?>><?php echo KText::_('PAYMENTS_STRIPE_MODE_HOSTED');?></option>
				<option value="embedded"<?php echo ($inputMode === 'embedded') ? ' selected="selected"' : '';?>><?php echo KText::_('PAYMENTS_STRIPE_MODE_ELEMENT');?></option>
			</select>
			<div class="form-text"><?php echo KText::_('PAYMENTS_STRIPE_INPUT_MODE_HELP');?></div>
		</div>
	</div>

	<?php echo Commerce2PaymentProviderRegistry::getProvider('stripe')->renderMethodChoices($settings);?>

	<?php echo Commerce2ProviderSecrets::renderField('ps_webhook_secret', 'webhook_secret', KText::_('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_SECRET'), $secretState['webhook_secret'] ?? null, false, KText::_('PAYMENTS_STRIPE_WEBHOOK_SECRET_HELP'));?>
	<div class="cb-field property-type-string property-name-webhook_url">
		<div class="property-label"><label for="ps_stripe_webhook_url"><?php echo KText::_('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_URL');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_stripe_webhook_url" readonly value="<?php echo hsc(ConfigboxPaymentUrls::canonicalWebhookUrl('stripe', 'commerce2payment'));?>" />
			<div class="form-text"><?php echo KText::sprintf('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_URL_HELP', implode(', ', Commerce2ProviderStripe::WEBHOOK_EVENTS));?></div>
		</div>
	</div>
	<div class="cb-field property-type-string property-name-agent_profile">
		<div class="property-label"><label for="ps_agent_profile"><?php echo KText::_('AGENTPAY_STRIPE_PROFILE', 'Stripe profile for AI agents');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_agent_profile" name="agent_profile" autocomplete="off" value="<?php echo hsc($settings->get('agent_profile', ''));?>" />
			<div class="form-text"><?php echo KText::_('AGENTPAY_STRIPE_PROFILE_HELP', 'profile_... - the Stripe profile AI agents grant Shared Payment Tokens to (Agentic Commerce in the Stripe Dashboard). Leave it empty and agents cannot pay with Shared Payment Tokens; Google Pay works with the publishable key.');?></div>
		</div>
	</div>
</div>
