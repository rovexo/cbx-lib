<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Guestdetails
 *
 * The second step of the sign-in in "Your details" (part 'signin'), when the account has one: the lead, who signs in,
 * a code of the authenticator app or a backup code (one-time-code, numeric), "Confirm and sign in", and the other ways
 * the account has - each shown by configbox/loginForm only where the account has it. An account whose only factors the
 * platform's own page checks gets "Continue to confirm" in place of the code field. The fields belong to the form
 * $this->signInFormIds['second'] (part 'signinforms'); the title of "Your details" says "Confirm it is you".
 */
$form = hsc($this->signInFormIds['second']);
?>
<div class="cb-login-panel cb-login-panel--second" hidden>

	<div class="cb-login-second-form" data-form-part="<?php echo $form;?>">

		<p class="cb-login-lead cb-login-second-lead"
			data-text-authenticator="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_APP', 'Open your authenticator app and enter the six-digit code it shows for this shop.'));?>"
			data-text-backup_code="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_BACKUP', 'Enter one of your backup codes. Each code works once.'));?>"
			data-text-passkey="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_PASSKEY', 'Use your passkey to confirm it is you.'));?>"
			data-text-elsewhere="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_ELSEWHERE', 'Your account confirms the sign-in on a page of its own. Continue there to finish signing in.'));?>"></p>

		<?php // Who signs in: the address typed, put here by configbox/loginForm ?>
		<p class="cb-login-second-account"><span class="cb-login-second-account-name"></span></p>

		<div class="alert alert-danger cb-login-second-error" role="alert" hidden></div>

		<div class="cb-login-field cb-login-second-code">
			<label class="form-label" for="cb_guest_second_code" data-text-authenticator="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CODE_APP', 'Code from your app'));?>" data-text-backup_code="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CODE_BACKUP', 'Backup code'));?>"><?php echo KText::_('LOGIN_SECOND_STEP_CODE_APP', 'Code from your app');?></label>
			<input form="<?php echo $form;?>" class="form-control cb-login-code-input" id="cb_guest_second_code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="12" />
		</div>
		<input form="<?php echo $form;?>" type="hidden" name="method" value="authenticator" />

		<button form="<?php echo $form;?>" type="submit" class="btn btn-primary cb-login-submit cb-login-second-submit" data-busy-label="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CHECKING', 'Checking...'));?>">
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SECOND_STEP_SUBMIT', 'Confirm and sign in');?></span>
		</button>
		<button type="button" class="btn btn-primary cb-login-submit cb-login-second-passkey" data-msg-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>" data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>" hidden>
			<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
			<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SECOND_STEP_USE_PASSKEY_NOW', 'Use my passkey');?></span>
		</button>
		<button type="button" class="btn btn-primary cb-login-submit cb-login-second-continue" hidden><?php echo KText::_('LOGIN_SECOND_STEP_CONTINUE_ELSEWHERE', 'Continue to confirm');?></button>
	</div>

	<div class="cb-login-second-alternatives">
		<button type="button" class="btn btn-outline-secondary cb-login-second-switch" data-method="authenticator" hidden><?php echo KText::_('LOGIN_SECOND_STEP_USE_APP', 'Use the authenticator app instead');?></button>
		<button type="button" class="btn btn-outline-secondary cb-login-second-switch" data-method="passkey" hidden><?php echo KText::_('LOGIN_SECOND_STEP_USE_PASSKEY', 'Use a passkey instead');?></button>
		<button type="button" class="btn btn-outline-secondary cb-login-second-switch" data-method="backup_code" hidden><?php echo KText::_('LOGIN_SECOND_STEP_USE_BACKUP', 'Use a backup code instead');?></button>
		<button type="button" class="btn btn-outline-secondary cb-login-second-elsewhere" hidden><?php echo KText::_('LOGIN_SECOND_STEP_ELSEWHERE', 'Use another way to confirm');?></button>
	</div>

	<?php // "I have none of these any more": the sign-in page's part, its fields in the form $this->signInFormIds['help'] ?>
	<?php echo KenedoView::getView('ConfigboxViewUser')->getLoginHelpHtml('commerce2_guest_', $this->signInFormIds['help']);?>

	<p class="commerce2-guest-signin-back commerce2-guest-second-back"><button type="button" class="cb-link cb-login-second-back"><?php echo KText::_('LOGIN_BACK_TO_SIGN_IN', 'Back to sign in');?></button></p>

</div>
