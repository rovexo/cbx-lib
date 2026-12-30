<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What regional sales managers may change on their own sales partners.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<section class="cb-permissions-managers">
	<h2><?php echo hsc(KText::_('PERMISSIONS_MANAGER_SWITCHES', 'What they may change on a sales partner'));?></h2>
	<?php foreach ($this->managerSwitches as $switch => $texts) { $id = 'cb-manager-may-'.$switch; ?>
		<div class="form-check mb-2">
			<input class="form-check-input" type="checkbox" name="manager[]" value="<?php echo hsc($switch);?>" id="<?php echo hsc($id);?>"<?php echo $texts['isOn'] ? ' checked="checked"' : '';?><?php echo $this->mayEditRoles ? '' : ' disabled="disabled"';?> />
			<label class="form-check-label" for="<?php echo hsc($id);?>"><?php echo hsc($texts['label']);?><span class="form-text d-block mt-0"><?php echo hsc($texts['hint']);?></span></label>
		</div>
	<?php } ?>
</section>
