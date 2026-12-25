<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * "Forgot your password?" of the sign-in in "Your details" (part 'signin'): ConfigBox's code by e-mail, then a new
 * password, which signs the customer in. The same steps as the sign-in page's; the fields belong to the forms
 * $this->signInFormIds['recover_request'] and ['recover_change'] (part 'signinforms'). The title of "Your details"
 * says "Set a new password".
 */
$request = hsc($this->signInFormIds['recover_request']);
$change = hsc($this->signInFormIds['recover_change']);
?>
<div class="cb-login-panel cb-login-panel--recover" hidden>

	<div class="cb-login-recover-request" data-form-part="<?php echo $request;?>">
		<p class="cb-login-lead"><?php echo KText::_('LOGIN_RECOVER_LEAD', 'Enter the e-mail address of your account. We will send you a code to set a new password with.');?></p>
		<div class="alert alert-danger cb-login-recover-error" role="alert" hidden></div>
		<div class="cb-login-field">
			<label class="form-label" for="cb_guest_recover_email"><?php echo KText::_('Email address');?></label>
			<input form="<?php echo $request;?>" class="form-control" id="cb_guest_recover_email" type="email" name="recover_email" autocomplete="username" inputmode="email" required />
		</div>
		<button form="<?php echo $request;?>" type="submit" class="btn btn-primary cb-login-submit">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_RECOVER_SEND', 'Send the code');?></span>
		</button>
	</div>

	<div class="cb-login-recover-change" data-form-part="<?php echo $change;?>" hidden>
		<p class="cb-login-lead"><?php echo KText::_('We have sent a verification code to your email address. Please enter the code and pick a new password.');?></p>
		<div class="alert alert-danger cb-login-recover-error" role="alert" hidden></div>
		<div class="cb-login-field">
			<label class="form-label" for="cb_guest_verification_code"><?php echo KText::_('Verification code');?></label>
			<input form="<?php echo $change;?>" class="form-control" id="cb_guest_verification_code" type="text" name="verification_code" autocomplete="one-time-code" required />
		</div>
		<div class="cb-login-field">
			<label class="form-label" for="cb_guest_new_password"><?php echo KText::_('LOGIN_NEW_PASSWORD', 'New password');?></label>
			<input form="<?php echo $change;?>" class="form-control" id="cb_guest_new_password" type="password" name="new_password" autocomplete="new-password" aria-describedby="cb_guest_new_password_hint" required />
			<p class="cb-hint" id="cb_guest_new_password_hint"><?php echo hsc(ConfigboxPasswordRules::getHint());?></p>
		</div>
		<button form="<?php echo $change;?>" type="submit" class="btn btn-primary cb-login-submit">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_RECOVER_CHANGE', 'Save and sign in');?></span>
		</button>
	</div>

	<p class="commerce2-guest-signin-back"><button type="button" class="cb-link cb-login-back"><?php echo KText::_('LOGIN_BACK_TO_SIGN_IN', 'Back to sign in');?></button></p>

</div>
