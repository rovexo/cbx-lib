<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The frame of the screens of "Permissions". Each is a part of its own: roles, role, newrole, people,
 * person, reset, handles, handler. The first line says what was just saved (configbox/permissions).
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-permissions" data-screen="<?php echo hsc($this->screen);?>" data-text-failed="<?php echo hsc(KText::_('PERMISSIONS_FAILED', 'That did not work. Try again.'));?>">
		<div class="alert cb-permissions-saved" role="status" hidden="hidden"></div>
		<?php $this->renderView($this->screen);?>
	</div>
</div>
