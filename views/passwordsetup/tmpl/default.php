<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewPasswordsetup
 *
 * The form to choose the password of an account the shop made (the registration mail's link). Uses the
 * invitation page's classes, so its script ticks the rules off and its styles apply.
 */

$failedKeys = array_keys($this->errors);
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->state === 'form') { ?>

		<header class="c2p-hero cb-invitation-head">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede cb-password-setup-intro"><?php echo hsc(sprintf(KText::_('PASSWORD_SETUP_INTRO', 'Your customer account at %s is ready. Choose the password you sign in with.'), $this->storeName));?></p>
			</div>
		</header>

		<form method="post" action="<?php echo hsc($this->urlForm);?>" class="cb-card c2p-card c2p-form cb-invitation-form cb-password-setup-form"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>
		      data-email="<?php echo hsc($this->setup->email);?>"
		      data-rules="<?php echo hsc(json_encode($this->rules, JSON_UNESCAPED_UNICODE));?>"
		      data-common="<?php echo hsc(json_encode(ConfigboxPasswordRules::COMMON));?>"
		      data-max-length="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="token" value="<?php echo hsc($this->token);?>" />

			<?php if ($this->failure !== '') { ?>
				<div class="c2p-form-errors cb-invitation-failure" role="alert"><?php echo hsc($this->failure);?></div>
			<?php } ?>

			<dl class="cb-invitation-facts">
				<div>
					<dt><?php echo KText::_('INVITATION_PAGE_FACT_EMAIL', 'You sign in with');?></dt>
					<dd class="cb-invitation-email"><?php echo hsc($this->setup->email);?></dd>
				</div>
			</dl>

			<?php // The username field tells password managers which account the new password belongs to. ?>
			<input type="email" name="username" value="<?php echo hsc($this->setup->email);?>" autocomplete="username" readonly="readonly" class="cb-invitation-username" tabindex="-1" aria-hidden="true" />

			<div class="c2p-grid">
				<div class="c2p-field c2p-col-6 is-required<?php echo ($this->errors && array_diff($failedKeys, array('repeat'))) ? ' is-invalid' : '';?>">
					<label for="cb-invitation-password"><?php echo KText::_('INVITATION_PAGE_PASSWORD', 'Password');?></label>
					<input type="password" id="cb-invitation-password" name="password" autocomplete="new-password" required="required" maxlength="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>" aria-describedby="cb-invitation-rules" />
				</div>
				<div class="c2p-field c2p-col-6 is-required<?php echo isset($this->errors['repeat']) ? ' is-invalid' : '';?>">
					<label for="cb-invitation-password2"><?php echo KText::_('INVITATION_PAGE_PASSWORD_AGAIN', 'The same password again');?></label>
					<input type="password" id="cb-invitation-password2" name="password2" data-repeats="password" autocomplete="new-password" required="required" maxlength="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>" aria-describedby="cb-invitation-repeat" />
				</div>
			</div>

			<label class="cb-invitation-show">
				<input type="checkbox" class="cb-invitation-show-toggle" />
				<?php echo KText::_('INVITATION_PAGE_SHOW', 'Show what I type');?>
			</label>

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

			<?php if (isset($this->errors['too_long'])) { ?>
				<div class="c2p-form-errors cb-invitation-error-too_long" role="alert"><?php echo hsc($this->errors['too_long']);?></div>
			<?php } ?>

			<div class="c2p-form-actions">
				<button type="submit" class="cb-btn cb-btn-primary cb-invitation-submit cb-password-setup-submit">
					<span class="cb-btn-label-idle"><?php echo KText::_('PASSWORD_SETUP_SUBMIT', 'Save password and sign in');?></span>
					<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('PASSWORD_SETUP_BUSY', 'Saving your password…'));?>"></span>
				</button>
			</div>

		</form>

	<?php } elseif ($this->state === 'busy') { ?>

		<div class="cb-card c2p-card c2p-status c2p-status-pending cb-invitation-busy">
			<h1 class="page-title"><?php echo KText::_('INVITATION_BUSY_TITLE', 'Please wait a moment');?></h1>
			<p><?php echo KText::_('PASSWORD_SETUP_BUSY_TEXT', 'This page was opened very often in a short time. Please wait a few minutes and open the link again.');?></p>
		</div>

	<?php } else { ?>

		<div class="cb-card c2p-card c2p-status c2p-status-suspended cb-password-setup-dead">
			<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p><?php echo $this->wasLasting ? KText::_('PASSWORD_SETUP_LASTING_DEAD_TEXT', 'This link has done its work: a password was chosen for the account, or there is a newer link.') : KText::_('PASSWORD_SETUP_DEAD_TEXT', 'This link works once and for a limited time. It was used already or has expired.');?></p>
			<p class="c2p-muted"><?php echo KText::_('INVITATION_DEAD_SIGNED_UP', 'If you have set your password already, you can simply sign in.');?></p>
			<div class="c2p-form-actions">
				<a class="cb-btn cb-btn-primary cb-password-setup-login" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('INVITATION_DONE_LOGIN', 'Sign in');?></a>
				<?php if ($this->urlReset !== '') { ?>
					<a class="cb-btn cb-btn-outline cb-password-setup-reset" href="<?php echo hsc($this->urlReset);?>"><?php echo KText::_('PASSWORD_SETUP_RESET', 'Get a new password link');?></a>
				<?php } ?>
			</div>
		</div>

	<?php } ?>

</div>
