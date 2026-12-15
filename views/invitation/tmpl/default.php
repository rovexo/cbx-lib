<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewInvitation */

$failedKeys = array_keys($this->errors);
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->state === 'welcome') { ?>

		<header class="c2p-hero cb-invitation-head">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede cb-invitation-purpose"><?php echo hsc($this->purpose);?></p>
			</div>
		</header>

		<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-card c2p-form cb-invitation-form"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>
		      data-email="<?php echo hsc($this->invitation->email);?>"
		      data-rules="<?php echo hsc(json_encode($this->rules, JSON_UNESCAPED_UNICODE));?>"
		      data-common="<?php echo hsc(json_encode(ConfigboxPasswordRules::COMMON));?>"
		      data-max-length="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<?php if ($this->failure !== '') { ?>
				<div class="c2p-form-errors cb-invitation-failure" role="alert"><?php echo hsc($this->failure);?></div>
			<?php } ?>

			<dl class="cb-invitation-facts">
				<div>
					<dt><?php echo KText::_('INVITATION_PAGE_FACT_NAME', 'Name');?></dt>
					<dd class="cb-invitation-name"><?php echo hsc(trim($this->invitation->first_name.' '.$this->invitation->last_name));?></dd>
				</div>
				<div>
					<dt><?php echo KText::_('INVITATION_PAGE_FACT_EMAIL', 'You sign in with');?></dt>
					<dd class="cb-invitation-email"><?php echo hsc($this->invitation->email);?></dd>
				</div>
				<?php if (!empty($this->invitation->company_name)) { ?>
					<div>
						<dt><?php echo KText::_('INVITATION_PAGE_FACT_COMPANY', 'Company');?></dt>
						<dd class="cb-invitation-company"><?php echo hsc($this->invitation->company_name);?></dd>
					</div>
				<?php } ?>
			</dl>

			<?php if ($this->hostSetsPassword) { ?>

				<p class="cb-invitation-host-note"><?php echo KText::_('INVITATION_PAGE_HOST_NOTE', 'Confirm, and we set up your account. You then get a second e-mail with a link to choose your password.');?></p>

				<div class="c2p-form-actions">
					<button type="submit" class="btn btn-primary cb-invitation-submit">
						<span class="cb-invitation-spinner" aria-hidden="true" hidden></span>
						<span class="cb-invitation-submit-idle"><?php echo KText::_('INVITATION_PAGE_CONFIRM', 'Set up my account');?></span>
						<span class="cb-invitation-submit-busy" hidden><?php echo KText::_('INVITATION_PAGE_BUSY', 'Setting up your account…');?></span>
					</button>
				</div>

			<?php } else { ?>

				<h2><?php echo KText::_('INVITATION_PAGE_CHOOSE', 'Choose your password');?></h2>

				<?php // The username field tells password managers which account the new password belongs to. ?>
				<input type="email" name="username" value="<?php echo hsc($this->invitation->email);?>" autocomplete="username" readonly="readonly" class="cb-invitation-username" tabindex="-1" aria-hidden="true" />

				<div class="c2p-grid">
					<div class="c2p-field c2p-col-6 is-required<?php echo ($this->errors && array_diff($failedKeys, array('repeat'))) ? ' is-invalid' : '';?>">
						<label for="cb-invitation-password"><?php echo KText::_('INVITATION_PAGE_PASSWORD', 'Password');?></label>
						<input type="password" id="cb-invitation-password" name="password" autocomplete="new-password" required="required" maxlength="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>" aria-describedby="cb-invitation-rules" />
					</div>
					<div class="c2p-field c2p-col-6 is-required<?php echo isset($this->errors['repeat']) ? ' is-invalid' : '';?>">
						<label for="cb-invitation-password2"><?php echo KText::_('INVITATION_PAGE_PASSWORD_AGAIN', 'The same password again');?></label>
						<input type="password" id="cb-invitation-password2" name="password2" data-repeats="password" autocomplete="new-password" required="required" maxlength="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>" aria-describedby="cb-invitation-repeat" />
					</div>
					<?php // The time zone the account sees times in - preselected from the browser ?>
					<div class="c2p-field c2p-col-12 c2p-field-timezone">
						<label for="cb-invitation-timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
						<?php echo ConfigboxTimeZoneHelper::getAccountSelectHtml('', 'timezone', 'cb-invitation-timezone', 'chosen-dropdown'); ?>
					</div>
				</div>

				<label class="cb-invitation-show">
					<input type="checkbox" class="cb-invitation-show-toggle" />
					<?php echo KText::_('INVITATION_PAGE_SHOW', 'Show what I type');?>
				</label>

				<?php // Server-rendered state: after a refused try the failed rules are marked; the script takes over while typing. ?>
				<ul class="cb-invitation-rules" id="cb-invitation-rules" aria-live="polite">
					<?php foreach ($this->rules as $rule) {
						$state = $this->errors ? (in_array($rule['key'], $failedKeys, true) ? 'failed' : 'met') : 'open'; ?>
						<li class="cb-invitation-rule" data-rule="<?php echo hsc($rule['key']);?>" data-state="<?php echo $state;?>">
							<span class="cb-invitation-rule-mark" aria-hidden="true"></span>
							<span class="cb-invitation-rule-text"><?php echo hsc($rule['text']);?></span>
						</li>
					<?php } ?>
					<li class="cb-invitation-rule cb-invitation-rule-repeat" id="cb-invitation-repeat" data-rule="repeat" data-state="<?php echo isset($this->errors['repeat']) ? 'failed' : 'open';?>">
						<span class="cb-invitation-rule-mark" aria-hidden="true"></span>
						<span class="cb-invitation-rule-text"><?php echo KText::_('INVITATION_PAGE_RULE_REPEAT', 'Both fields hold the same password');?></span>
					</li>
				</ul>

				<?php foreach (array('too_long', 'host') as $extra) {
					if (isset($this->errors[$extra])) { ?>
						<div class="c2p-form-errors cb-invitation-error-<?php echo $extra;?>" role="alert"><?php echo hsc($this->errors[$extra]);?></div>
					<?php }
				} ?>

				<div class="c2p-form-actions">
					<button type="submit" class="btn btn-primary cb-invitation-submit">
						<span class="cb-invitation-spinner" aria-hidden="true" hidden></span>
						<span class="cb-invitation-submit-idle"><?php echo KText::_('INVITATION_PAGE_SUBMIT', 'Set password and sign in');?></span>
						<span class="cb-invitation-submit-busy" hidden><?php echo KText::_('INVITATION_PAGE_BUSY', 'Setting up your account…');?></span>
					</button>
				</div>

			<?php } ?>

		</form>

	<?php } elseif ($this->state === 'join') { ?>

		<header class="c2p-hero cb-invitation-head">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede cb-invitation-purpose"><?php echo hsc($this->purpose);?></p>
			</div>
		</header>

		<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-card c2p-form cb-invitation-form cb-invitation-join-form">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<?php if ($this->failure !== '') { ?>
				<div class="c2p-form-errors cb-invitation-failure" role="alert"><?php echo hsc($this->failure);?></div>
			<?php } ?>

			<dl class="cb-invitation-facts">
				<div>
					<dt><?php echo KText::_('INVITATION_PAGE_FACT_EMAIL', 'You sign in with');?></dt>
					<dd class="cb-invitation-email"><?php echo hsc($this->invitation->email);?></dd>
				</div>
				<?php if (!empty($this->invitation->company_name)) { ?>
					<div>
						<dt><?php echo KText::_('INVITATION_PAGE_FACT_COMPANY', 'Company');?></dt>
						<dd class="cb-invitation-company"><?php echo hsc($this->invitation->company_name);?></dd>
					</div>
				<?php } ?>
			</dl>

			<?php if ($this->signedInAsInvitee) { ?>
				<p class="cb-invitation-join-note"><?php echo KText::_('INVITATION_JOIN_NOTE', 'You keep your account and your password. After joining, you find the customers, quotes and orders of the company in the partner area.');?></p>
				<div class="c2p-form-actions">
					<button type="submit" class="btn btn-primary cb-invitation-submit cb-invitation-join">
						<span class="cb-invitation-spinner" aria-hidden="true" hidden></span>
						<span class="cb-invitation-submit-idle"><?php echo KText::_('INVITATION_JOIN_BUTTON', 'Join the company');?></span>
						<span class="cb-invitation-submit-busy" hidden><?php echo KText::_('INVITATION_JOIN_BUSY', 'Joining…');?></span>
					</button>
				</div>
			<?php } else { ?>
				<p class="cb-invitation-join-note"><?php echo KText::_('INVITATION_JOIN_SIGN_IN_NOTE', 'You have an account in our shop with this address already. Sign in with it, and you come back here to accept.');?></p>
				<div class="c2p-form-actions">
					<a class="btn btn-primary cb-invitation-sign-in" href="<?php echo hsc($this->urlSignInHere);?>"><?php echo KText::_('INVITATION_DONE_LOGIN', 'Sign in');?></a>
				</div>
			<?php } ?>
		</form>

	<?php } elseif ($this->state === 'done') { ?>

		<header class="c2p-hero cb-invitation-head">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede cb-invitation-purpose"><?php echo hsc($this->purpose);?></p>
			</div>
		</header>

		<div class="c2p-card cb-invitation-done cb-invitation-done-<?php echo hsc($this->outcome);?>">
			<?php if ($this->outcome === 'host_mail') { ?>
				<h2><?php echo KText::_('INVITATION_DONE_HOST_TITLE', 'Your account is set up');?></h2>
				<p><?php echo sprintf(KText::_('INVITATION_DONE_HOST_TEXT', 'We sent a second e-mail to %s. It holds the link to choose your password - after that you can sign in.'), '<strong>'.hsc($this->invitation->email).'</strong>');?></p>
			<?php } elseif ($this->outcome === 'reset_needed') { ?>
				<h2><?php echo KText::_('INVITATION_DONE_HOST_TITLE', 'Your account is set up');?></h2>
				<p><?php echo KText::_('INVITATION_DONE_RESET_TEXT', 'One step is left: choose your password. Ask for the password link on the next page, with the e-mail address this invitation went to.');?></p>
				<?php if ($this->urlReset !== '') { ?>
					<a class="btn btn-primary cb-invitation-reset" href="<?php echo hsc($this->urlReset);?>"><?php echo KText::_('INVITATION_DONE_RESET_BUTTON', 'Choose my password');?></a>
				<?php } ?>
			<?php } else { ?>
				<h2><?php echo KText::_('INVITATION_DONE_EXISTING_TITLE', 'You are in');?></h2>
				<p><?php echo KText::_('INVITATION_DONE_EXISTING_TEXT', 'This e-mail address has an account here already, so nothing changed about your password. Sign in with the password you have.');?></p>
				<a class="btn btn-primary cb-invitation-login" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('INVITATION_DONE_LOGIN', 'Sign in');?></a>
			<?php } ?>
		</div>

	<?php } elseif ($this->state === 'busy') { ?>

		<div class="c2p-card c2p-status c2p-status-pending cb-invitation-busy">
			<h1 class="page-title"><?php echo KText::_('INVITATION_BUSY_TITLE', 'Please wait a moment');?></h1>
			<p><?php echo KText::_('INVITATION_BUSY_TEXT', 'This page was opened very often in a short time. Please wait a few minutes and open your invitation link again.');?></p>
		</div>

	<?php } else { ?>

		<div class="c2p-card c2p-status c2p-status-suspended cb-invitation-dead">
			<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p><?php echo KText::_('INVITATION_DEAD_TEXT', 'An invitation link works once and for a limited time. This one was used already, has expired, or was taken back.');?></p>
			<p><?php echo KText::_('INVITATION_DEAD_ASK', 'Please ask whoever invited you to send you a new invitation.');?>
				<?php if ($this->storeEmail !== '') { ?>
					<?php echo sprintf(KText::_('INVITATION_DEAD_CONTACT', 'You reach us at %s.'), '<a class="cb-invitation-contact" href="mailto:'.hsc($this->storeEmail).'">'.hsc($this->storeEmail).'</a>');?>
				<?php } ?>
			</p>
			<p class="c2p-muted"><?php echo KText::_('INVITATION_DEAD_SIGNED_UP', 'If you have set your password already, you can simply sign in.');?></p>
		</div>

	<?php } ?>

</div>
