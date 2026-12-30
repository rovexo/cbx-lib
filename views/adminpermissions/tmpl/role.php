<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$sentence = array();
if ($this->summary['manage']) { $sentence[] = sprintf(KText::_('PERMISSIONS_SHORT_MANAGE', 'Opens and changes: %s.'), implode(', ', $this->summary['manage'])); }
if ($this->summary['view']) { $sentence[] = sprintf(KText::_('PERMISSIONS_SHORT_VIEW', 'Only reads: %s.'), implode(', ', $this->summary['view'])); }
if ($this->summary['rights']) { $sentence[] = sprintf(KText::_('PERMISSIONS_SHORT_RIGHTS', 'Separate rights: %s.'), implode(', ', $this->summary['rights'])); }
if ($this->summary['none']) { $sentence[] = sprintf(KText::_('PERMISSIONS_SHORT_NONE', 'Does not see: %s.'), implode(', ', $this->summary['none'])); }
$purpose = $this->getPurpose($this->role);
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getUrl());?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('PERMISSIONS_TITLE', 'Permissions'));?></a></p>
<form method="post" action="<?php echo hsc($this->getUrl());?>" class="cb-permissions-form" data-task="storeRole">
	<input type="hidden" name="role" value="<?php echo hsc($this->role->id);?>" />
	<input type="hidden" name="fingerprint" value="<?php echo hsc($this->role->fingerprint);?>" />
	<h1 class="cb-permissions-title"><?php echo hsc(sprintf(KText::_('PERMISSIONS_ROLE_TITLE', 'Role: %s'), $this->role->title));?></h1>
	<div class="cb-key-page">
		<div>
			<div class="mb-4 cb-permissions-name">
				<label class="form-label" for="cb-role-title"><?php echo hsc(KText::_('PERMISSIONS_ROLE_NAME', 'Name'));?></label>
				<input type="text" class="form-control" id="cb-role-title" name="title" value="<?php echo hsc($this->role->title);?>" required="required" maxlength="100"<?php echo $this->mayEditRoles ? '' : ' disabled="disabled"';?> />
				<div class="form-text"><?php echo hsc(KText::_('PERMISSIONS_ROLE_NAME_TEXT', 'The user administration of your website has it under the same name.'));?></div>
			</div>
			<section>
				<h2><?php echo hsc(KText::_('PERMISSIONS_AREAS', 'Areas'));?></h2>
				<p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_AREAS_TEXT', 'None hides the area completely. View opens it for reading. Manage also changes and deletes.'));?></p>
				<?php foreach ($this->rows as $row) { if (!$row['isRight']) { $this->row = $row; $this->renderView('roleright'); } } ?>
			</section>
			<section class="mt-4">
				<h2><?php echo hsc(KText::_('PERMISSIONS_SEPARATE_RIGHTS', 'Separate rights'));?></h2>
				<p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_SEPARATE_RIGHTS_SHORT', 'Manage never includes these.'));?></p>
				<?php foreach ($this->rows as $row) { if ($row['isRight']) { $this->row = $row; $this->renderView('roleright'); } } ?>
			</section>
			<?php if ($this->managerSwitches) { $this->renderView('managerswitches'); } ?>
			<div class="mt-4"><?php if ($this->mayEditRoles) { $this->renderView('buttons'); } ?></div>
		</div>
		<aside>
			<section class="cb-permissions-card">
				<h2><?php echo hsc(KText::_('PERMISSIONS_IN_SHORT', 'In short'));?></h2>
				<?php if ($purpose !== '') { ?><p><?php echo hsc($purpose);?></p><?php } ?>
				<?php foreach ($sentence as $text) { ?><p><?php echo hsc($text);?></p><?php } ?>
				<?php if ($this->role->onlyOwnPartners) { ?><p><?php echo hsc(KText::_('PERMISSIONS_ROLE_REGIONAL', 'All of it for their own sales partners only. The assistant and personal keys are not available to them.'));?></p><?php } ?>
			</section>
			<section class="cb-permissions-card">
				<h2><?php echo hsc(count($this->people) === 1 ? KText::_('PERMISSIONS_ONE_PERSON', '1 person') : sprintf(KText::_('PERMISSIONS_N_PEOPLE', '%s people'), count($this->people)));?></h2>
				<?php if ($this->people) { ?>
					<ul class="list-unstyled cb-permissions-people">
						<?php foreach ($this->people as $person) { ?><li><a href="<?php echo hsc($this->getPersonUrl($person));?>"><?php echo hsc($person->name);?></a></li><?php } ?>
					</ul>
				<?php } ?>
				<?php if ($this->mayEditPeople) { ?><a class="btn btn-sm btn-outline-secondary cb-permissions-add-people" href="<?php echo hsc($this->getUrl('invite', '&role='.rawurlencode((string) $this->role->id)));?>"><?php echo hsc(KText::_('PERMISSIONS_ADD_PEOPLE', 'Add people'));?></a><?php } ?>
				<a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc($this->getUrl('people'));?>"><?php echo hsc(KText::_('PERMISSIONS_TO_PEOPLE', 'All people'));?></a>
			</section>
			<?php if ($this->mayEditRoles && $this->roles) { ?>
				<section class="cb-permissions-card">
					<h2><?php echo hsc(KText::_('PERMISSIONS_START_FROM_ROLE', 'Start from another role'));?></h2>
					<label class="form-label" for="cb-role-copy"><?php echo hsc(KText::_('PERMISSIONS_COPY_RIGHTS', 'Copy the rights of'));?></label>
					<select class="form-select cb-permissions-copy" id="cb-role-copy">
						<option value=""><?php echo hsc(KText::_('PERMISSIONS_CHOOSE_ROLE', 'Choose a role'));?></option>
						<?php foreach ($this->roles as $role) { ?><option value="<?php echo hsc($role->id);?>" data-permissions="<?php echo hsc($this->getCopyValue($role));?>"><?php echo hsc($role->title);?></option><?php } ?>
					</select>
					<div class="form-text"><?php echo hsc(KText::_('PERMISSIONS_COPY_TEXT', 'Nothing is saved before you press Save.'));?></div>
				</section>
			<?php } ?>
			<?php if ($this->hostUrl !== '') { ?><p><a href="<?php echo hsc($this->hostUrl);?>"><?php echo hsc(KText::_('PERMISSIONS_OPEN_HOST_ROLES', 'Open the permissions of your website for CBX'));?></a></p><?php } ?>
		</aside>
	</div>
</form>
