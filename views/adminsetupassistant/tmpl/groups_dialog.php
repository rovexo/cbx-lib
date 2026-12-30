<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "Create the website groups" (accounts step, part groups): one name per missing group, suggested and
 * editable, then task createWebsiteGroups. Submitted by configbox/setupAssistant (.cb-sa-dialog-submit): every input
 * of a .cb-sa-dialog-field is sent, errors come back next to the field (data-property) or in .cb-sa-dialog-error.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
// By name: the sentence says what the host calls its groups
$platformName = KenedoPlatform::getName();
$where = ($platformName === 'wordpress') ? KText::_('SETUP_GROUPS_WHERE_WORDPRESS', 'These groups are made as roles of WordPress. You can rename them now.')
	: (($platformName === 'magento2') ? KText::_('SETUP_GROUPS_WHERE_MAGENTO', 'These groups are made as customer groups of Magento. You can rename them now.')
	: (($platformName === 'joomla') ? KText::_('SETUP_GROUPS_WHERE_JOOMLA', 'These groups are made in Joomla’s user groups, each with an access level of the same name. You can rename them now.')
	: KText::_('SETUP_GROUPS_WHERE_OTHER', 'These groups are made on your website. You can rename them now.')));
?>
<div class="modal fade cb-sa-dialog cb-sa-groups-dialog" id="cb-sa-groups-dialog" tabindex="-1" aria-labelledby="cb-sa-groups-dialog-title" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-groups-dialog-title"><?php echo KText::_('SETUP_GROUPS_DIALOG_TITLE', 'Create the website groups');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<p><?php echo hsc($where);?></p>
				<?php foreach ($this->missingGroups as $role => $group) { $id = 'cb-sa-group-title-'.$role; ?>
					<div class="cb-sa-dialog-field cb-sa-dialog-row" data-property="<?php echo hsc('title-'.$role);?>">
						<label class="form-label" for="<?php echo hsc($id);?>"><?php echo hsc($group['kind']);?></label>
						<input type="text" class="form-control" id="<?php echo hsc($id);?>" name="<?php echo hsc('titles['.$role.']');?>" value="<?php echo hsc($group['title']);?>" maxlength="100" required>
						<div class="cb-sa-field-error text-danger" role="alert"></div>
					</div>
				<?php } ?>
				<div class="alert alert-danger cb-sa-dialog-error" role="alert" hidden></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-dialog-submit" data-task="createWebsiteGroups" data-confirm-step="1">
					<span class="cb-sa-idle"><?php echo hsc((count($this->missingGroups) === 1) ? KText::_('SETUP_GROUPS_CREATE_ONE', 'Create the group') : sprintf(KText::_('SETUP_GROUPS_CREATE_MANY', 'Create the %d groups'), count($this->missingGroups)));?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_GROUPS_CREATING', 'Creating the groups…');?></span>
				</button>
			</div>
		</div>
	</div>
</div>
