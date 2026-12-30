<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
?>
<div class="cb-permissions-top">
	<h1 class="cb-permissions-title"><?php echo hsc(KText::_('PERMISSIONS_TITLE', 'Permissions'));?></h1>
	<div class="cb-permissions-actions">
		<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('people'));?>"><?php echo hsc(KText::_('PERMISSIONS_CHECK_PERSON', 'Check a person'));?></a>
		<?php if ($this->mayEditRoles) { ?><a class="btn btn-primary" href="<?php echo hsc($this->getUrl('newrole'));?>"><?php echo hsc(KText::_('PERMISSIONS_NEW_ROLE', 'New role'));?></a><?php } ?>
	</div>
</div>
<?php $this->renderView('tabs');?>
<p class="cb-permissions-intro"><?php echo hsc($this->hasOneRolePerPerson ? KText::_('PERMISSIONS_ROLES_INTRO_ONE', 'A role says what somebody may do in CBX. A person has one role on this website. Choose a role to change it.') : KText::_('PERMISSIONS_ROLES_INTRO', 'A role says what somebody may do in CBX. A person can have several roles; their rights add up. Choose a role to change it.'));?></p>
<p class="cb-permissions-legend small">
	<span><span class="cb-permissions-level is-manage"><?php echo hsc(KText::_('PERMISSION_LEVEL_MANAGE', 'Manage'));?></span> <?php echo hsc(KText::_('PERMISSIONS_LEGEND_MANAGE', 'open and change'));?></span>
	<span><span class="cb-permissions-level is-view"><?php echo hsc(KText::_('PERMISSION_LEVEL_VIEW', 'View'));?></span> <?php echo hsc(KText::_('PERMISSIONS_LEGEND_VIEW', 'open and read'));?></span>
	<span><span class="cb-permissions-level">–</span> <?php echo hsc(KText::_('PERMISSIONS_LEGEND_NONE', 'not shown at all'));?></span>
</p>

<?php foreach (array(false, true) as $isRight) { ?>
	<h2><?php echo hsc($isRight ? KText::_('PERMISSIONS_SEPARATE_RIGHTS', 'Separate rights') : KText::_('PERMISSIONS_AREAS', 'Areas'));?></h2>
	<?php if ($isRight) { ?><p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_SEPARATE_RIGHTS_TEXT', 'Never included in Manage. You always give them on purpose.'));?></p><?php } ?>
	<div class="table-responsive cb-permissions-scroll">
		<table class="table align-middle cb-permissions-grid">
			<thead><tr>
				<th scope="col"><?php echo hsc($isRight ? KText::_('PERMISSIONS_RIGHT', 'Right') : KText::_('PERMISSIONS_AREA', 'Area'));?></th>
				<?php foreach ($this->roles as $role) { ?>
					<th scope="col"><?php if ($role->isFull) { echo hsc($role->title); } else { ?><a href="<?php echo hsc($this->getRoleUrl($role));?>"><?php echo hsc($role->title);?></a><?php } ?></th>
				<?php } ?>
			</tr></thead>
			<tbody>
				<?php foreach ($this->grid as $row) { if ($row['isRight'] !== $isRight) { continue; } ?>
					<tr>
						<th scope="row"><?php echo hsc($row['label']);?><span class="cb-permissions-covers"><?php echo hsc($row['text']);?></span></th>
						<?php foreach ($row['cells'] as $cell) { ?>
							<td><?php if ($cell['level'] !== '') { ?><span class="cb-permissions-level is-<?php echo hsc($cell['level']);?>"><?php echo hsc($cell['text']);?></span><?php } elseif ($cell['isDenied']) { ?><span class="cb-permissions-level is-denied"><?php echo hsc(KText::_('PERMISSIONS_DENIED', 'Closed'));?></span><?php } else { ?><span class="cb-permissions-level" aria-label="<?php echo hsc(KText::_('PERMISSION_LEVEL_NONE', 'None'));?>">–</span><?php } ?></td>
						<?php } ?>
					</tr>
				<?php } ?>
				<?php if ($isRight) { ?>
					<tr class="cb-permissions-count">
						<th scope="row"><?php echo hsc(KText::_('PERMISSIONS_PEOPLE', 'People'));?></th>
						<?php foreach ($this->roles as $role) { ?><td><?php echo (int) $role->people;?></td><?php } ?>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php } ?>
<p class="cb-permissions-card"><?php echo hsc(KText::_('PERMISSIONS_ROLES_NOTE', 'A role for regional sales managers covers their own sales partners only. The roles are kept in the user administration of your website: a change here is made there at the same moment, and the other way round.'));?></p>
