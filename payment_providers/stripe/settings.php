<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for the Stripe provider. $settings is a KStorage of the stored config. Input names
 * MUST match getSettingKeys(): secret_key, publishable_key, webhook_secret, input_mode.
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
	<?php echo Commerce2ProviderSecrets::renderField('ps_secret_key', 'secret_key', KText::_('COMMERCE2_PAYMENT_STRIPE_SECRET_KEY'), $secretState['secret_key'] ?? null);?>
	<div class="cb-field property-type-string property-name-publishable_key">
		<div class="property-label"><label for="ps_publishable_key"><?php echo KText::_('COMMERCE2_PAYMENT_STRIPE_PUBLISHABLE_KEY');?></label></div>
		<div class="property-body"><input class="form-control" type="text" id="ps_publishable_key" name="publishable_key" value="<?php echo hsc($settings->get('publishable_key', ''));?>" /></div>
	</div>
	<?php echo Commerce2ProviderSecrets::renderField('ps_webhook_secret', 'webhook_secret', KText::_('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_SECRET'), $secretState['webhook_secret'] ?? null);?>
	<div class="cb-field property-type-string property-name-agent_profile">
		<div class="property-label"><label for="ps_agent_profile"><?php echo KText::_('AGENTPAY_STRIPE_PROFILE', 'Stripe profile for AI agents');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_agent_profile" name="agent_profile" autocomplete="off" value="<?php echo hsc($settings->get('agent_profile', ''));?>" />
			<div class="form-text"><?php echo KText::_('AGENTPAY_STRIPE_PROFILE_HELP', 'profile_... - the Stripe profile AI agents grant Shared Payment Tokens to (Agentic Commerce in the Stripe Dashboard). Leave it empty and agents cannot pay with Shared Payment Tokens; Google Pay works with the publishable key.');?></div>
		</div>
	</div>
	<?php /* input_mode: hosted redirect (default) vs on-page Payment Element — reserved, hosted is Phase-1. */ ?>
	<input type="hidden" name="input_mode" value="<?php echo hsc($settings->get('input_mode', 'redirect') ?: 'redirect');?>" />
</div>
