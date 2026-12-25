<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for PostFinance Checkout. Input names MUST match getSettingKeys(): space_id, user_id,
 * auth_key, input_mode, method_*.
 *
 * @var object $settings
 */
$secretState = (array) $settings->get('__secret_state', array());
?>
<div class="commerce2-provider-settings commerce2-provider-postfinance">
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_HINT', 'Test mode uses PostFinance\'s test environment - the same space and the same key work for both.');?></p>

	<div class="cb-field property-type-string property-name-space_id">
		<div class="property-label"><label for="ps_postfinance_space_id"><?php echo KText::_('PAYMENTS_PF_SPACE_ID');?> *</label></div>
		<div class="property-body">
			<input class="form-control" type="text" inputmode="numeric" id="ps_postfinance_space_id" name="space_id" autocomplete="off" value="<?php echo hsc($settings->get('space_id', ''));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_SPACE_HELP', 'The number next to your space\'s name at the top of PostFinance Checkout, without the #. Open the space first: the account has a number of its own.');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-user_id">
		<div class="property-label"><label for="ps_postfinance_user_id"><?php echo KText::_('PAYMENTS_PF_USER_ID');?> *</label></div>
		<div class="property-body">
			<input class="form-control" type="text" inputmode="numeric" id="ps_postfinance_user_id" name="user_id" autocomplete="off" value="<?php echo hsc($settings->get('user_id', ''));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_USER_HELP', 'In PostFinance Checkout: Account, Application Users. The number in the ID column.');?></div>
		</div>
	</div>

	<?php echo Commerce2ProviderSecrets::renderField('ps_postfinance_auth_key', 'auth_key', KText::_('PAYMENTS_PF_API_SECRET'), $secretState['auth_key'] ?? null, true,
		KText::_('COMMERCE2_PAYMENT_POSTFINANCE_KEY_HELP', 'PostFinance shows it once, when the application user is created. Lost it? Generate a new key on the application user\'s page.'));?>

	<?php $inputMode = ($settings->get('input_mode', 'embedded') === 'redirect') ? 'redirect' : 'embedded';?>
	<div class="cb-field property-type-string property-name-input_mode">
		<div class="property-label"><label for="ps_postfinance_input_mode"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_MODE', 'Customers pay');?></label></div>
		<div class="property-body">
			<select class="form-select" id="ps_postfinance_input_mode" name="input_mode">
				<option value="embedded"<?php echo ($inputMode === 'embedded') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_MODE_SHOP', 'In the shop');?></option>
				<option value="redirect"<?php echo ($inputMode === 'redirect') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_MODE_PAGE', 'On PostFinance\'s payment page');?></option>
			</select>
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_MODE_HELP', 'In the shop, the card fields come from PostFinance, so card details never reach your server. PostFinance Pay and E-Finance always open PostFinance\'s sign-in and then return to the shop.');?></div>
		</div>
	</div>

	<?php echo Commerce2PaymentProviderRegistry::getProvider('postfinance')->renderMethodChoices($settings);?>

	<div class="cb-field property-type-string property-name-webhook_url">
		<div class="property-label"><label for="ps_postfinance_webhook_url"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_WEBHOOK', 'Webhook URL');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_postfinance_webhook_url" readonly value="<?php echo hsc(ConfigboxPaymentUrls::canonicalWebhookUrl('postfinance', 'commerce2payment'));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_POSTFINANCE_WEBHOOK_HELP', 'Register this address in the space\'s settings (General, Webhook URLs) and add a webhook listener for Transaction. Payments then arrive even when the customer closes the browser.');?></div>
		</div>
	</div>
</div>
