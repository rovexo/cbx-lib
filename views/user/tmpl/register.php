<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewUser */
?>
<?php // The wrapper attributes carry the JS init calls - without them configbox/user never
      // initializes and the register form falls back to its classic POST. ?>
<div <?php echo $this->getViewAttributes();?>>
<div id="layout-register" class="cb-card cb-register-card">

<h1 class="componentheading"><?php echo KText::_('Register');?></h1>

<?php
/**
 * With JS on, configbox/user checks the fields, then sends the registration over the cbx-api (server.submitForm); the
 * POST below is the no-JS fallback. The client navigates to the return URLs the form carries - see the note on the
 * login form for why they exist. novalidate: the messages stand under the fields, in the store's language, instead
 * of in the browser's bubbles.
 */
$optional = ' <span class="cb-optional">'.KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional').'</span>';
$textEmail = KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.');
$textPassword = KText::_('Please pick a password.');
?>
<form class="cb-register-form" method="post" action="<?php echo KLink::getRoute('index.php', true);?>" novalidate>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

	<div class="cb-register-row">
		<div class="cb-form-field">
			<label class="cb-label" for="configbox_firstname"><?php echo KText::_('First name').$optional;?></label>
			<input class="cb-field" id="configbox_firstname" type="text" name="firstname" value="" autocomplete="given-name" aria-describedby="configbox_firstname_error" />
			<p class="cb-error-text" id="configbox_firstname_error"></p>
		</div>

		<div class="cb-form-field">
			<label class="cb-label" for="configbox_lastname"><?php echo KText::_('Last name').$optional;?></label>
			<input class="cb-field" id="configbox_lastname" type="text" name="lastname" value="" autocomplete="family-name" aria-describedby="configbox_lastname_error" />
			<p class="cb-error-text" id="configbox_lastname_error"></p>
		</div>
	</div>

	<div class="cb-form-field">
		<label class="cb-label" for="configbox_email"><?php echo KText::_('Email address');?></label>
		<input class="cb-field" id="configbox_email" type="email" inputmode="email" name="email" value="" autocomplete="username" autocapitalize="off" spellcheck="false" required data-required="1" data-validate="email" data-message-missing="<?php echo hsc(KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.'));?>" data-message-invalid="<?php echo hsc($textEmail);?>" aria-describedby="configbox_email_error" />
		<p class="cb-error-text" id="configbox_email_error"></p>
	</div>

	<div class="cb-register-row">
		<div class="cb-form-field">
			<label class="cb-label" for="configbox_password"><?php echo KText::_('Password');?></label>
			<input class="cb-field" id="configbox_password" type="password" name="password" value="" autocomplete="new-password" required data-required="1" data-message-missing="<?php echo hsc($textPassword);?>" aria-describedby="configbox_password_hint configbox_password_error" />
			<p class="cb-hint" id="configbox_password_hint"><?php echo hsc(ConfigboxPasswordRules::getHint());?></p>
			<p class="cb-error-text" id="configbox_password_error"></p>
		</div>

		<div class="cb-form-field">
			<label class="cb-label" for="configbox_password2"><?php echo KText::_('Repeat password');?></label>
			<input class="cb-field" id="configbox_password2" type="password" name="passwordconf" value="" autocomplete="new-password" required data-required="1" data-repeats="configbox_password" data-message-missing="<?php echo hsc(KText::_('REGISTER_PASSWORD_REPEAT_MISSING', 'Repeat the password.'));?>" data-message-repeat="<?php echo hsc(KText::_('The password confirmation does not match the password.'));?>" aria-describedby="configbox_password2_error" />
			<p class="cb-error-text" id="configbox_password2_error"></p>
		</div>
	</div>

	<div class="cb-form-field">
		<label class="cb-label" for="configbox_timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
		<?php echo ConfigboxTimeZoneHelper::getAccountSelectHtml('', 'timezone', 'configbox_timezone', 'cb-field', array('aria-describedby' => 'configbox_timezone_error')); ?>
		<p class="cb-error-text" id="configbox_timezone_error"></p>
	</div>

	<?php if (ConfigboxDocumentCurrency::storeHasChoice()) { ?>
		<div class="cb-form-field cb-register-currency">
			<label class="cb-label" for="configbox_preferred_currency"><?php echo KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency');?></label>
			<span class="cb-select"><?php echo ConfigboxDocumentCurrency::renderPreferenceSelect('preferred_currency_id', 'configbox_preferred_currency', null, 'cb-field').ConfigboxStorefrontIconHelper::get('chevron-down'); ?></span>
			<p class="cb-error-text" id="configbox_preferred_currency_error"></p>
		</div>
	<?php } ?>

	<?php // What the server refuses that is about no single field ?>
	<p class="cb-error-text cb-register-messages" role="alert"></p>

	<div class="cb-register-buttons">
		<?php // Registration is reached from the login page; Cancel goes back there. ?>
		<a class="cb-btn cb-btn-outline cb-register-cancel" href="<?php echo KLink::getRoute('index.php?option=com_configbox&view=user&layout=login', false);?>"><?php echo KText::_('Cancel');?></a>
		<button type="submit" class="cb-btn cb-btn-primary" name="submitform">
			<span class="cb-btn-label-idle"><?php echo KText::_('Register');?></span>
			<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('INVITATION_PAGE_BUSY', 'Setting up your account…'));?>"></span>
		</button>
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
