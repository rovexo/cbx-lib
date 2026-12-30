<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAccountsecurity
 *
 * The content of "Account security" - on the page of its own and in the areas' tab alike. Driven by
 * assets/javascript/accountSecurity.js (configbox/accountSecurity), which sends to the tasks of
 * ConfigboxControllerAccountsecurity and reloads the page after a change. Secrets (the app's key,
 * backup codes) are only ever in the answers of those tasks, never in this page.
 */
$hasApp = (count($this->apps) > 0);
$isProtected = ($hasApp || count($this->passkeys) > 0 || count($this->otherFactors) > 0);
$lastUsed = function($factor) {
	return ($factor['lastUsedAt'] !== '') ? ConfigboxAccountSecurity::formatDate($factor['lastUsedAt']) : KText::_('ACCOUNT_SECURITY_NEVER_USED', 'Not used yet');
};
?>
<?php // Embedded in an area, the content brings its own scripts (KenedoView::getEmbeddedViewAttributes()). ?>
<div class="cb-account-security<?php echo $this->embedded ? ' kenedo-embedded-view' : '';?>"<?php echo $this->embedded ? ' '.$this->getEmbeddedViewAttributes() : '';?>
	data-token="<?php echo hsc($this->formToken);?>"
	data-return="<?php echo hsc($this->returnEncoded);?>"
	data-msg-confirm-remove="<?php echo hsc(KText::_('ACCOUNT_SECURITY_CONFIRM_REMOVE', 'Remove this? You can no longer use it to sign in.'));?>"
	data-msg-confirm-codes="<?php echo hsc(KText::_('ACCOUNT_SECURITY_CONFIRM_NEW_CODES', 'Make new backup codes? Your current backup codes stop working.'));?>"
	data-msg-passkey-cancelled="<?php echo hsc(KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.'));?>"
	data-msg-passkey-unsupported="<?php echo hsc(KText::_('ACCOUNT_SECURITY_PASSKEY_UNSUPPORTED', 'This browser cannot make passkeys. Try another browser or your phone.'));?>"
	data-msg-rename="<?php echo hsc(KText::_('ACCOUNT_SECURITY_RENAME_PROMPT', 'New name for this passkey'));?>">

	<?php if ($this->showPrompt) { ?>
		<section class="cb-card c2p-card c2p-status cb-account-security-prompt cb-account-security-prompt--<?php echo hsc($this->promptMode);?>" id="account-security-prompt">
			<h2><?php echo KText::_('ACCOUNT_SECURITY_PROMPT_TITLE', 'Protect your account');?></h2>
			<?php if ($this->promptMode === ConfigboxAccountSecurity::POLICY_REQUIRED) { ?>
				<p><?php echo KText::_('ACCOUNT_SECURITY_PROMPT_REQUIRED_TEXT', 'For accounts like yours we ask for a second step when signing in. Please set up an authenticator app or a passkey below - then you can continue.');?></p>
			<?php } elseif ($this->setupRequested) { ?>
				<p><?php echo KText::_('ACCOUNT_SECURITY_PROMPT_AFTER_RESET_TEXT', 'Our staff reset the second step of your account. Please set it up again so that nobody else can sign in with just your password.');?></p>
			<?php } else { ?>
				<p><?php echo KText::_('ACCOUNT_SECURITY_PROMPT_SAFER', 'Make your sign-in safer: add a passkey, or a code from an authenticator app on your phone.');?></p>
			<?php } ?>
			<?php if ($this->promptMode !== ConfigboxAccountSecurity::POLICY_REQUIRED) { ?>
				<div class="c2p-actions">
					<button type="button" class="cb-btn cb-btn-outline cb-account-security-dismiss" data-busy-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));?>">
						<span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
						<span class="cb-busy-label"><?php echo KText::_('ACCOUNT_SECURITY_NOT_NOW', 'Not now');?></span>
					</button>
				</div>
			<?php } ?>
		</section>
	<?php } elseif ($this->usedBackupCode) { ?>
		<?php $this->renderView('backupused'); ?>
	<?php } elseif (KRequest::getInt('prompt') === 1 && $isProtected) { ?>
		<section class="cb-card c2p-card c2p-status cb-account-security-done" id="account-security-prompt">
			<h2><?php echo KText::_('ACCOUNT_SECURITY_DONE_TITLE', 'Your account is protected');?></h2>
			<p><?php echo $this->asksSecondStep ? KText::_('ACCOUNT_SECURITY_DONE_TEXT', 'From now on you confirm each sign-in with a second step.') : KText::_('ACCOUNT_SECURITY_DONE_PASSKEY_TEXT', 'From now on you can sign in with your passkey.');?></p>
			<div class="c2p-actions">
				<a class="cb-btn cb-btn-primary cb-account-security-continue" href="<?php echo hsc($this->urlContinue);?>"><?php echo KText::_('ACCOUNT_SECURITY_CONTINUE', 'Continue');?></a>
			</div>
		</section>
	<?php } ?>

	<div class="cb-notice cb-account-security-feedback" role="status" hidden></div>
	<div class="cb-notice cb-notice-danger cb-account-security-error" role="alert" hidden></div>

	<?php // ------------------------------------------------------------------------------ overview ?>
	<?php // Without an authenticator app or passkeys on this platform: password and "Your data" only ?>
	<?php if ($this->securityAvailable) { ?>
	<section class="cb-card c2p-card cb-account-security-overview">
		<div class="cb-account-security-state">
			<?php if ($isProtected && !$this->asksSecondStep) { ?>
				<span class="cb-badge cb-badge-strong c2p-badge cb-account-security-badge"><?php echo KText::_('ACCOUNT_SECURITY_STATE_PASSKEY', 'Passkey on');?></span>
				<p><?php echo KText::_('ACCOUNT_SECURITY_STATE_PASSKEY_TEXT', 'You can sign in with your passkey. Your password still works on its own too. With an authenticator app, it also asks for a code.');?></p>
			<?php } elseif ($isProtected) { ?>
				<span class="cb-badge cb-badge-strong c2p-badge cb-account-security-badge"><?php echo KText::_('ACCOUNT_SECURITY_STATE_ON', 'Second step on');?></span>
				<p><?php echo KText::_('ACCOUNT_SECURITY_STATE_ON_TEXT', 'Signing in needs your password and a second step: a code from your authenticator app, a backup code or a passkey.');?></p>
			<?php } else { ?>
				<span class="cb-badge cb-badge-quiet c2p-badge cb-account-security-badge cb-account-security-badge--off"><?php echo KText::_('ACCOUNT_SECURITY_STATE_OFF', 'Password only');?></span>
				<p><?php echo KText::_('ACCOUNT_SECURITY_STATE_OFF_TEXT', 'You sign in with your e-mail address and password. Add an authenticator app or a passkey to protect your account better.');?></p>
			<?php } ?>
		</div>
	</section>
	<?php } ?>

	<?php // ---------------------------------------------------------------------- authenticator app ?>
	<?php if ($this->supportsSecondFactor) { ?>
		<section class="cb-card c2p-card cb-account-security-apps" id="account-security-apps">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('ACCOUNT_SECURITY_APP_TITLE', 'Authenticator app');?></h2>
			</div>
			<p class="c2p-muted"><?php echo KText::_('ACCOUNT_SECURITY_APP_TEXT', 'An app on your phone - for example Google Authenticator, Microsoft Authenticator or 1Password - shows a new six-digit code every 30 seconds. You enter it after your password.');?></p>

			<?php if ($this->apps) { ?>
				<ul class="cb-account-security-list">
					<?php foreach ($this->apps as $app) { ?>
						<li class="cb-account-security-item cb-account-security-app" data-factor-id="<?php echo hsc($app['id']);?>">
							<div class="cb-account-security-item-text">
								<strong><?php echo hsc($app['title']);?></strong>
								<span class="c2p-muted">
									<?php if ($app['createdAt'] !== '') { ?><?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_ADDED_ON', 'Added %s'), ConfigboxAccountSecurity::formatDate($app['createdAt'])));?> &middot; <?php } ?>
									<?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_LAST_USED', 'Last used: %s'), $lastUsed($app)));?>
								</span>
							</div>
							<button type="button" class="cb-btn cb-btn-sm cb-btn-outline cb-btn-danger cb-account-security-remove"><?php echo KText::_('ACCOUNT_SECURITY_REMOVE', 'Remove');?></button>
						</li>
					<?php } ?>
				</ul>
			<?php } ?>

			<div class="c2p-actions cb-account-security-app-start-row">
				<button type="button" class="cb-btn <?php echo $hasApp ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-account-security-app-start" data-busy-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));?>">
					<span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
					<span class="cb-busy-label"><?php echo $hasApp ? KText::_('ACCOUNT_SECURITY_APP_ADD_ANOTHER', 'Add another app') : KText::_('ACCOUNT_SECURITY_APP_SET_UP', 'Set up an authenticator app');?></span>
				</button>
			</div>

			<form class="cb-account-security-app-setup" method="post" novalidate hidden>
				<ol class="cb-account-security-steps">
					<li>
						<p><?php echo KText::_('ACCOUNT_SECURITY_APP_STEP_SCAN', 'Open your authenticator app, add an account and scan this code with it.');?></p>
						<div class="cb-account-security-qr" aria-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_APP_QR_LABEL', 'QR code for your authenticator app'));?>" role="img"></div>
						<p class="c2p-muted cb-account-security-secret-row"><?php echo KText::_('ACCOUNT_SECURITY_APP_STEP_TYPE', 'Cannot scan? Type in this key instead:');?> <code class="cb-account-security-secret"></code></p>
					</li>
					<li>
						<label class="cb-label" for="cb-account-security-app-code"><?php echo KText::_('ACCOUNT_SECURITY_APP_STEP_CODE', 'Enter the six-digit code the app shows now');?></label>
						<input class="cb-field cb-account-security-code" id="cb-account-security-app-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required />
					</li>
					<li>
						<label class="cb-label" for="cb-account-security-app-title"><?php echo KText::_('ACCOUNT_SECURITY_APP_STEP_NAME', 'Name it, so you recognise it later (optional)');?></label>
						<input class="cb-field" id="cb-account-security-app-title" type="text" name="title" maxlength="100" placeholder="<?php echo hsc(KText::_('ACCOUNT_SECURITY_APP_NAME_HINT', 'e.g. My phone'));?>" />
					</li>
				</ol>
				<div class="c2p-actions">
					<button type="submit" class="cb-btn cb-btn-primary cb-account-security-app-confirm" data-busy-label="<?php echo hsc(KText::_('LOGIN_SECOND_STEP_CHECKING', 'Checking...'));?>">
						<span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
						<span class="cb-busy-label"><?php echo KText::_('ACCOUNT_SECURITY_APP_CONFIRM', 'Turn on');?></span>
					</button>
					<button type="button" class="cb-btn cb-btn-outline cb-account-security-app-cancel"><?php echo KText::_('ACCOUNT_SECURITY_CANCEL', 'Cancel');?></button>
				</div>
			</form>
		</section>

		<?php // ------------------------------------------------------------------------ backup codes ?>
		<section class="cb-card c2p-card cb-account-security-backup" id="account-security-backup">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('ACCOUNT_SECURITY_BACKUP_TITLE', 'Backup codes');?></h2>
			</div>
			<p class="c2p-muted"><?php echo KText::_('ACCOUNT_SECURITY_BACKUP_USE', 'For when your phone or your passkey is not at hand: each backup code works once, after your password. Keep them somewhere safe - printed, or in your password manager.');?></p>

			<?php if ($this->backupCodes && $isProtected && (int) $this->backupCodes['remaining'] <= 3) { ?>
				<div class="cb-notice cb-account-security-backup-few"><?php echo hsc(KText::_('ACCOUNT_SECURITY_BACKUP_FEW', 'Few backup codes are left. Make new ones now, before you need them.'));?></div>
			<?php } ?>
			<?php if ($this->backupCodes && $isProtected) { ?>
				<p class="cb-account-security-backup-count"><?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_BACKUP_LEFT', '%d of 10 codes left'), (int) $this->backupCodes['remaining']));?><?php if ($this->backupCodes['lastUsedAt'] !== '') { ?> <span class="c2p-muted">&middot; <?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_LAST_USED', 'Last used: %s'), $lastUsed($this->backupCodes)));?></span><?php } ?></p>
			<?php } ?>

			<div class="cb-account-security-codes" hidden>
				<p class="cb-account-security-codes-lead"><strong><?php echo KText::_('ACCOUNT_SECURITY_CODES_SHOWN_ONCE', 'Save these codes now - we show them only this once.');?></strong></p>
				<ol class="cb-account-security-codes-list"></ol>
				<div class="c2p-actions">
					<button type="button" class="cb-btn cb-btn-outline cb-account-security-codes-copy" data-done-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_CODES_COPIED', 'Copied'));?>"><?php echo KText::_('ACCOUNT_SECURITY_CODES_COPY', 'Copy codes');?></button>
					<button type="button" class="cb-btn cb-btn-primary cb-account-security-codes-done"><?php echo KText::_('ACCOUNT_SECURITY_CODES_SAVED', 'I have saved them');?></button>
				</div>
			</div>

			<?php if ($isProtected) { ?>
				<div class="c2p-actions cb-account-security-codes-new-row">
					<button type="button" class="cb-btn cb-btn-outline cb-account-security-codes-new" data-busy-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));?>">
						<span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
						<span class="cb-busy-label"><?php echo KText::_('ACCOUNT_SECURITY_BACKUP_NEW', 'Make new backup codes');?></span>
					</button>
				</div>
			<?php } else { ?>
				<p class="c2p-muted cb-account-security-backup-needs-app"><?php echo KText::_('ACCOUNT_SECURITY_BACKUP_NEEDS_ONE', 'Backup codes come with an authenticator app or a passkey. Please set one up first.');?></p>
			<?php } ?>
		</section>
	<?php } ?>

	<?php // ------------------------------------------------------------------------------- passkeys ?>
	<?php if ($this->supportsPasskeys) { ?>
		<section class="cb-card c2p-card cb-account-security-passkeys" id="account-security-passkeys">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('ACCOUNT_SECURITY_PASSKEYS_TITLE', 'Passkeys');?></h2>
			</div>
			<p class="c2p-muted"><?php echo KText::_('ACCOUNT_SECURITY_PASSKEYS_TEXT', 'A passkey lets you sign in with your fingerprint, your face or your device PIN instead of your password. It is kept on your device or in your password manager and works only on this shop.');?></p>

			<?php if ($this->passkeys) { ?>
				<ul class="cb-account-security-list">
					<?php foreach ($this->passkeys as $passkey) { ?>
						<li class="cb-account-security-item cb-account-security-passkey" data-factor-id="<?php echo hsc($passkey['id']);?>" data-title="<?php echo hsc($passkey['title']);?>">
							<div class="cb-account-security-item-text">
								<strong class="cb-account-security-item-title"><?php echo hsc($passkey['title']);?></strong>
								<span class="c2p-muted">
									<?php if ($passkey['createdAt'] !== '') { ?><?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_ADDED_ON', 'Added %s'), ConfigboxAccountSecurity::formatDate($passkey['createdAt'])));?> &middot; <?php } ?>
									<?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_LAST_USED', 'Last used: %s'), $lastUsed($passkey)));?>
								</span>
							</div>
							<div class="cb-account-security-item-actions">
								<button type="button" class="cb-btn cb-btn-sm cb-btn-outline cb-account-security-rename"><?php echo KText::_('ACCOUNT_SECURITY_RENAME', 'Rename');?></button>
								<button type="button" class="cb-btn cb-btn-sm cb-btn-outline cb-btn-danger cb-account-security-remove"><?php echo KText::_('ACCOUNT_SECURITY_REMOVE', 'Remove');?></button>
							</div>
						</li>
					<?php } ?>
				</ul>
			<?php } ?>

			<?php // Only the browser's passkey dialog can do this: the button is locked until configbox/accountSecurity is ready. ?>
			<form class="cb-account-security-passkey-add" method="post" novalidate>
				<label class="cb-label" for="cb-account-security-passkey-title"><?php echo KText::_('ACCOUNT_SECURITY_PASSKEY_NAME', 'Name of the new passkey (optional)');?></label>
				<div class="cb-account-security-inline">
					<input class="cb-field" id="cb-account-security-passkey-title" type="text" name="title" maxlength="100" placeholder="<?php echo hsc(KText::_('ACCOUNT_SECURITY_PASSKEY_NAME_HINT', 'e.g. Laptop, iPhone'));?>" />
					<button type="submit" class="cb-btn cb-btn-primary cb-account-security-passkey-start" disabled data-busy-label="<?php echo hsc(KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...'));?>">
						<span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
						<span class="cb-busy-label"><?php echo KText::_('ACCOUNT_SECURITY_PASSKEY_ADD', 'Add a passkey');?></span>
					</button>
				</div>
			</form>
		</section>
	<?php } ?>

	<?php if ($this->otherFactors) { ?>
		<section class="cb-card c2p-card cb-account-security-other">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('ACCOUNT_SECURITY_OTHER_TITLE', 'Other sign-in checks');?></h2>
			</div>
			<p class="c2p-muted"><?php echo KText::_('ACCOUNT_SECURITY_OTHER_TEXT', 'You set these up on the website\'s own account page. They are asked for there when you sign in.');?></p>
			<ul class="cb-account-security-list">
				<?php foreach ($this->otherFactors as $factor) { ?>
					<li class="cb-account-security-item"><div class="cb-account-security-item-text"><strong><?php echo hsc($factor['title']);?></strong><span class="c2p-muted"><?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_LAST_USED', 'Last used: %s'), $lastUsed($factor)));?></span></div></li>
				<?php } ?>
			</ul>
		</section>
	<?php } ?>

	<?php // ------------------------------------------------------------------------------- password ?>
	<section class="cb-card c2p-card cb-account-security-password" id="account-security-password">
		<div class="c2p-card-head">
			<h2><?php echo KText::_('ACCOUNT_SECURITY_PASSWORD_TITLE', 'Password');?></h2>
		</div>
		<?php // An account made with an order or a quote request has no password yet: no current one to ask for ?>
		<?php if (ConfigboxGuestAccount::needsPassword()) { ?>
			<?php echo ConfigboxViewCommerce2Passwordnotice::getNoticeHtml();?>
		<?php } else { ?>
		<form class="cb-account-security-password-form" method="post" action="<?php echo hsc($this->urlChangePassword);?>" novalidate>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<div class="cb-account-security-fields">
				<div>
					<label class="cb-label" for="cb-account-security-current"><?php echo KText::_('ACCOUNT_SECURITY_PASSWORD_CURRENT', 'Current password');?></label>
					<input class="cb-field" id="cb-account-security-current" type="password" name="current_password" autocomplete="current-password" required />
				</div>
				<div>
					<label class="cb-label" for="cb-account-security-new"><?php echo KText::_('LOGIN_NEW_PASSWORD', 'New password');?></label>
					<input class="cb-field" id="cb-account-security-new" type="password" name="new_password" autocomplete="new-password" aria-describedby="cb-account-security-new-hint" required />
					<p class="cb-hint" id="cb-account-security-new-hint"><?php echo hsc(ConfigboxPasswordRules::getHint());?></p>
				</div>
			</div>
			<div class="c2p-actions">
				<button type="submit" class="cb-btn cb-btn-outline cb-account-security-password-save" data-busy-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));?>">
					<span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
					<span class="cb-busy-label"><?php echo KText::_('ACCOUNT_SECURITY_PASSWORD_CHANGE', 'Change password');?></span>
				</button>
			</div>
		</form>
		<?php } ?>
	</section>

	<?php // ------------------------------------------------------------------------------- your data (GDPR) ?>
	<?php $this->renderView('yourdata'); ?>

	<?php if ($this->securityAvailable) { ?>
	<p class="c2p-muted cb-account-security-lost"><?php echo KText::_('ACCOUNT_SECURITY_LOST_HELP', 'If you ever lose your device and your backup codes: sign in with your password and choose "I have none of these any more". The store then helps you.');?></p>
	<?php } ?>

</div>
