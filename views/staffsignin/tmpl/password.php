<?php
defined('CB_VALID_ENTRY') or die();
/**
 * User name and password.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\StaffSignInView
 */
?>
<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
<p><?php echo hsc(sprintf(KText::_('STAFF_SIGNIN_INTRO', 'For the staff of %s. Sign in with your user of the administration.'), $this->storeName));?></p>
<form method="post" action="<?php echo hsc($this->urlForm);?>" class="c2p-form cb-invitation-form cb-staff-signin-form">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<input type="hidden" name="act" value="staff_password" />
	<div class="c2p-field">
		<label for="cb-staff-user"><?php echo hsc(KText::_('STAFF_SIGNIN_USER', 'User name'));?></label>
		<input type="text" id="cb-staff-user" name="staff_user" autocomplete="username" autocapitalize="none" spellcheck="false" required="required" />
	</div>
	<div class="c2p-field">
		<label for="cb-staff-password"><?php echo hsc(KText::_('STAFF_SIGNIN_PASSWORD', 'Password'));?></label>
		<input type="password" id="cb-staff-password" name="staff_password" autocomplete="current-password" required="required" />
	</div>
	<div class="c2p-form-actions">
		<button type="submit" class="cb-btn cb-btn-primary cb-invitation-submit"><span class="cb-btn-label-idle"><?php echo hsc(KText::_('STAFF_SIGNIN_BUTTON', 'Sign in'));?></span><span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...'));?>"></span></button>
	</div>
</form>
<p class="c2p-muted"><?php echo hsc(KText::_('STAFF_SIGNIN_ONLY_HERE', 'You sign in to this page only, not to the administration. A customer account does not work here.'));?></p>
