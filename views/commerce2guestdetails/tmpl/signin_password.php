<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * The first panel of the sign-in in "Your details" (part 'signin'): the lead, the card's alert, e-mail and password
 * ("Forgot your password?" on its label row, the eye to show it), "Sign in", "or" and "Sign in with a passkey" where the
 * platform has passkeys, and the way back to the details. The fields belong to the form $this->signInFormIds['signin']
 * (part 'signinforms').
 *
 * The e-mail field says username webauthn: the account a saved password belongs to, and the browser's passkeys in the
 * same suggestions where the platform offers them. The address typed under "Your details" is carried over.
 *
 * The lead says why the card shows: data-text-open (the visitor chose "Sign in"), data-text-exists (the address typed
 * has an account). In the second case "Use another e-mail address" stands in place of "Continue as a guest".
 */
$form = hsc($this->signInFormIds['signin']);
?>
<div class="cb-login-panel cb-login-panel--signin">

	<p class="cb-login-lead commerce2-guest-signin-lead"
		data-text-open="<?php echo hsc(KText::_('COMMERCE2_GUEST_SIGNIN_LEAD', 'Use your saved addresses and your prices. Your cart stays as it is.'));?>"
		data-text-exists="<?php echo hsc(ConfigboxGuestAccount::getAccountExistsMessage());?>"><?php echo KText::_('COMMERCE2_GUEST_SIGNIN_LEAD', 'Use your saved addresses and your prices. Your cart stays as it is.');?></p>

	<div class="cb-login-form" data-form-part="<?php echo $form;?>">

		<div class="alert alert-danger cb-login-summary" role="alert" data-form-issues-summary hidden></div>

		<div class="cb-login-field">
			<label class="form-label" for="cb_guest_signin_email"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_EMAIL', 'E-mail address');?></label>
			<input form="<?php echo $form;?>" class="form-control" id="cb_guest_signin_email" type="email" name="email" value="" autocomplete="username webauthn" autocapitalize="off" spellcheck="false" required />
		</div>

		<div class="cb-login-field">
			<div class="cb-login-label-row">
				<label class="form-label" for="cb_guest_signin_password"><?php echo KText::_('Password');?></label>
				<button type="button" class="btn btn-link cb-login-forgot"><?php echo KText::_('LOGIN_FORGOT', 'Forgot your password?');?></button>
			</div>
			<div class="input-group cb-login-password">
				<input form="<?php echo $form;?>" class="form-control" id="cb_guest_signin_password" type="password" name="password" value="" autocomplete="current-password" required />
				<button type="button" class="btn cb-login-reveal" aria-controls="cb_guest_signin_password" aria-pressed="false"
						aria-label="<?php echo hsc(KText::_('LOGIN_SHOW_PASSWORD', 'Show password'));?>"
						data-label-show="<?php echo hsc(KText::_('LOGIN_SHOW_PASSWORD', 'Show password'));?>"
						data-label-hide="<?php echo hsc(KText::_('LOGIN_HIDE_PASSWORD', 'Hide password'));?>">
					<i class="fa fa-eye" aria-hidden="true"></i>
				</button>
			</div>
		</div>

		<button form="<?php echo $form;?>" type="submit" class="btn btn-primary cb-login-submit" name="submitform" data-busy-label="<?php echo hsc(KText::_('LOGIN_SIGNING_IN', 'Signing in...'));?>">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SUBMIT', 'Sign in');?></span>
		</button>

		<?php // After the sign-in: this page again, as the customer's (checked by the server) ?>
		<input form="<?php echo $form;?>" type="hidden" name="return_success" value="<?php echo hsc(ConfigboxLoginHelper::toSafeReturnUrl($this->urlReturn));?>" />
	</div>

	<?php if ($this->offerPasskeySignIn) { ?>
		<?php // Passkeys of the platform are bound to an account: the e-mail address above comes first ?>
		<div class="cb-login-or" aria-hidden="true"><span><?php echo KText::_('LOGIN_OR', 'or');?></span></div>
		<button type="button" class="btn btn-outline-secondary cb-login-passkey" data-msg-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>" data-msg-unsupported="<?php echo hsc(KText::_('LOGIN_PASSKEY_UNSUPPORTED', 'This browser cannot use passkeys. Please sign in with your password.'));?>" data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_WITH_PASSKEY', 'Sign in with a passkey');?></span>
		</button>
	<?php } ?>

	<p class="commerce2-guest-signin-back"><?php echo KText::_('COMMERCE2_GUEST_NO_ACCOUNT', 'No account?');?>
		<button type="button" class="cb-link commerce2-guest-signin-close"><?php echo KText::_('COMMERCE2_GUEST_CONTINUE_AS_GUEST', 'Continue as a guest');?></button></p>
	<p class="commerce2-guest-signin-back commerce2-guest-signin-other" hidden>
		<button type="button" class="cb-link cb-login-other-email"><?php echo KText::_('LOGIN_INPLACE_OTHER_EMAIL', 'Use another e-mail address');?></button></p>

</div>
