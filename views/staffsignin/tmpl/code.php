<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The second step: a code, or the security key.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\StaffSignInView
 */
$busy = hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));
?>
<h1 class="page-title"><?php echo hsc(KText::_('STAFF_SIGNIN_CODE_TITLE', 'Confirm that it is you'));?></h1>
<p><?php echo hsc(($this->name !== '') ? sprintf(KText::_('STAFF_SIGNIN_CODE_INTRO', 'Your password is right. One more step, %s.'), $this->name) : KText::_('STAFF_SIGNIN_CODE_INTRO_NO_NAME', 'Your password is right. One more step.'));?></p>
<?php if ($this->error !== '') { ?><p class="cb-notice cb-staff-error" role="alert" id="cb-staff-error"><?php echo hsc($this->error);?></p><?php } ?>

<?php foreach ($this->codes as $way => $label) { ?>
	<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-form cb-invitation-form cb-staff-signin-form" data-way="<?php echo hsc($way);?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="act" value="staff_code" />
		<input type="hidden" name="way" value="<?php echo hsc($way);?>" />
		<div class="c2p-field cb-staff-code">
			<label for="cb-staff-code-<?php echo hsc($way);?>"><?php echo hsc($label);?></label>
			<input type="text" id="cb-staff-code-<?php echo hsc($way);?>" name="staff_code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required="required"<?php if ($this->error !== '') { ?> aria-describedby="cb-staff-error"<?php } ?> />
		</div>
		<div class="c2p-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary cb-invitation-submit"><span class="cb-btn-label-idle"><?php echo hsc(KText::_('STAFF_SIGNIN_CONTINUE', 'Continue'));?></span><span class="cb-btn-label-busy" data-label="<?php echo $busy;?>"></span></button>
		</div>
	</form>
<?php } ?>

<?php if ($this->keyOptions !== '') { ?>
	<?php if ($this->codes) { ?><p class="cb-staff-other-way"><?php echo hsc(KText::_('STAFF_SIGNIN_OTHER_WAY', 'Or use another way you have set up in the administration:'));?></p><?php } ?>
	<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-form cb-staff-key-form" data-options="<?php echo hsc($this->keyOptions);?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="act" value="staff_key" />
		<input type="hidden" name="staff_answer" value="" />
		<button type="submit" class="cb-btn <?php echo $this->codes ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-staff-key"><span class="cb-btn-label-idle"><?php echo hsc(KText::_('STAFF_SIGNIN_KEY', 'Use my security key'));?></span><span class="cb-btn-label-busy" data-label="<?php echo $busy;?>"></span></button>
		<p class="c2p-field-error cb-staff-key-error" role="alert" hidden="hidden" data-text-cancelled="<?php echo hsc(KText::_('STAFF_SIGNIN_KEY_CANCELLED', 'The security key was not used. You can try again.'));?>" data-text-unsupported="<?php echo hsc(KText::_('STAFF_SIGNIN_KEY_UNSUPPORTED', 'This browser cannot use security keys.'));?>"></p>
	</form>
<?php } ?>

<form method="post" action="<?php echo hsc($this->urlForm);?>" class="cb-staff-signin-back">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<input type="hidden" name="act" value="staff_signout" />
	<button type="submit" class="cb-btn cb-btn-ghost"><?php echo hsc(KText::_('STAFF_SIGNIN_SOMEBODY_ELSE', 'Sign in as somebody else'));?></button>
</form>
