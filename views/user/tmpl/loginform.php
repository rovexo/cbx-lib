<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The sign-in card: on the sign-in page (layout login) and, the same markup, in the sign-in modal
 * (ConfigboxControllerUser::getLoginForm, opened by assets/javascript/loginModal.js). Driven by
 * assets/javascript/loginForm.js, styled by assets/css/login.css (scoped under .cb-login).
 *
 *  - signed out: e-mail and password (shown/hidden with the eye), "Keep me signed in" where the
 *    platform can, "Forgot your password?" (ConfigBox's code-by-e-mail flow, the same on every
 *    platform), and the ways to an account the store offers (ConfigboxLoginHelper::getRegisterLinks())
 *  - the second step, when the account has one: a code of the authenticator app, a backup code or
 *    a passkey (ConfigboxControllerUser::verifySecondStep) - and "Sign in with a passkey" without a
 *    password where the platform has passkeys
 *  - signed in: who, Log out (it ends the platform's session too) and their area(s)
 *
 * The form posts to the loginUser task, which answers JSON; the script sends it and goes where the
 * answer says. The forms of the second step and of the forgotten password are shown by the script, so
 * only it sends them; their method keeps a code or password out of the address all the same. Field problems come back as validationIssues and are put next to their field by
 * configbox/formissues.
 *
 * @var $this ConfigboxViewUser
 */
$idPrefix = $this->loginInModal ? 'cb_modal_' : 'configbox_';
$headingTag = $this->loginInModal ? 'h2' : 'h1';
$initials = '';
foreach (preg_split('/\s+/', trim($this->signedInName)) as $namePart) {
	if ($namePart !== '' && mb_strlen($initials) < 2) {
		$initials .= mb_strtoupper(mb_substr($namePart, 0, 1));
	}
}
?>
<div class="cb-login<?php echo $this->loginInModal ? ' cb-login--modal' : '';?>" data-close-label="<?php echo hsc(KText::_('LOGIN_CLOSE', 'Close'));?>">

<?php if ($this->isLoggedIn) { ?>

	<div class="cb-login-card login-signed-in">

		<div class="cb-login-avatar" aria-hidden="true"><?php echo hsc($initials !== '' ? $initials : '?');?></div>
		<<?php echo $headingTag;?> class="cb-login-title"><?php echo KText::_('LOGIN_SIGNED_IN_TITLE', 'Welcome back');?></<?php echo $headingTag;?>>
		<p class="cb-login-lead"><?php echo KText::_('You are already signed in.');?></p>

		<?php // Who, and Log out - the same bar and button as the account page and the areas (it ends the host's session too). ?>
		<?php echo $this->signedInBarHtml;?>

		<?php if ($this->areaLinks) { ?>
			<nav class="cb-login-links" aria-label="<?php echo hsc(KText::_('LOGIN_AREAS_LABEL', 'Your pages'));?>">
				<?php foreach ($this->areaLinks as $link) { ?>
					<a class="cb-login-link cb-login-link--<?php echo hsc($link['key']);?>" href="<?php echo hsc($link['url']);?>">
						<span class="cb-login-link-title"><?php echo hsc($link['title']);?></span>
						<span class="cb-login-link-arrow" aria-hidden="true">&rarr;</span>
					</a>
				<?php } ?>
			</nav>
		<?php } ?>

	</div>

<?php } else { ?>

	<div class="cb-login-card">

		<div class="cb-login-panel cb-login-panel--signin">

			<<?php echo $headingTag;?> class="cb-login-title" id="<?php echo $idPrefix;?>login_title"><?php echo KText::_('LOGIN_TITLE', 'Sign in');?></<?php echo $headingTag;?>>
			<p class="cb-login-lead"><?php echo KText::_('LOGIN_LEAD', 'Sign in with your e-mail address and password.');?></p>

			<form class="cb-login-form" method="post" action="<?php echo hsc($this->urlLoginTask);?>" aria-labelledby="<?php echo $idPrefix;?>login_title"<?php echo $this->loginFormAttributes;?>>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

				<div class="alert alert-danger cb-login-summary" role="alert" data-form-issues-summary hidden></div>

				<div class="cb-login-field">
					<label class="form-label" for="<?php echo $idPrefix;?>email"><?php echo KText::_('Email address');?></label>
					<?php // Asks for the e-mail address, but a text field: a username is tolerated too (ConfigboxLoginHelper::signIn() takes either), so an older website account still gets in. ?>
					<input class="form-control" id="<?php echo $idPrefix;?>email" type="text" inputmode="email" name="email" value="" autocomplete="username" autocapitalize="off" spellcheck="false" required />
				</div>

				<div class="cb-login-field">
					<div class="cb-login-label-row">
						<label class="form-label" for="<?php echo $idPrefix;?>password"><?php echo KText::_('Password');?></label>
						<button type="button" class="btn btn-link cb-login-forgot"><?php echo KText::_('LOGIN_FORGOT', 'Forgot your password?');?></button>
					</div>
					<div class="input-group cb-login-password">
						<input class="form-control" id="<?php echo $idPrefix;?>password" type="password" name="password" value="" autocomplete="current-password" required />
						<button type="button" class="btn cb-login-reveal" aria-controls="<?php echo $idPrefix;?>password" aria-pressed="false"
								aria-label="<?php echo hsc(KText::_('LOGIN_SHOW_PASSWORD', 'Show password'));?>"
								data-label-show="<?php echo hsc(KText::_('LOGIN_SHOW_PASSWORD', 'Show password'));?>"
								data-label-hide="<?php echo hsc(KText::_('LOGIN_HIDE_PASSWORD', 'Hide password'));?>">
							<i class="fa fa-eye" aria-hidden="true"></i>
						</button>
					</div>
				</div>

				<?php if ($this->offerRemember) { ?>
					<div class="form-check cb-login-remember">
						<input class="form-check-input" type="checkbox" name="remember" value="1" id="<?php echo $idPrefix;?>remember" />
						<label class="form-check-label" for="<?php echo $idPrefix;?>remember"><?php echo KText::_('LOGIN_REMEMBER', 'Keep me signed in');?></label>
					</div>
				<?php } ?>

				<button type="submit" class="btn btn-primary cb-login-submit" name="submitform" data-busy-label="<?php echo hsc(KText::_('LOGIN_SIGNING_IN', 'Signing in...'));?>">
					<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
					<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SUBMIT', 'Sign in');?></span>
				</button>

				<?php // Success goes here when it is an address of this site (the server checks again); empty: the customer's own pages. ?>
				<input type="hidden" name="return_success" value="<?php echo hsc($this->loginReturnUrl);?>" />
			</form>

			<?php if ($this->offerPasskeySignIn) { ?>
				<?php // Passkeys of the platform are bound to an account, so the e-mail address above comes first (as on the platform's own login). ?>
				<div class="cb-login-or" aria-hidden="true"><span><?php echo KText::_('LOGIN_OR', 'or');?></span></div>
				<button type="button" class="btn btn-outline-secondary cb-login-passkey" data-msg-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>" data-msg-unsupported="<?php echo hsc(KText::_('LOGIN_PASSKEY_UNSUPPORTED', 'This browser cannot use passkeys. Please sign in with your password.'));?>" data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>">
					<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
					<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_WITH_PASSKEY', 'Sign in with a passkey');?></span>
				</button>
			<?php } ?>

		</div>

		<?php // The second step, when the account has one (loginUser answered secondStep): a code of the authenticator app, a backup code, a passkey - or the platform's own page for a factor only it can check. ?>
		<div class="cb-login-panel cb-login-panel--second" hidden>

			<<?php echo $headingTag;?> class="cb-login-title" id="<?php echo $idPrefix;?>second_title"><?php echo KText::_('LOGIN_SECOND_STEP_TITLE', 'Confirm it is you');?></<?php echo $headingTag;?>>

			<form class="cb-login-second-form" method="post" novalidate aria-labelledby="<?php echo $idPrefix;?>second_title">
				<p class="cb-login-lead cb-login-second-lead" data-text-authenticator="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_APP', 'Open your authenticator app and enter the six-digit code it shows for this shop.'));?>" data-text-backup_code="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_BACKUP', 'Enter one of your backup codes. Each code works once.'));?>" data-text-passkey="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_PASSKEY', 'Use your passkey to confirm it is you.'));?>" data-text-link="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_LINK', 'Your sign-in was reset. Open the link in the e-mail you got to set it up again. If the link does not work any more, ask for help again.'));?>" data-text-elsewhere="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_LEAD_ELSEWHERE', 'Your account confirms the sign-in on a page of its own. Continue there to finish signing in.'));?>"></p>
				<div class="alert alert-danger cb-login-second-error" role="alert" hidden></div>
				<div class="cb-login-field cb-login-second-code">
					<label class="form-label" for="<?php echo $idPrefix;?>second_code" data-text-authenticator="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CODE_APP', 'Code from your app'));?>" data-text-backup_code="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CODE_BACKUP', 'Backup code'));?>"><?php echo KText::_('LOGIN_SECOND_STEP_CODE_APP', 'Code from your app');?></label>
					<input class="form-control cb-login-code-input" id="<?php echo $idPrefix;?>second_code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="12" />
				</div>
				<input type="hidden" name="method" value="authenticator" />
				<button type="submit" class="btn btn-primary cb-login-submit cb-login-second-submit" data-busy-label="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CHECKING', 'Checking...'));?>">
					<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
					<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SECOND_STEP_SUBMIT', 'Confirm and sign in');?></span>
				</button>
				<button type="button" class="btn btn-primary cb-login-submit cb-login-second-passkey" data-msg-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>" data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>" hidden>
					<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
					<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_SECOND_STEP_USE_PASSKEY_NOW', 'Use my passkey');?></span>
				</button>
				<?php // An account whose only factors the platform's own page checks (user/continueSecondStepElsewhere) ?>
				<button type="button" class="btn btn-primary cb-login-submit cb-login-second-continue" hidden><?php echo KText::_('LOGIN_SECOND_STEP_CONTINUE_ELSEWHERE', 'Continue to confirm');?></button>
			</form>

			<div class="cb-login-second-alternatives">
				<button type="button" class="btn btn-link cb-login-second-switch" data-method="authenticator" hidden><?php echo KText::_('LOGIN_SECOND_STEP_USE_APP', 'Use the authenticator app instead');?></button>
				<button type="button" class="btn btn-link cb-login-second-switch" data-method="backup_code" hidden><?php echo KText::_('LOGIN_SECOND_STEP_USE_BACKUP', 'Use a backup code instead');?></button>
				<button type="button" class="btn btn-link cb-login-second-switch" data-method="passkey" hidden><?php echo KText::_('LOGIN_SECOND_STEP_USE_PASSKEY', 'Use a passkey instead');?></button>
				<button type="button" class="btn btn-link cb-login-second-elsewhere" hidden><?php echo KText::_('LOGIN_SECOND_STEP_ELSEWHERE', 'Use another way to confirm');?></button>
			</div>

			<?php echo $this->getLoginHelpHtml($idPrefix);?>

			<button type="button" class="btn btn-link cb-login-second-back"><?php echo KText::_('LOGIN_BACK_TO_SIGN_IN', 'Back to sign in');?></button>

		</div>

		<?php // ConfigBox's own way back in: a code by e-mail, then a new password - the same on every platform, and it works in the modal. ?>
		<div class="cb-login-panel cb-login-panel--recover" hidden>

			<<?php echo $headingTag;?> class="cb-login-title"><?php echo KText::_('LOGIN_RECOVER_TITLE', 'Set a new password');?></<?php echo $headingTag;?>>

			<form class="cb-login-recover-request" method="post" novalidate>
				<p class="cb-login-lead"><?php echo KText::_('LOGIN_RECOVER_LEAD', 'Enter the e-mail address of your account. We will send you a code to set a new password with.');?></p>
				<div class="alert alert-danger cb-login-recover-error" role="alert" hidden></div>
				<div class="cb-login-field">
					<label class="form-label" for="<?php echo $idPrefix;?>recover_email"><?php echo KText::_('Email address');?></label>
					<input class="form-control" id="<?php echo $idPrefix;?>recover_email" type="email" name="recover_email" autocomplete="username" inputmode="email" required />
				</div>
				<button type="submit" class="btn btn-primary cb-login-submit">
					<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
					<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_RECOVER_SEND', 'Send the code');?></span>
				</button>
			</form>

			<form class="cb-login-recover-change" method="post" novalidate hidden>
				<p class="cb-login-lead"><?php echo KText::_('We have sent a verification code to your email address. Please enter the code and pick a new password.');?></p>
				<div class="alert alert-danger cb-login-recover-error" role="alert" hidden></div>
				<div class="cb-login-field">
					<label class="form-label" for="<?php echo $idPrefix;?>verification_code"><?php echo KText::_('Verification code');?></label>
					<input class="form-control" id="<?php echo $idPrefix;?>verification_code" type="text" name="verification_code" autocomplete="one-time-code" required />
				</div>
				<div class="cb-login-field">
					<label class="form-label" for="<?php echo $idPrefix;?>new_password"><?php echo KText::_('LOGIN_NEW_PASSWORD', 'New password');?></label>
					<input class="form-control" id="<?php echo $idPrefix;?>new_password" type="password" name="new_password" autocomplete="new-password" aria-describedby="<?php echo $idPrefix;?>new_password_hint" required />
					<p class="cb-hint" id="<?php echo $idPrefix;?>new_password_hint"><?php echo hsc(ConfigboxPasswordRules::getHint());?></p>
				</div>
				<button type="submit" class="btn btn-primary cb-login-submit">
					<span class="spinner-border spinner-border-sm cb-login-spinner" aria-hidden="true" hidden></span>
					<span class="cb-login-submit-label"><?php echo KText::_('LOGIN_RECOVER_CHANGE', 'Save and sign in');?></span>
				</button>
			</form>

			<button type="button" class="btn btn-link cb-login-back"><?php echo KText::_('LOGIN_BACK_TO_SIGN_IN', 'Back to sign in');?></button>

		</div>

		<?php if ($this->registerLinks) { ?>
			<div class="cb-login-register">
				<p class="cb-login-register-title"><span><?php echo KText::_('LOGIN_NO_ACCOUNT', 'New here?');?></span></p>
				<nav class="cb-login-links" aria-label="<?php echo hsc(KText::_('LOGIN_REGISTER_LABEL', 'Get an account'));?>">
					<?php foreach ($this->registerLinks as $link) { ?>
						<a class="cb-login-link cb-login-link--<?php echo hsc($link['key']);?>" href="<?php echo hsc($link['url']);?>">
							<span class="cb-login-link-text">
								<span class="cb-login-link-title"><?php echo hsc($link['title']);?></span>
								<span class="cb-login-link-hint"><?php echo hsc($link['text']);?></span>
							</span>
							<span class="cb-login-link-arrow" aria-hidden="true">&rarr;</span>
						</a>
					<?php } ?>
				</nav>
			</div>
		<?php } ?>

	</div>

<?php } ?>

</div>
