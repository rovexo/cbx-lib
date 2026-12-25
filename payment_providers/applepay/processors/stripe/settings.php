<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Apple Pay charged by Stripe: its fields. Input names MUST match the processor's getSettingKeys(): secret_key,
 * publishable_key, webhook_secret.
 *
 * @var object $settings
 */
$secretState = (array) $settings->get('__secret_state', array());
?>
<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_STRIPE_HINT', 'Your shop registers its domain for Apple Pay at Stripe by itself. With test keys no real money moves.');?></p>

<?php echo Commerce2ProviderSecrets::renderField('ps_applepay_secret_key', 'secret_key', KText::_('COMMERCE2_PAYMENT_STRIPE_SECRET_KEY'), $secretState['secret_key'] ?? null, true, KText::_('PAYMENTS_STRIPE_SECRET_KEY_HELP'));?>

<div class="cb-field property-type-string property-name-publishable_key">
	<div class="property-label"><label for="ps_applepay_publishable_key"><?php echo KText::_('COMMERCE2_PAYMENT_STRIPE_PUBLISHABLE_KEY');?> *</label></div>
	<div class="property-body">
		<input class="form-control" type="text" id="ps_applepay_publishable_key" name="publishable_key" autocomplete="off" value="<?php echo hsc($settings->get('publishable_key', ''));?>" />
		<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_PUBLISHABLE_KEY_HELP', 'Next to the secret key in Stripe. Both must be test keys or both live keys.');?></div>
	</div>
</div>

<?php echo Commerce2ProviderSecrets::renderField('ps_applepay_webhook_secret', 'webhook_secret', KText::_('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_SECRET'), $secretState['webhook_secret'] ?? null, false, KText::_('PAYMENTS_STRIPE_WEBHOOK_SECRET_HELP'));?>

<div class="cb-field property-type-string property-name-webhook_url">
	<div class="property-label"><label for="ps_applepay_webhook_url"><?php echo KText::_('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_URL');?></label></div>
	<div class="property-body">
		<input class="form-control" type="text" id="ps_applepay_webhook_url" readonly value="<?php echo hsc(ConfigboxPaymentUrls::canonicalWebhookUrl('applepay', 'commerce2payment'));?>" />
		<div class="form-text"><?php echo KText::sprintf('COMMERCE2_PAYMENT_STRIPE_WEBHOOK_URL_HELP', implode(', ', Commerce2ApplepayProcessorStripe::WEBHOOK_EVENTS));?> <?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_WEBHOOK_OWN', 'Apple Pay needs a webhook of its own, also when you have one for the payment method Stripe.');?></div>
	</div>
</div>
