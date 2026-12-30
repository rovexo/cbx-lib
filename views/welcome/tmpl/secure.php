<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A passkey, the authenticator app, or both. The hooks (.cb-account-security-…) are those of configbox/accountSecurity.
 *
 * @var $this \Rovexo\CbxCore\Customer\Views\WelcomeView
 */
$busy = hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));
$isDone = $this->isOn !== array();
?>
<div class="cb-account-security cb-welcome-secure-ways"
	data-token="<?php echo hsc($this->formToken);?>"
	data-return="<?php echo hsc(strtr(base64_encode($this->getReadyUrl()), '+/=', '-_,'));?>"
	data-msg-passkey-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>"
	data-msg-passkey-unsupported="<?php echo hsc(KText::_('ACCOUNT_SECURITY_PASSKEY_UNSUPPORTED', 'This browser cannot make passkeys. Try another browser or your phone.'));?>">

	<p><?php echo hsc(sprintf($isDone
		? KText::_('WELCOME_SECURE_DONE', 'That is set up. With both, you still get in if you lose one device.')
		: ($this->isRequired ? KText::_('WELCOME_SECURE_REQUIRED', '%s requires one of these. Choose what suits you. With both, you still get in if you lose one device.') : KText::_('WELCOME_SECURE_RECOMMENDED', '%s recommends one of these. You can set up both, now or later.')), $this->storeName));?></p>
	<div class="cb-notice cb-account-security-feedback" role="status" hidden></div>
	<div class="cb-notice cb-notice-danger cb-account-security-error" role="alert" hidden></div>

	<?php if ($this->hasPasskeys) { ?>
		<div class="cb-welcome-way">
			<div>
				<h2><?php echo hsc(KText::_('WELCOME_PASSKEY', 'Passkey'));?></h2>
				<p class="c2p-muted"><?php echo hsc(KText::_('WELCOME_PASSKEY_TEXT', 'Sign in with your fingerprint, your face or the PIN of your device. No password to type. You also get backup codes.'));?></p>
			</div>
			<?php if (in_array('passkey', $this->isOn, true)) { ?>
				<span class="cb-badge cb-badge-strong"><?php echo hsc(KText::_('WELCOME_IS_ON', 'Set up'));?></span>
			<?php } else { ?>
				<form class="cb-account-security-passkey-add" method="post" novalidate>
					<input type="hidden" name="title" value="" />
					<button type="submit" class="cb-btn <?php echo $isDone ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-account-security-passkey-start" disabled data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>"><span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span><span class="cb-busy-label"><?php echo hsc(KText::_('WELCOME_PASSKEY_MAKE', 'Make a passkey'));?></span></button>
				</form>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->hasApp) { ?>
		<div class="cb-welcome-way">
			<div>
				<h2><?php echo hsc(KText::_('WELCOME_APP', 'Authenticator app'));?></h2>
				<p class="c2p-muted"><?php echo hsc(KText::_('WELCOME_APP_TEXT', 'After the password you enter a 6-digit code from an app on your phone. You also get backup codes.'));?></p>
			</div>
			<?php if (in_array('authenticator', $this->isOn, true)) { ?>
				<span class="cb-badge cb-badge-strong"><?php echo hsc(KText::_('WELCOME_IS_ON', 'Set up'));?></span>
			<?php } else { ?>
				<div class="cb-account-security-app-start-row"><button type="button" class="cb-btn <?php echo ($this->hasPasskeys || $isDone) ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-account-security-app-start" data-busy-label="<?php echo $busy;?>"><span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span><span class="cb-busy-label"><?php echo hsc(KText::_('WELCOME_APP_SET_UP', 'Set up the app'));?></span></button></div>
			<?php } ?>
		</div>
		<form class="cb-account-security-app-setup" method="post" novalidate hidden>
			<ol class="cb-account-security-steps">
				<li><p><?php echo hsc(KText::_('WELCOME_APP_SCAN', 'Open the app on your phone and scan this code.'));?></p>
					<div class="cb-account-security-qr" aria-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_APP_QR_LABEL', 'QR code for your authenticator app'));?>" role="img"></div>
					<p class="c2p-muted cb-account-security-secret-row"><?php echo hsc(KText::_('WELCOME_APP_TYPE', 'Cannot scan? Enter this key in the app:'));?> <code class="cb-account-security-secret"></code></p></li>
				<li><label class="cb-label" for="cb-welcome-code"><?php echo hsc(KText::_('WELCOME_APP_CODE', 'Enter the 6-digit code the app shows'));?></label><input class="cb-field cb-account-security-code" id="cb-welcome-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required /><input type="hidden" name="title" value="" /></li>
			</ol>
			<div class="c2p-actions">
				<button type="submit" class="cb-btn cb-btn-primary cb-account-security-app-confirm" data-busy-label="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CHECKING', 'Checking...'));?>"><span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span><span class="cb-busy-label"><?php echo hsc(KText::_('WELCOME_APP_CONFIRM', 'Confirm'));?></span></button>
				<button type="button" class="cb-btn cb-btn-outline cb-account-security-app-cancel"><?php echo hsc(KText::_('ACCOUNT_SECURITY_CANCEL', 'Cancel'));?></button>
			</div>
		</form>
	<?php } ?>

	<div class="cb-account-security-codes" hidden>
		<h2><?php echo hsc(KText::_('WELCOME_CODES', 'Your backup codes'));?></h2>
		<p><?php echo hsc(KText::_('WELCOME_CODES_TEXT', 'Each code works once, for when you do not have your phone or your passkey. Keep them somewhere safe. They are not shown again.'));?></p>
		<ol class="cb-account-security-codes-list"></ol>
		<div class="c2p-actions">
			<button type="button" class="cb-btn cb-btn-outline cb-account-security-codes-copy" data-done-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_CODES_COPIED', 'Copied'));?>"><?php echo hsc(KText::_('ACCOUNT_SECURITY_CODES_COPY', 'Copy codes'));?></button>
			<button type="button" class="cb-btn cb-btn-outline cb-account-security-codes-print"><?php echo hsc(KText::_('ACCOUNT_SECURITY_CODES_PRINT', 'Print'));?></button>
			<button type="button" class="cb-btn cb-btn-primary cb-account-security-codes-done"><?php echo hsc(KText::_('ACCOUNT_SECURITY_CODES_SAVED', 'I have saved them'));?></button>
		</div>
	</div>

	<div class="cb-welcome-next">
		<?php if ($isDone) { ?>
			<a class="cb-btn cb-btn-primary" href="<?php echo hsc($this->getReadyUrl());?>"><?php echo hsc(KText::_('ACCOUNT_SECURITY_CONTINUE', 'Continue'));?></a>
		<?php } elseif ($this->isRequired) { ?>
			<p class="c2p-muted"><?php echo hsc(KText::_('WELCOME_SECURE_REQUIRED_NOTE', 'Your password alone will not be enough to sign in. Close this page and you are asked again at your next sign-in.'));?></p>
		<?php } else { ?>
			<button type="button" class="cb-btn cb-btn-outline cb-account-security-dismiss" data-busy-label="<?php echo $busy;?>"><span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span><span class="cb-busy-label"><?php echo hsc(KText::_('ACCOUNT_SECURITY_NOT_NOW', 'Not now'));?></span></button>
		<?php } ?>
	</div>
</div>
