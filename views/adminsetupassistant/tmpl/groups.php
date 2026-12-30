<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The accounts step's website groups: the card that makes the groups for the kinds of account (where the platform
 * has groups the assistant can make) - "Create the N groups" opens part groups_dialog, where the owner can rename
 * them first - and the accounts left in no group (part accounts).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
if (!$this->groupsAvailable && !$this->unplaced) {
	return;
}
$missing = count($this->missingGroups);
?>
<?php if ($this->groupsAvailable) { ?>
<section class="card cb-sa-card cb-sa-groups" aria-labelledby="cb-sa-groups-title">
	<div class="card-body">
		<h3 class="cb-sa-card-title" id="cb-sa-groups-title"><?php echo KText::_('SETUP_GROUPS_TITLE', 'Website groups');?></h3>
		<p class="cb-sa-card-text">
			<?php echo KText::_('SETUP_GROUPS_TEXT', 'Customers, sales partners and approvers each get a group of your website. The people who price quotes are among the approvers.');?>
			<?php if ($missing) { ?>
				<?php echo hsc(sprintf(($missing === 1) ? KText::_('SETUP_GROUPS_MISSING_ONE', '1 is missing.') : KText::_('SETUP_GROUPS_MISSING_MANY', '%d are missing.'), $missing));?>
			<?php } ?>
		</p>
		<?php if ($missing) { ?>
			<?php if (!$this->mayCreateGroups) { ?>
				<button type="button" class="btn btn-primary" disabled aria-describedby="cb-sa-groups-superuser"><span class="fa fa-plus" aria-hidden="true"></span> <?php echo hsc(($missing === 1) ? KText::_('SETUP_GROUPS_CREATE_ONE', 'Create the group') : sprintf(KText::_('SETUP_GROUPS_CREATE_MANY', 'Create the %d groups'), $missing));?></button>
				<p class="cb-sa-note" id="cb-sa-groups-superuser"><?php echo KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.');?></p>
			<?php } elseif ($this->mayAct) { ?>
				<button type="button" class="btn btn-primary cb-sa-dialog-open" data-dialog="cb-sa-groups-dialog"><span class="fa fa-plus" aria-hidden="true"></span> <?php echo hsc(($missing === 1) ? KText::_('SETUP_GROUPS_CREATE_ONE', 'Create the group') : sprintf(KText::_('SETUP_GROUPS_CREATE_MANY', 'Create the %d groups'), $missing));?></button>
				<?php $this->renderView('groups_dialog'); ?>
			<?php } ?>
		<?php } else { ?>
			<p class="cb-sa-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_GROUPS_THERE', 'Every kind of account has its group.');?></p>
		<?php } ?>
	</div>
</section>
<?php } ?>
<?php if ($this->unplaced) { $this->renderView('accounts'); } ?>
