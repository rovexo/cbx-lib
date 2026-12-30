<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Above a page of the website while somebody of the staff works there: who it is, and the way out.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\StaffSignInView
 */
$name = '<strong>'.hsc($this->name).'</strong>';
?>
<div class="cb-staff-bar">
	<span><?php echo sprintf(hsc(KText::_('STAFF_BAR_WHO', 'Signed in as %s, administration')), $name);?></span>
	<span class="cb-staff-bar-note"><?php echo hsc(sprintf(KText::_('STAFF_BAR_IDLE', 'Signs out after %s minutes without activity'), $this->idleMinutes));?></span>
	<form method="post" action="<?php echo hsc($this->urlForm);?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="act" value="staff_signout" />
		<button type="submit" class="cb-btn cb-btn-outline cb-staff-signout"><?php echo hsc(KText::_('STAFF_BAR_SIGN_OUT', 'Sign out'));?></button>
	</form>
</div>
