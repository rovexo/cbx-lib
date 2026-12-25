<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for Klarna. Input names MUST match getSettingKeys(): api_username, api_password, region.
 *
 * @var object $settings
 */
$secretState = (array) $settings->get('__secret_state', array());
$regions = array(
	'eu' => KText::_('COMMERCE2_PAYMENT_KLARNA_REGION_EU', 'Europe'),
	'na' => KText::_('COMMERCE2_PAYMENT_KLARNA_REGION_NA', 'North America'),
	'oc' => KText::_('COMMERCE2_PAYMENT_KLARNA_REGION_OC', 'Oceania'),
);
?>
<div class="commerce2-provider-settings commerce2-provider-klarna">
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_KLARNA_HINT', 'Customers pay in your shop: Klarna\'s window opens over the payment page. The money is collected at purchase - if you deliver later than 24 hours after the order, Klarna has to approve that first. Test mode needs a key from Klarna\'s playground, live payments one from the production portal.');?></p>

	<div class="cb-field property-type-string property-name-api_username">
		<div class="property-label"><label for="ps_klarna_api_username"><?php echo KText::_('PAYMENTS_KLARNA_USERNAME');?> *</label></div>
		<div class="property-body">
			<input class="form-control" type="text" id="ps_klarna_api_username" name="api_username" autocomplete="off" value="<?php echo hsc($settings->get('api_username', ''));?>" />
			<div class="form-text"><?php echo KText::_('COMMERCE2_PAYMENT_KLARNA_KEY_HELP', 'In the Klarna portal: Settings, Klarna API Keys. The downloaded file holds the username and the password.');?></div>
		</div>
	</div>

	<?php echo Commerce2ProviderSecrets::renderField('ps_klarna_api_password', 'api_password', KText::_('PAYMENTS_KLARNA_PASSWORD'), $secretState['api_password'] ?? null, true, KText::_('PAYMENTS_PAIRED_WITH_USERNAME'));?>

	<div class="cb-field property-type-dropdown property-name-region">
		<div class="property-label"><label for="ps_klarna_region"><?php echo KText::_('PAYMENTS_KLARNA_REGION');?></label></div>
		<div class="property-body">
			<select class="form-select" id="ps_klarna_region" name="region">
				<?php foreach ($regions as $key => $label) { ?>
					<option value="<?php echo hsc($key);?>"<?php echo ((string) $settings->get('region', 'eu') === $key) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
			<div class="form-text"><?php echo KText::_('PAYMENTS_KLARNA_REGION_HELP');?></div>
		</div>
	</div>
</div>
