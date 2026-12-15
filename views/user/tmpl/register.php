<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewUser */
?>
<?php // The wrapper attributes carry the JS init calls - without them configbox/user never
      // initializes and the register form falls back to its classic POST. ?>
<div <?php echo $this->getViewAttributes();?>>
<div id="layout-register">

<h1 class="componentheading"><?php echo KText::_('Register');?></h1>

<?php
/**
 * With JS on, configbox/user intercepts the submit and sends the registration over the cbx-api
 * (server.submitForm); the POST below is the no-JS fallback. The client navigates to the return
 * URLs the form carries - see the note on the login form for why they exist.
 */
?>
<form class="cb-register-form" method="post" action="<?php echo KLink::getRoute('index.php', true);?>">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

	<div class="form-floating">
		<input class="form-control" id="configbox_firstname" type="text" name="firstname" value="" placeholder="<?php echo KText::_('First Name');?>" />
		<label for="configbox_firstname"><?php echo KText::_('First Name');?></label>
	</div>

	<div class="form-floating">
		<input class="form-control" id="configbox_lastname" type="text" name="lastname" value="" placeholder="<?php echo KText::_('Last Name');?>" />
		<label for="configbox_lastname"><?php echo KText::_('Last Name');?></label>
	</div>

	<div class="form-floating">
		<input class="form-control" id="configbox_email" type="email" name="email" value="" autocomplete="username" placeholder="<?php echo KText::_('Email Address');?>" />
		<label for="configbox_email"><?php echo KText::_('Email Address');?></label>
	</div>

	<div class="form-floating">
		<input class="form-control" id="configbox_password" type="password" name="password" value="" autocomplete="new-password" placeholder="<?php echo KText::_('Password');?>" />
		<label for="configbox_password"><?php echo KText::_('Password');?></label>
	</div>

	<div class="form-floating">
		<input class="form-control" id="configbox_password2" type="password" name="passwordconf" value="" autocomplete="new-password" placeholder="<?php echo KText::_('Repeat Password');?>" />
		<label for="configbox_password2"><?php echo KText::_('Repeat Password');?></label>
		<div class="invalid-feedback"></div>
	</div>

	<div class="form-floating">
		<?php echo ConfigboxTimeZoneHelper::getAccountSelectHtml('', 'timezone', 'configbox_timezone', 'form-select'); ?>
		<label for="configbox_timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
	</div>

	<?php if (ConfigboxDocumentCurrency::storeHasChoice()) { ?>
		<div class="form-floating cb-register-currency">
			<?php echo ConfigboxDocumentCurrency::renderPreferenceSelect('preferred_currency_id', 'configbox_preferred_currency', null, 'form-select'); ?>
			<label for="configbox_preferred_currency"><?php echo KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency');?></label>
		</div>
	<?php } ?>

	<div class="cb-register-messages" data-mismatch-text="<?php echo hsc(KText::_('The password confirmation does not match the password.'));?>"></div>

	<div class="cb-form-buttons">
		<?php // Registration is reached from the login page; Cancel goes back there. ?>
		<a class="btn btn-outline-secondary cb-register-cancel" href="<?php echo KLink::getRoute('index.php?option=com_configbox&view=user&layout=login', false);?>"><?php echo KText::_('Cancel');?></a>
		<button type="submit" class="btn btn-primary" name="submitform"><?php echo KText::_('Register');?></button>
	</div>

	<div class="hidden-fields">
		<input type="hidden" name="option" 		value="com_configbox" />
		<input type="hidden" name="task" 		value="registerUser" />
		<input type="hidden" name="controller" 	value="user" />
		<input type="hidden" name="return_failure" 	value="<?php echo urlencode($this->urlSelf);?>" />
		<input type="hidden" name="return_success" 	value="<?php echo urlencode(KLink::getRoute('index.php?option=com_configbox&view=user', false));?>" />
	</div>

</form>

</div>
</div>
