<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for Redsys. Input names MUST match getSettingKeys(): merchant_code, terminal, secret_key,
 * input_mode, bizum.
 *
 * @var object $settings
 */
$secretState = (array) $settings->get('__secret_state', array());
$inputMode = ($settings->get('input_mode', 'embedded') === 'redirect') ? 'redirect' : 'embedded';
$bizum = ((string) $settings->get('bizum', '0') === '1') ? '1' : '0';
?>
<div class="commerce2-provider-settings commerce2-provider-redsys">
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_HINT', 'Your bank gives you the merchant code, the terminal and the secret key. Test mode uses Redsys\'s test environment, which has a terminal of its own.');?></p>

	<div class="cb-field property-type-string property-name-merchant_code">
		<div class="property-label"><label for="ps_redsys_merchant_code"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_MERCHANT_CODE', 'Merchant code (FUC)');?> *</label></div>
		<div class="property-body">
			<input class="form-control" type="text" inputmode="numeric" id="ps_redsys_merchant_code" name="merchant_code" autocomplete="off" maxlength="9" value="<?php echo hsc($settings->get('merchant_code', ''));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_MERCHANT_CODE_HELP', 'Nine digits. In Redsys\'s portal: Merchant settings. For a try without an account, test mode takes Redsys\'s public test merchant 999008881.');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-terminal">
		<div class="property-label"><label for="ps_redsys_terminal"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_TERMINAL', 'Terminal');?> *</label></div>
		<div class="property-body">
			<input class="form-control" type="text" inputmode="numeric" id="ps_redsys_terminal" name="terminal" autocomplete="off" maxlength="3" value="<?php echo hsc($settings->get('terminal', '1'));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_TERMINAL_HELP', 'The terminal\'s number, usually 1. Each terminal has its currency: use one in the store\'s currency.');?></div>
		</div>
	</div>

	<?php echo Commerce2ProviderSecrets::renderField('ps_redsys_secret_key', 'secret_key', KText::_('COMMERCE2_PAYMENT_REDSYS_SECRET_KEY', 'Secret key (SHA-512)'), $secretState['secret_key'] ?? null, true,
		KText::_('COMMERCE2_PAYMENT_REDSYS_SECRET_KEY_HELP', 'In Redsys\'s portal: Merchant settings, the key symbol of the terminal ("Ver clave"). Test and live terminals have different keys.'));?>

	<div class="cb-field property-type-string property-name-input_mode">
		<div class="property-label"><label for="ps_redsys_input_mode"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_MODE', 'Customers enter their card');?></label></div>
		<div class="property-body">
			<select class="form-select" id="ps_redsys_input_mode" name="input_mode">
				<option value="embedded"<?php echo ($inputMode === 'embedded') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_MODE_SHOP', 'In the shop');?></option>
				<option value="redirect"<?php echo ($inputMode === 'redirect') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_MODE_PAGE', 'On Redsys\'s payment page');?></option>
			</select>
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_MODE_HELP', 'In the shop, the card fields come from Redsys (inSite), so card details never reach your server. Your bank has to switch inSite on, and in Redsys\'s portal your shop\'s address goes into "Dominios inSite permitidos".');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-bizum">
		<div class="property-label"><label for="ps_redsys_bizum"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_BIZUM', 'Offer Bizum');?></label></div>
		<div class="property-body">
			<select class="form-select" id="ps_redsys_bizum" name="bizum">
				<option value="0"<?php echo ($bizum === '0') ? ' selected="selected"' : '';?>><?php echo KText::_('No');?></option>
				<option value="1"<?php echo ($bizum === '1') ? ' selected="selected"' : '';?>><?php echo KText::_('Yes');?></option>
			</select>
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_BIZUM_HELP', 'Only for orders in euros, and only where your bank switched Bizum on for the terminal. Customers choose it in the shop and confirm it on Redsys\'s page with their phone. On Redsys\'s payment page Bizum appears by itself where the terminal has it.');?></div>
		</div>
	</div>

	<div class="cb-field property-type-string property-name-webhook_url">
		<div class="property-label"><label for="ps_redsys_webhook_url"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_NOTIFICATION', 'Notification URL');?></label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_redsys_webhook_url" readonly value="<?php echo hsc(ConfigboxPaymentUrls::canonicalWebhookUrl('redsys', 'commerce2payment'));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_NOTIFICATION_HELP', 'Every payment sends this address to Redsys. In Redsys\'s portal, set the online notification of the terminal to HTTP (synchronous or asynchronous): payments on Redsys\'s page and Bizum are then confirmed even when the customer closes the browser.');?></div>
		</div>
	</div>
</div>
