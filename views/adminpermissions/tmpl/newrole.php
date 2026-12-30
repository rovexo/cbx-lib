<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getUrl());?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('PERMISSIONS_TITLE', 'Permissions'));?></a></p>
<h1 class="cb-permissions-title"><?php echo hsc(KText::_('PERMISSIONS_NEW_ROLE', 'New role'));?></h1>
<form method="post" action="<?php echo hsc($this->getUrl());?>" class="cb-permissions-form cb-permissions-narrow" data-task="addRole">
	<?php if ($this->missingRoles) { ?>
		<fieldset class="mb-4 cb-permissions-ready">
			<legend><?php echo hsc(KText::_('PERMISSIONS_START_WITH', 'Start with'));?></legend>
			<?php foreach ($this->missingRoles as $key => $ready) { ?>
				<div class="form-check mb-2">
					<input class="form-check-input" type="radio" name="ready" id="cb-ready-<?php echo hsc($key);?>" value="<?php echo hsc($key);?>" />
					<label class="form-check-label" for="cb-ready-<?php echo hsc($key);?>"><?php echo hsc($ready->title);?><span class="form-text d-block mt-0"><?php echo hsc($ready->purpose);?></span></label>
				</div>
			<?php } ?>
			<div class="form-check">
				<input class="form-check-input" type="radio" name="ready" id="cb-ready-own" value="" checked="checked" />
				<label class="form-check-label" for="cb-ready-own"><?php echo hsc(KText::_('PERMISSIONS_OWN_ROLE', 'A role of your own'));?></label>
			</div>
		</fieldset>
	<?php } ?>
	<div class="cb-permissions-own">
		<div class="mb-3">
			<label class="form-label" for="cb-role-title"><?php echo hsc(KText::_('PERMISSIONS_ROLE_NAME', 'Name'));?></label>
			<input type="text" class="form-control" id="cb-role-title" name="title" maxlength="100" />
		</div>
		<?php if (count($this->combinable) > 1) { ?>
			<fieldset class="mb-4 cb-permissions-combine">
				<legend><?php echo hsc(KText::_('PERMISSIONS_COMBINE', 'Everything these roles may do'));?></legend>
				<p class="form-text mt-0"><?php echo hsc(KText::_('PERMISSIONS_COMBINE_TEXT', 'For somebody who does the work of several roles: a person has one role on this website. The new role gets what the ticked roles have now, also outside CBX. Later changes to them do not reach it. Tick none for an empty role.'));?></p>
				<?php foreach ($this->combinable as $role) { ?>
					<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="combine[]" id="cb-combine-<?php echo hsc($role->id);?>" value="<?php echo hsc($role->id);?>" /><label class="form-check-label" for="cb-combine-<?php echo hsc($role->id);?>"><?php echo hsc($role->title);?></label></div>
				<?php } ?>
			</fieldset>
		<?php } ?>
		<fieldset class="mb-4 cb-permissions-place">
			<legend><?php echo hsc(KText::_('PERMISSIONS_WHERE', 'Where these people work'));?></legend>
			<div class="form-check"><input class="form-check-input" type="radio" name="place" id="cb-place-office" value="<?php echo hsc(\Rovexo\CbxCore\Framework\Platform\StaffRole::BACK_OFFICE);?>" checked="checked" /><label class="form-check-label" for="cb-place-office"><?php echo hsc(KText::_('PERMISSIONS_WHERE_OFFICE', 'In the back office'));?></label></div>
			<div class="form-check"><input class="form-check-input" type="radio" name="place" id="cb-place-website" value="<?php echo hsc(\Rovexo\CbxCore\Framework\Platform\StaffRole::WEBSITE);?>" /><label class="form-check-label" for="cb-place-website"><?php echo hsc(KText::_('PERMISSIONS_WHERE_WEBSITE', 'On the website only, to decide what waits for them'));?></label></div>
		</fieldset>
	</div>
	<?php $this->renderView('buttons');?>
</form>
