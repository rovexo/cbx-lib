<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The sign-in under an e-mail field of another form (the checkout's, the quote request's, the dialog "Add to a
 * quote"), in place of the first panel of loginform.php: the password, the button and the ways on. The address is the
 * one in the field above; configbox/guestdetails copies it here. Driven by configbox/loginForm like the card.
 *
 * @var $this ConfigboxViewUser
 */
?>
<div class="cb-login-panel cb-login-panel--signin">

	<p class="cb-login-inplace-lead" data-text-exists="<?php echo hsc(ConfigboxGuestAccount::getAccountExistsMessage());?>" data-text-open="<?php echo hsc(KText::_('LOGIN_INPLACE_LEAD', 'Enter the e-mail address of your customer account above and your password here.'));?>"></p>

	<form class="cb-login-form" method="post" action="<?php echo hsc($this->urlLoginTask);?>" aria-label="<?php echo hsc(KText::_('LOGIN_TITLE', 'Sign in'));?>"<?php echo $this->loginFormAttributes;?>>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

		<div class="alert alert-danger cb-login-summary" role="alert" data-form-issues-summary hidden></div>

		<?php // For password managers: which account the password belongs to ?>
		<input class="cb-login-username" type="text" name="email" value="" autocomplete="username" tabindex="-1" aria-hidden="true" readonly />

		<div class="cb-login-field">
			<label class="cb-label" for="cb_inplace_password"><?php echo KText::_('Password');?></label>
			<input class="form-control" id="cb_inplace_password" type="password" name="password" value="" autocomplete="current-password" required />
		</div>

		<button type="submit" class="btn btn-primary cb-login-submit" name="submitform" data-busy-label="<?php echo hsc(KText::_('LOGIN_SIGNING_IN', 'Signing in...'));?>">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SUBMIT', 'Sign in');?></span>
		</button>

		<input type="hidden" name="return_success" value="<?php echo hsc($this->loginReturnUrl);?>" />
	</form>

	<div class="cb-login-inplace-links">
		<button type="button" class="btn btn-link cb-login-forgot"><?php echo KText::_('LOGIN_FORGOT', 'Forgot your password?');?></button>
		<?php if ($this->offerPasskeySignIn) { ?>
			<button type="button" class="btn btn-link cb-login-passkey" data-msg-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>" data-msg-unsupported="<?php echo hsc(KText::_('LOGIN_PASSKEY_UNSUPPORTED', 'This browser cannot use passkeys. Please sign in with your password.'));?>" data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>">
				<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
				<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_WITH_PASSKEY', 'Sign in with a passkey');?></span>
			</button>
		<?php } ?>
		<?php // The first while the address above has an account, the second when the visitor opened the sign-in ?>
		<button type="button" class="btn btn-link cb-login-other-email"><?php echo KText::_('LOGIN_INPLACE_OTHER_EMAIL', 'Use another e-mail address');?></button>
		<button type="button" class="btn btn-link cb-login-continue" hidden><?php echo KText::_('LOGIN_INPLACE_CONTINUE', 'Continue without signing in');?></button>
	</div>

</div>
