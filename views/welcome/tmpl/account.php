<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The account of somebody who is to work for the store: name and password. Sent to the address of the link.
 *
 * @var $this \Rovexo\CbxCore\Customer\Views\WelcomeView
 */
$invitation = $this->invitation;
$inviter = $invitation->inviterName !== '' ? $invitation->inviterName : $this->storeName;
$values = $this->sent ?? $invitation;
$mark = function($field) { return isset($this->errors[$field]) ? ' is-invalid' : ''; };
$say = function($field) { if (isset($this->errors[$field])) { ?><div class="c2p-field-error" role="alert"><?php echo hsc($this->errors[$field]);?></div><?php } };
?>
<p class="cb-invitation-purpose"><?php echo hsc(sprintf(KText::_('WELCOME_INVITED', '%1$s invited you to work with the store of %2$s.'), $inviter, $this->storeName));?></p>
<ul class="cb-welcome-roles">
	<?php foreach ($this->roles as $role) { $purpose = $this->getPurpose($role); ?><li><strong><?php echo hsc($role->title);?></strong><?php echo ($purpose !== '') ? ': '.hsc($purpose) : '';?></li><?php } ?>
</ul>
<?php if ($invitation->note !== '') { ?><blockquote class="cb-welcome-note"><?php echo nl2br(hsc($invitation->note));?></blockquote><?php } ?>
<?php if (isset($this->errors[''])) { ?><div class="c2p-form-errors cb-invitation-failure" role="alert"><?php echo hsc($this->errors['']);?></div><?php } ?>
<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-form cb-invitation-form"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>
	data-email="<?php echo hsc($invitation->email);?>"
	data-rules="<?php echo hsc(json_encode($this->rules, JSON_UNESCAPED_UNICODE));?>"
	data-common="<?php echo hsc(json_encode(ConfigboxPasswordRules::COMMON));?>">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<div class="c2p-grid">
		<div class="c2p-field c2p-col-6 is-required<?php echo $mark('first_name');?>"><label for="cb-welcome-first"><?php echo hsc(KText::_('WELCOME_FIRST_NAME', 'First name'));?></label><input type="text" id="cb-welcome-first" name="first_name" value="<?php echo hsc($values->firstName);?>" maxlength="120" autocomplete="given-name" required="required" /><?php $say('first_name');?></div>
		<div class="c2p-field c2p-col-6 is-required<?php echo $mark('last_name');?>"><label for="cb-welcome-last"><?php echo hsc(KText::_('WELCOME_LAST_NAME', 'Last name'));?></label><input type="text" id="cb-welcome-last" name="last_name" value="<?php echo hsc($values->lastName);?>" maxlength="120" autocomplete="family-name" required="required" /><?php $say('last_name');?></div>
		<div class="c2p-field c2p-col-12"><label for="cb-welcome-email"><?php echo hsc(KText::_('WELCOME_EMAIL', 'E-mail'));?></label><input type="email" id="cb-welcome-email" name="username" value="<?php echo hsc($invitation->email);?>" autocomplete="username" readonly="readonly" /><p class="cb-hint"><?php echo hsc(KText::_('WELCOME_EMAIL_TEXT', 'You sign in with this address.'));?></p></div>
		<div class="c2p-field c2p-col-6 is-required<?php echo $mark('password');?>"><label for="cb-welcome-password"><?php echo hsc(KText::_('INVITATION_PAGE_PASSWORD', 'Password'));?></label><input type="password" id="cb-welcome-password" name="password" autocomplete="new-password" maxlength="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>" aria-describedby="cb-welcome-rules" required="required" /><?php $say('password');?></div>
		<div class="c2p-field c2p-col-6 is-required<?php echo $mark('password2');?>"><label for="cb-welcome-password2"><?php echo hsc(KText::_('INVITATION_PAGE_PASSWORD_AGAIN', 'The same password again'));?></label><input type="password" id="cb-welcome-password2" name="password2" data-repeats="password" autocomplete="new-password" maxlength="<?php echo (int) ConfigboxPasswordRules::MAX_LENGTH;?>" required="required" /><?php $say('password2');?></div>
		<div class="c2p-field c2p-col-12 c2p-field-timezone"><label for="cb-welcome-timezone"><?php echo hsc(KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'));?></label><?php echo ConfigboxTimeZoneHelper::getAccountSelectHtml('', 'timezone', 'cb-welcome-timezone', 'chosen-dropdown');?></div>
	</div>
	<label class="cb-invitation-show"><input type="checkbox" class="cb-invitation-show-toggle" /> <?php echo hsc(KText::_('INVITATION_PAGE_SHOW', 'Show what I type'));?></label>
	<ul class="cb-invitation-rules" id="cb-welcome-rules" aria-live="polite">
		<?php foreach ($this->rules as $rule) { ?>
			<li class="cb-invitation-rule" data-rule="<?php echo hsc($rule['key']);?>" data-state="open"><span class="cb-invitation-rule-mark" aria-hidden="true"></span><span class="cb-invitation-rule-text"><?php echo hsc($rule['text']);?></span></li>
		<?php } ?>
		<li class="cb-invitation-rule" data-rule="repeat" data-state="open"><span class="cb-invitation-rule-mark" aria-hidden="true"></span><span class="cb-invitation-rule-text"><?php echo hsc(KText::_('INVITATION_PAGE_RULE_REPEAT', 'Both fields hold the same password'));?></span></li>
	</ul>
	<div class="c2p-form-actions">
		<button type="submit" class="cb-btn cb-btn-primary cb-invitation-submit"><span class="cb-btn-label-idle"><?php echo hsc(KText::_('WELCOME_MAKE_ACCOUNT', 'Make my account'));?></span><span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('INVITATION_PAGE_BUSY', 'Setting up your account…'));?>"></span></button>
	</div>
</form>
