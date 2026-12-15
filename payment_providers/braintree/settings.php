<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings partial for the Braintree provider. Input names match getSettingKeys(): merchant_id,
 * public_key, private_key, tokenization_key. Built like the form's own fields.
 *
 * @var KStorage $settings
 */
$fields = array(
	'merchant_id'      => array(KText::_('AGENTPAY_FIELD_MERCHANT_ID', 'Merchant ID'), ''),
	'public_key'       => array(KText::_('AGENTPAY_FIELD_PUBLIC_KEY', 'Public key'), ''),
	'private_key'      => array(KText::_('AGENTPAY_FIELD_PRIVATE_KEY', 'Private key'), ''),
	'tokenization_key' => array(KText::_('AGENTPAY_FIELD_TOKENIZATION_KEY', 'Tokenization key'), KText::_('AGENTPAY_FIELD_BRAINTREE_TOKENIZATION_HELP', 'Only for AI agents paying with Google Pay: the tokenization key from the Braintree Control Panel (Settings, API).')),
);
?>
<div class="commerce2-provider-settings commerce2-provider-braintree">
	<?php $secretState = (array) $settings->get('__secret_state', array()); ?>
	<?php foreach ($fields as $name => $field) { ?>
		<?php if (array_key_exists($name, $secretState)) { echo Commerce2ProviderSecrets::renderField('ps_'.$name, $name, $field[0], $secretState[$name], false, $field[1]); continue; } ?>
		<div class="cb-field property-type-string property-name-<?php echo hsc($name);?>">
			<div class="property-label"><label for="ps_<?php echo hsc($name);?>"><?php echo hsc($field[0]);?></label></div>
			<div class="property-body">
				<input class="form-control" type="text" id="ps_<?php echo hsc($name);?>" name="<?php echo hsc($name);?>" autocomplete="off" value="<?php echo hsc($settings->get($name, ''));?>" />
				<?php if ($field[1] !== '') { ?><div class="form-text"><?php echo hsc($field[1]);?></div><?php } ?>
			</div>
		</div>
	<?php } ?>
</div>
