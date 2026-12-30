<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$isFiltered = implode('', $this->peopleFilters) !== '';
?>
<div class="cb-permissions-top">
	<h1 class="cb-permissions-title"><?php echo hsc(KText::_('PERMISSIONS_TITLE', 'Permissions'));?></h1>
	<?php if ($this->mayEditPeople) { ?><div class="cb-permissions-actions"><a class="btn btn-primary cb-permissions-give-access" href="<?php echo hsc($this->getUrl('invite'));?>"><?php echo hsc(KText::_('PERMISSIONS_GIVE_ACCESS', 'Give somebody access'));?></a></div><?php } ?>
</div>
<?php $this->renderView('tabs');?>
<p class="cb-permissions-intro"><?php echo hsc(KText::_('PERMISSIONS_PEOPLE_INTRO', 'Everybody who works in CBX or decides something for the store. Customers are not listed here.'));?></p>
<form method="get" action="<?php echo hsc($this->getUrl('people'));?>" class="cb-permissions-filters" role="search">
	<?php foreach ($this->getUrlFields('people') as $name => $value) { ?>
		<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
	<?php } ?>
	<div><label class="form-label" for="cb-people-search"><?php echo hsc(KText::_('PERMISSIONS_SEARCH', 'Search'));?></label><input type="search" class="form-control" id="cb-people-search" name="search" value="<?php echo hsc($this->peopleFilters['search']);?>" /></div>
	<div><label class="form-label" for="cb-people-role"><?php echo hsc(KText::_('PERMISSIONS_ROLE', 'Role'));?></label>
		<select class="form-select" id="cb-people-role" name="role"><option value=""><?php echo hsc(KText::_('PERMISSIONS_ANY_ROLE', 'Any role'));?></option><?php foreach ($this->roles as $role) { ?><option value="<?php echo hsc($role->id);?>"<?php echo ((string) $role->id === $this->peopleFilters['role']) ? ' selected="selected"' : '';?>><?php echo hsc($role->title);?></option><?php } ?></select></div>
	<div><label class="form-label" for="cb-people-may"><?php echo hsc(KText::_('PERMISSIONS_WHO_MAY', 'Who may'));?></label>
		<select class="form-select" id="cb-people-may" name="may"><option value=""><?php echo hsc(KText::_('PERMISSIONS_ANYTHING', 'Anything'));?></option><?php foreach ($this->getMayChoices() as $permission => $label) { ?><option value="<?php echo hsc($permission);?>"<?php echo ($permission === $this->peopleFilters['may']) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option><?php } ?></select></div>
	<div class="cb-permissions-filter-buttons"><button type="submit" class="btn btn-outline-primary"><?php echo hsc(KText::_('PERMISSIONS_SHOW', 'Show'));?></button><?php if ($isFiltered) { ?> <a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('people'));?>"><?php echo hsc(KText::_('PERMISSIONS_SHOW_ALL', 'Show all'));?></a><?php } ?></div>
</form>
<?php if (!$this->people && !$this->invitations) { ?><p><?php echo hsc(KText::_('PERMISSIONS_NOBODY', 'Nobody matches.'));?></p><?php } else { ?>
	<div class="table-responsive">
		<table class="table align-middle cb-permissions-list cb-permissions-stacked">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('PERMISSIONS_PERSON', 'Person'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_TAB_ROLES', 'Roles'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_MAY_DO', 'May do'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_KEYS', 'Keys'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_LAST_HERE', 'Last here'));?></th>
			</tr></thead>
			<tbody>
				<?php foreach ($this->people as $person) { $facts = $this->peopleFacts[$person->id]; ?>
					<tr>
						<th scope="row"><a href="<?php echo hsc($this->getPersonUrl($person));?>"><?php echo hsc($person->name);?></a><?php if ($person->isBlocked) { ?> <span class="badge text-bg-warning"><?php echo hsc(KText::_('PERMISSIONS_BLOCKED', 'Blocked'));?></span><?php } ?><span class="cb-permissions-covers"><?php echo hsc($person->email);?></span></th>
						<td data-label="<?php echo hsc(KText::_('PERMISSIONS_TAB_ROLES', 'Roles'));?>"><?php echo hsc(implode(', ', $facts['roles']));?></td>
						<td data-label="<?php echo hsc(KText::_('PERMISSIONS_MAY_DO', 'May do'));?>"><?php echo hsc($facts['may']);?><?php if ($facts['isRegional']) { ?><span class="cb-permissions-covers"><?php echo hsc(KText::_('PERMISSIONS_OWN_PARTNERS_ONLY', 'For their own sales partners only'));?></span><?php } ?><?php foreach ($facts['missing'] as $missing) { ?> <span class="cb-permissions-pill is-warning"><?php echo hsc($missing);?></span><?php } ?></td>
						<td data-label="<?php echo hsc(KText::_('PERMISSIONS_KEYS', 'Keys'));?>"><?php echo $facts['keys'] ? (int) $facts['keys'] : '–';?></td>
						<td data-label="<?php echo hsc(KText::_('PERMISSIONS_LAST_HERE', 'Last here'));?>"><?php echo hsc($facts['lastVisit'] !== '' ? $facts['lastVisit'] : KText::_('PERMISSIONS_NEVER', 'Never'));?></td>
					</tr>
				<?php } ?>
				<?php foreach ($this->invitations as $invitation) { ?>
					<tr class="cb-permissions-invited">
						<th scope="row"><a href="<?php echo hsc($this->getUrl('invitation', '&invitation='.$invitation->id));?>"><?php echo hsc($invitation->getName());?></a><span class="cb-permissions-covers"><?php echo hsc(KText::_('PERMISSIONS_NO_ACCOUNT_YET', 'No account yet'));?></span></th>
						<td data-label="<?php echo hsc(KText::_('PERMISSIONS_TAB_ROLES', 'Roles'));?>"><?php echo hsc($this->getInvitedRoles($invitation));?></td>
						<td><span class="badge <?php echo $invitation->isOpen() ? 'text-bg-secondary' : 'text-bg-warning';?>"><?php echo hsc($this->getInvitationState($invitation));?></span></td>
						<td>–</td>
						<td><?php echo hsc(KText::_('PERMISSIONS_NEVER', 'Never'));?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php } ?>
