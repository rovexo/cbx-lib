<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The step "Your staff" (Store\SetupAssistant\StaffStep): the groups of a store that was updated and what they may do now
 * (part staff_groups), the people with access, and "Invite somebody" (part staff_invite).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
if (!$this->staffVisible) { ?>
	<p class="cb-sa-note cb-sa-staff-hidden"><?php echo KText::_('SETUP_STAFF_NOT_YOURS', 'Only somebody who may change the users of your website sees who has access.');?></p>
	<?php
	return;
}
if ($this->staffGroups) {
	$this->renderView('staff_groups');
}
$shown = array_slice($this->staffPeople, 0, \Rovexo\CbxCore\Store\SetupAssistant\StaffStep::SHOWN);
?>
<section class="cb-sa-staff" aria-labelledby="cb-sa-staff-title">
	<div class="cb-sa-staff-top">
		<h3 class="cb-sa-card-title" id="cb-sa-staff-title"><?php echo KText::_('SETUP_STAFF_PEOPLE', 'People with access');?></h3>
		<?php if ($this->mayAct && $this->staffMayInvite) { ?>
			<button type="button" class="btn btn-outline-secondary cb-sa-dialog-open" data-dialog="cb-sa-staff-dialog"><span class="fa fa-plus" aria-hidden="true"></span> <?php echo KText::_('SETUP_STAFF_INVITE', 'Invite somebody');?></button>
		<?php } ?>
	</div>
	<ul class="cb-sa-staff-list">
		<?php foreach ($shown as $person) { ?>
			<li class="cb-sa-staff-person">
				<span class="cb-sa-staff-who"><strong><?php echo hsc($person['name']);?></strong><span class="cb-sa-staff-sub"><?php echo hsc(($person['id'] && $person['id'] === $this->youId) ? KText::_('SETUP_ROLE_YOU', 'You') : $person['email']);?></span></span>
				<span class="cb-sa-staff-roles"><?php foreach ($person['roles'] as $title) { ?><span class="badge text-bg-secondary"><?php echo hsc($title);?></span> <?php } ?></span>
				<span class="cb-sa-staff-state"><?php $hasPage = ($person['id'] && !$person['isReady']); if ($hasPage) { ?><a href="<?php echo hsc($this->getPermissionsUrl('person', '&person='.$person['id']));?>" target="_blank" rel="noopener"><?php } ?><span class="badge <?php echo $person['isReady'] ? 'text-bg-success' : 'text-bg-warning';?>"><?php echo hsc($person['state']);?></span><?php if ($hasPage) { ?></a><?php } ?></span>
			</li>
		<?php } ?>
	</ul>
	<?php if (count($this->staffPeople) > count($shown)) { ?>
		<p><a href="<?php echo hsc($this->getPermissionsUrl('people'));?>" target="_blank" rel="noopener"><?php echo hsc(sprintf(KText::_('SETUP_STAFF_ALL', 'All %d people'), count($this->staffPeople)));?></a></p>
	<?php } ?>
	<p class="cb-sa-note"><?php echo KText::_('SETUP_STAFF_ALONE', 'Full administrators may do everything. If you run the store alone, there is nothing to do here.');?></p>
	<?php if ($this->staffOneAdministrator) { ?>
		<div class="alert alert-info cb-sa-staff-one" role="note"><strong><?php echo KText::_('SETUP_CHECK_SECOND_ADMIN_TITLE', 'Your store has only one full administrator');?>.</strong> <?php echo KText::_('SETUP_STAFF_ONE_ADMIN', 'If this person loses their passkey or app, no colleague can let them back in. Make a second one in the user administration of your website.');?></div>
	<?php } ?>
	<p class="cb-sa-note"><a href="<?php echo hsc($this->getPermissionsUrl());?>" target="_blank" rel="noopener"><?php echo KText::_('SETUP_STAFF_LATER', 'Change roles and people any time under Permissions');?></a></p>
</section>
<?php if ($this->mayAct && $this->staffMayInvite) { $this->renderView('staff_invite'); } ?>
