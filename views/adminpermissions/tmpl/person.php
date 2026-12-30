<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$locked = !$this->mayEditPeople;
$type = $this->hasOneRolePerPerson ? 'radio' : 'checkbox';
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getUrl('people'));?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('PERMISSIONS_TAB_PEOPLE', 'People'));?></a></p>
<form method="post" action="<?php echo hsc($this->getUrl('people'));?>" class="cb-permissions-form" data-task="storePerson">
	<input type="hidden" name="person" value="<?php echo (int) $this->person->id;?>" />
	<input type="hidden" name="fingerprint" value="<?php echo hsc($this->person->fingerprint);?>" />
	<h1 class="cb-permissions-title"><?php echo hsc($this->person->name);?><?php if ($this->person->isBlocked) { ?> <span class="badge text-bg-warning"><?php echo hsc(KText::_('PERMISSIONS_BLOCKED', 'Blocked'));?></span><?php } ?></h1>
	<div class="cb-key-page">
		<div>
			<?php $this->renderView('needs');?>
			<section class="cb-permissions-roles">
				<h2><?php echo hsc(KText::_('PERMISSIONS_TAB_ROLES', 'Roles'));?></h2>
				<p class="form-text"><?php echo hsc($this->hasOneRolePerPerson ? KText::_('PERMISSIONS_ONE_ROLE_ONLY', 'A person has one role on this website.') : KText::_('PERMISSIONS_ROLES_ADD_UP', 'Rights of several roles add up.'));?></p>
				<?php if ($this->person->isFull) { ?><p class="alert alert-info"><?php echo hsc(KText::_('PERMISSIONS_PERSON_FULL', 'Full administrator of the website: may do everything, whatever is ticked here.'));?></p><?php } ?>
				<?php foreach ($this->roles as $role) { $id = 'cb-person-role-'.$role->id; ?>
					<div class="form-check mb-2">
						<input class="form-check-input" type="<?php echo $type;?>" name="roles[]" value="<?php echo hsc($role->id);?>" id="<?php echo hsc($id);?>"<?php echo in_array((string) $role->id, $this->personRoleIds, true) ? ' checked="checked"' : '';?><?php echo $locked ? ' disabled="disabled"' : '';?> />
						<label class="form-check-label" for="<?php echo hsc($id);?>"><?php echo hsc($role->title);?><?php $purpose = $this->explain($role); if ($purpose !== '') { ?><span class="form-text d-block mt-0"><?php echo hsc($purpose);?></span><?php } ?></label>
					</div>
				<?php } ?>
				<?php if ($this->hasOneRolePerPerson && $this->mayEditRoles && !$locked) { ?><p class="form-text"><a href="<?php echo hsc($this->getUrl('newrole'));?>"><?php echo hsc(KText::_('PERMISSIONS_COMBINE_LINK', 'Make one role that holds several'));?></a></p><?php } ?>
			</section>
			<div class="mt-3"><?php if (!$locked) { $this->renderView('buttons'); } ?></div>
			<?php if (!$this->person->isFull) { ?>
				<section class="mt-4 cb-permissions-adds">
					<h2><?php echo hsc(KText::_('PERMISSIONS_ADDS_UP', 'What that adds up to'));?></h2>
					<?php if ($this->isRegional) { ?><p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_OWN_PARTNERS_ONLY', 'For their own sales partners only'));?></p><?php } ?>
					<?php if ($this->adds['lines']) { ?>
						<div class="table-responsive"><table class="table align-middle cb-permissions-list">
							<thead><tr><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_AREA_OR_RIGHT', 'Area or right'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_MAY', 'May'));?></th><th scope="col"><?php echo hsc(KText::_('PERMISSIONS_COMES_FROM', 'Comes from'));?></th></tr></thead>
							<tbody><?php foreach ($this->adds['lines'] as $line) { ?><tr><th scope="row"><?php echo hsc($line['label']);?></th><td><span class="cb-permissions-level is-<?php echo hsc($line['level']);?>"><?php echo hsc($line['text']);?></span></td><td><?php echo hsc($line['from']);?></td></tr><?php } ?></tbody>
						</table></div>
					<?php } ?>
					<?php if ($this->adds['missing']) { ?><p class="form-text"><?php echo hsc(sprintf(KText::_('PERMISSIONS_NOT_LISTED', 'Not shown to this person: %s.'), implode(', ', $this->adds['missing'])));?></p><?php } ?>
				</section>
			<?php } ?>
		</div>
		<aside>
			<?php if ($this->keys) { ?>
				<section class="cb-permissions-card">
					<h2><?php echo hsc(KText::_('PERMISSIONS_KEYS', 'Keys'));?></h2>
					<?php foreach ($this->keys as $key) { ?><div class="cb-permissions-key"><p class="mb-2"><strong><?php echo hsc($key->string('name'));?></strong><span class="form-text d-block mt-0"><?php echo hsc($key->string('last_used') !== '' ? sprintf(KText::_('PERMISSIONS_KEY_LAST_USED', 'Last used %s'), KenedoTimeHelper::getFormatted($key->string('last_used'))) : KText::_('PERMISSIONS_KEY_NEVER_USED', 'Never used'));?></span></p><?php if ($this->mayEndKeys()) { ?><p><button type="button" class="btn btn-sm btn-outline-danger cb-permissions-key-revoke" data-id="<?php echo $key->int('id');?>" aria-label="<?php echo hsc(KText::_('API_KEYS_REVOKE_CONFIRM', 'Revoke').': '.$key->string('name'));?>"><span class="spinner-border spinner-border-sm" aria-hidden="true" hidden></span> <?php echo hsc(KText::_('API_KEYS_REVOKE_CONFIRM', 'Revoke'));?></button></p><?php } ?></div><?php } ?>
					<p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_KEYS_TEXT', 'A personal key never does more than this person may.'));?></p>
					<?php if ($this->maySeeKeys()) { ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminapitokens', false));?>"><?php echo hsc(KText::_('PERMISSIONS_TO_KEYS', 'Open Keys'));?></a><?php } ?>
				</section>
			<?php } ?>
			<?php if (!$this->isRegional) { ?>
				<section class="cb-permissions-card">
					<h2><?php echo hsc(KText::_('PERMISSIONS_AI', 'AI assistants'));?></h2>
					<p><?php echo hsc(KText::_('PERMISSIONS_AI_TEXT', 'The back-office assistant and a connected Claude app never do more than this person may.'));?></p>
				</section>
			<?php } ?>
			<?php $this->renderView('helprequest'); ?>
			<?php if ($this->signInWays || $this->mayReset) { ?>
				<section class="cb-permissions-card cb-permissions-signin">
					<h2><?php echo hsc(KText::_('ACCOUNT_SECURITY_SETTINGS_TITLE', 'Sign-in security'));?></h2>
					<?php if ($this->signInWays) { ?><p><?php echo hsc(implode(', ', $this->signInWays));?></p><?php } ?>
					<?php if ($this->mayReset) { ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc($this->getUrl('reset', '&person='.$this->person->id));?>"><?php echo hsc(KText::_('SIGNIN_RESET_OPEN', 'Reset sign-in'));?></a><?php } ?>
				</section>
			<?php } ?>
			<section class="cb-permissions-card">
				<h2><?php echo hsc(KText::_('PERMISSIONS_ACCOUNT', 'Account'));?></h2>
				<p><?php echo hsc($this->person->email);?></p>
				<p><?php echo hsc(KText::_('PERMISSIONS_ACCOUNT_TEXT', 'Name, password and blocking are set in the user administration of your website.'));?></p>
				<?php if ($this->hostUrl !== '') { ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc($this->hostUrl);?>"><?php echo hsc(KText::_('PERMISSIONS_OPEN_ACCOUNT', 'Open the account'));?></a><?php } ?>
			</section>
		</aside>
	</div>
</form>
