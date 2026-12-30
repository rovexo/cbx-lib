<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Your staff, after an update: each group with people in it and what it may do now, for the administrator to check.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<section class="cb-sa-staff cb-sa-staff-check" aria-labelledby="cb-sa-staff-groups-title">
	<div class="alert alert-warning" role="note"><strong><?php echo KText::_('SETUP_STAFF_CHECK', 'Please check what your roles allow.');?></strong> <?php echo KText::_('SETUP_STAFF_CHECK_TEXT', 'The update gave each role that opens CBX the rights for its everyday work.');?></div>
	<h3 class="cb-sa-card-title" id="cb-sa-staff-groups-title"><?php echo KText::_('SETUP_STAFF_GROUPS', 'Your roles');?></h3>
	<ul class="cb-sa-staff-list">
		<?php foreach ($this->staffGroups as $group) { $role = $group['role']; ?>
			<li class="cb-sa-staff-group" data-role="<?php echo hsc($role->id);?>">
				<span class="cb-sa-staff-who"><strong><?php echo hsc($role->title);?></strong><span class="cb-sa-staff-sub"><?php echo hsc(($role->people === 1) ? KText::_('PERMISSIONS_ONE_PERSON', '1 person') : sprintf(KText::_('PERMISSIONS_N_PEOPLE', '%s people'), $role->people));?></span></span>
				<span class="cb-sa-staff-roles">
					<?php foreach ($group['areas'] as $label) { ?><span class="badge text-bg-secondary"><?php echo hsc($label);?></span> <?php } ?>
					<?php foreach ($group['viewed'] as $label) { ?><span class="badge cb-sa-staff-view"><?php echo hsc(sprintf(KText::_('SETUP_STAFF_VIEW_ONLY', '%s: view only'), $label));?></span> <?php } ?>
					<?php foreach ($group['rights'] as $label) { ?><span class="badge text-bg-success"><?php echo hsc($label);?></span> <?php } ?>
				</span>
				<?php if ($this->mayAct) { ?><a class="btn btn-outline-secondary" href="<?php echo hsc($this->getPermissionsUrl('role', '&role='.rawurlencode((string) $role->id)));?>" target="_blank" rel="noopener"><?php echo KText::_('SETUP_CHANGE', 'Change');?><span class="visually-hidden"> – <?php echo hsc($role->title);?></span></a><?php } ?>
			</li>
		<?php } ?>
	</ul>
	<?php if ($this->staffOnlyAdministrators) { ?>
		<p class="cb-sa-note"><?php echo hsc(sprintf(KText::_('SETUP_STAFF_ONLY_ADMINS', 'Only full administrators have: %s. Change gives a role more.'), implode(', ', $this->staffOnlyAdministrators)));?></p>
	<?php } ?>
	<p class="cb-sa-note"><?php echo KText::_('SETUP_STAFF_NARROWER', 'Somebody who only writes quotes or only keeps the catalogue can have a role of their own, such as Quote desk or Catalogue editor.');?> <a href="<?php echo hsc($this->getPermissionsUrl('people'));?>" target="_blank" rel="noopener"><?php echo KText::_('SETUP_STAFF_OTHER_ROLES', 'Give people other roles');?></a></p>
</section>
