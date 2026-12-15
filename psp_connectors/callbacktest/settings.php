<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this KenedoPropertyPaymentmethodparams */
?>

<div id="property-name-shared-secret" class="property-name-shared-secret cb-field property-type-string">
	<div class="property-label">
		<?php echo KText::_('Shared secret');?>
	</div>
	<div class="property-body">
		<div class="property-type-text">
			<?php echo ConfigboxPaymentSecrets::renderConnectorSecretInput($this, 'shared_secret');?>
		</div>
		<div class="property-description">
			<?php echo KText::_('The notification request must present this value to be accepted. Leave it empty and every callback is refused.');?>
		</div>
	</div>
</div>

<div id="property-name-testmode" class="property-name-testmode cb-field property-type-radio">
	<div class="property-label">
		<?php echo KText::_('Test Mode');?>
	</div>
	<div class="property-body">
		<input id="testmodeyes" type="radio" name="testmode" value="1" <?php echo ($this->settings->get('testmode') == 1) ? 'checked = "checked"':''; ?> /><label for="testmodeyes"><?php echo KText::_('CBYES');?></label>
		<input id="testmodeno" type="radio" name="testmode" value="0" <?php echo ($this->settings->get('testmode') == 0) ? 'checked = "checked"':''; ?> /><label for="testmodeno"><?php echo KText::_('CBNO');?></label>
	</div>
</div>
