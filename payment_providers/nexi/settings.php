<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for Nexi Checkout. Input names MUST match getSettingKeys(): secret_key, checkout_key, terms_url,
 * input_mode.
 *
 * @var object $settings
 */
$secretState = (array) $settings->get('__secret_state', array());
$inputMode = ($settings->get('input_mode', 'embedded') === 'redirect') ? 'redirect' : 'embedded';
?>
<div class="commerce2-provider-settings commerce2-provider-nexi">
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_HINT', 'Test mode uses Nexi\'s test environment and wants the test keys; live mode the live keys. Both pairs are in the Nexi Checkout portal under Company, Integration.');?></p>

	<?php echo Commerce2ProviderSecrets::renderField('ps_nexi_secret_key', 'secret_key', KText::_('COMMERCE2_PAYMENT_NEXI_SECRET_KEY', 'Secret key'), $secretState['secret_key'] ?? null, true,
		KText::_('COMMERCE2_PAYMENT_NEXI_SECRET_KEY_HELP', 'In the Nexi Checkout portal: Company, Integration. The secret key of the same environment as the mode set here.'));?>

	<div class="cb-field property-type-string property-name-checkout_key">
		<div class="property-label"><label for="ps_nexi_checkout_key"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_CHECKOUT_KEY', 'Checkout key');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_nexi_checkout_key" name="checkout_key" autocomplete="off" value="<?php echo hsc($settings->get('checkout_key', ''));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_CHECKOUT_KEY_HELP', 'Next to the secret key in the portal. Needed for paying in the shop; without it customers pay on Nexi\'s page.');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-input_mode">
		<div class="property-label"><label for="ps_nexi_input_mode"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_MODE', 'Customers pay');?></label></div>
		<div class="property-body">
			<select class="form-select" id="ps_nexi_input_mode" name="input_mode">
				<option value="embedded"<?php echo ($inputMode === 'embedded') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_MODE_SHOP', 'In the shop');?></option>
				<option value="redirect"<?php echo ($inputMode === 'redirect') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_MODE_PAGE', 'On Nexi\'s payment page');?></option>
			</select>
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_MODE_HELP', 'In the shop, Nexi\'s checkout sits in your payment page; the card details go straight to Nexi and never reach your server. On Nexi\'s page, a cancelled payment leads back to your checkout.');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-terms_url">
		<div class="property-label"><label for="ps_nexi_terms_url"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_TERMS', 'Terms and conditions page');?></label></div>
		<div class="property-body">
			<input class="form-control" type="url" id="ps_nexi_terms_url" name="terms_url" autocomplete="off" value="<?php echo hsc($settings->get('terms_url', ''));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_TERMS_HELP', 'Nexi links it in its checkout. The full address, starting with https://.');?></div>
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_TERMS_EMPTY', 'Left empty, Nexi links the terms written in Store Information, or else your shop\'s home page.');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-webhook_url">
		<div class="property-label"><label for="ps_nexi_webhook_url"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_WEBHOOK', 'Payment messages');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_nexi_webhook_url" readonly value="<?php echo hsc(ConfigboxPaymentUrls::canonicalWebhookUrl('nexi', 'commerce2payment'));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_WEBHOOK_HELP', 'Nothing to set up at Nexi: every payment tells Nexi this address itself. Nexi only sends to https addresses.');?></div>
		</div>
	</div>
</div>
