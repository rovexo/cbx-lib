<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Save and Cancel of a form of this screen, and the place for what went wrong.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$cancelTo = array('reset' => 'people', 'role' => 'roles', 'newrole' => 'roles', 'person' => 'people', 'invite' => 'people', 'handler' => 'handles');
?>
<?php if ($this->asksForPassword && $this->screen !== 'handler') { ?>
	<div class="mb-3 cb-permissions-password">
		<label class="form-label" for="cb-permissions-password"><?php echo hsc(KText::_('PERMISSIONS_PASSWORD', 'Your password'));?></label>
		<input type="password" class="form-control" id="cb-permissions-password" name="password" autocomplete="current-password" required="required" />
		<div class="form-text"><?php echo hsc(KText::_('PERMISSIONS_PASSWORD_TEXT', 'The website asks for it whenever somebody changes roles.'));?></div>
	</div>
<?php } ?>
<div class="alert alert-danger cb-permissions-error" role="alert" hidden="hidden"></div>
<div class="cb-permissions-changed"></div>
<div class="d-flex flex-wrap gap-2 cb-permissions-buttons">
	<?php foreach ($this->getSaveButtons() as $then => $label) { ?>
		<button type="submit" class="btn <?php echo ($then === 'stay') ? 'btn-outline-primary' : 'btn-primary';?> cb-permissions-save" data-then="<?php echo hsc($then);?>" disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc($label);?></button>
	<?php } ?>
	<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl($cancelTo[$this->screen] ?? 'roles'));?>"><?php echo hsc(KText::_('PERMISSIONS_CANCEL', 'Cancel'));?></a>
</div>
