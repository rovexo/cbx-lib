<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Give somebody access: an invitation for somebody new, or the page of somebody with an account.
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$pickerUrl = ConfigboxBackOfficeAccounts::areSeparate() ? ConfigboxBackOfficeAccounts::getSearchUrl() : KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=accounts&output_mode=view_only', false);
$type = $this->hasOneRolePerPerson ? 'radio' : 'checkbox';
?>
<p class="cb-permissions-back"><a href="<?php echo hsc($this->getUrl('people'));?>"><span aria-hidden="true">‹</span> <?php echo hsc(KText::_('PERMISSIONS_TAB_PEOPLE', 'People'));?></a></p>
<h1 class="cb-permissions-title"><?php echo hsc(KText::_('PERMISSIONS_GIVE_ACCESS', 'Give somebody access'));?></h1>
<div class="cb-key-page">
	<div>
		<fieldset class="mb-3 cb-permissions-who">
			<legend><?php echo hsc(KText::_('PERMISSIONS_INVITE_WHO', 'Who?'));?></legend>
			<div class="form-check mb-2">
				<input class="form-check-input" type="radio" name="who" id="cb-who-new" value="new" checked="checked"<?php echo $this->mayInvite ? '' : ' disabled="disabled"';?> />
				<label class="form-check-label" for="cb-who-new"><?php echo hsc(KText::_('PERMISSIONS_INVITE_NEW', 'Somebody new'));?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('PERMISSIONS_INVITE_NEW_TEXT', 'They get an e-mail with a link and set up their account themselves.'));?></span></label>
			</div>
			<div class="form-check">
				<input class="form-check-input" type="radio" name="who" id="cb-who-account" value="account"<?php echo $this->mayInvite ? '' : ' checked="checked"';?> />
				<label class="form-check-label" for="cb-who-account"><?php echo hsc(KText::_('PERMISSIONS_INVITE_ACCOUNT', 'Somebody with an account'));?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('PERMISSIONS_INVITE_ACCOUNT_TEXT', 'Search all accounts of the website, customers included.'));?></span></label>
			</div>
		</fieldset>
		<div class="cb-permissions-give" data-person-url="<?php echo hsc($this->getUrl('person', '&person='));?>"<?php echo $this->mayInvite ? ' hidden="hidden"' : '';?>>
			<label class="form-label" for="cb-permissions-give"><?php echo hsc(KText::_('PERMISSIONS_GIVE_ACCESS_PICK', 'Name or e-mail'));?></label>
			<select class="form-select" id="cb-permissions-give" data-picker-search-url="<?php echo hsc($pickerUrl);?>" data-picker-min-chars="0"><option value=""><?php echo hsc(KText::_('PERMISSIONS_INVITE_CHOOSE', 'Choose the account'));?></option></select>
			<p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_INVITE_ACCOUNT_NEXT', 'You choose the roles on the next page.'));?></p>
		</div>
		<?php if ($this->mayInvite) { ?>
			<form method="post" action="<?php echo hsc($this->getUrl('people'));?>" class="cb-permissions-form cb-permissions-invite" data-task="invite">
				<div class="cb-permissions-fields">
					<div><label class="form-label" for="cb-invite-first"><?php echo hsc(KText::_('PERMISSIONS_FIRST_NAME', 'First name'));?></label><input type="text" class="form-control" id="cb-invite-first" name="first_name" maxlength="120" autocomplete="off" required="required" /></div>
					<div><label class="form-label" for="cb-invite-last"><?php echo hsc(KText::_('PERMISSIONS_LAST_NAME', 'Last name'));?></label><input type="text" class="form-control" id="cb-invite-last" name="last_name" maxlength="120" autocomplete="off" required="required" /></div>
					<div><label class="form-label" for="cb-invite-email"><?php echo hsc(KText::_('PERMISSIONS_EMAIL', 'E-mail'));?></label><input type="email" class="form-control" id="cb-invite-email" name="email" maxlength="255" autocomplete="off" required="required" /><p class="form-text"><?php echo hsc(KText::_('PERMISSIONS_INVITE_EMAIL_TEXT', 'If an account with this address exists, it gets the roles at once and an e-mail says so.'));?></p></div>
					<?php if (count($this->languages) > 1) { ?>
						<div><label class="form-label" for="cb-invite-language"><?php echo hsc(KText::_('PERMISSIONS_INVITE_LANGUAGE', 'Language of the invitation'));?></label>
							<select class="form-select<?php echo (count($this->languages) > 10) ? ' chosen-dropdown' : '';?>" id="cb-invite-language" name="language_tag"><?php foreach ($this->languages as $tag => $label) { ?><option value="<?php echo hsc($tag);?>"<?php echo ($tag === KText::getLanguageTag()) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option><?php } ?></select></div>
					<?php } ?>
				</div>
				<div class="mb-4"><label class="form-label" for="cb-invite-note"><?php echo hsc(KText::_('PERMISSIONS_INVITE_NOTE', 'Note in the e-mail (optional)'));?></label><textarea class="form-control" id="cb-invite-note" name="note" rows="3" maxlength="2000"></textarea></div>
				<fieldset class="mb-4 cb-permissions-invite-roles">
					<legend><?php echo hsc(KText::_('PERMISSIONS_INVITE_ROLES', 'What will they do?'));?></legend>
					<div class="cb-permissions-fields">
						<?php foreach ($this->roles as $role) { $id = 'cb-invite-role-'.$role->id; ?>
							<div class="form-check">
								<input class="form-check-input" type="<?php echo $type;?>" name="roles[]" value="<?php echo hsc($role->id);?>" id="<?php echo hsc($id);?>"<?php echo in_array((string) $role->id, $this->personRoleIds, true) ? ' checked="checked"' : '';?> />
								<label class="form-check-label" for="<?php echo hsc($id);?>"><?php echo hsc($role->title);?><?php $purpose = $this->explain($role); if ($purpose !== '') { ?><span class="form-text d-block mt-0"><?php echo hsc($purpose);?></span><?php } ?></label>
							</div>
						<?php } ?>
					</div>
				</fieldset>
				<?php $this->buttonLabel = KText::_('PERMISSIONS_INVITE_SEND', 'Send invitation'); $this->renderView('buttons');?>
			</form>
		<?php } ?>
	</div>
	<aside>
		<?php if ($this->mayInvite) { ?>
			<section class="cb-permissions-card">
				<h2><?php echo hsc(KText::_('PERMISSIONS_WHAT_HAPPENS', 'What happens'));?></h2>
				<ol class="cb-permissions-steps">
					<li><?php echo hsc(sprintf(KText::_('PERMISSIONS_INVITE_STEP_MAIL', 'The person gets an e-mail with your note and a link. The link works once, for %d days.'), $this->validDays));?></li>
					<li><?php echo hsc($this->securityText);?></li>
					<li><?php echo hsc(KText::_('PERMISSIONS_INVITE_STEP_ACCOUNT', 'Only then the account is made and gets the roles.'));?></li>
					<li><?php echo hsc(KText::_('PERMISSIONS_INVITE_STEP_TOLD', 'You get an e-mail when it is done. Until then you can send the invitation again or withdraw it.'));?></li>
				</ol>
			</section>
		<?php } ?>
		<section class="cb-permissions-card">
			<h2><?php echo hsc(KText::_('PERMISSIONS_WHO_CAN', 'Who can do this'));?></h2>
			<p><?php echo hsc(KText::_('PERMISSIONS_INVITE_WHO_CAN', 'People who may add users in the user administration of your website.'));?></p>
		</section>
	</aside>
</div>
