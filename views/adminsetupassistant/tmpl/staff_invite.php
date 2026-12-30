<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "Invite somebody" (step Your staff): name, e-mail address, roles and a note, then task inviteStaff.
 * Submitted like part groups_dialog; the step is shown anew with the person in its list.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$type = $this->staffOneRole ? 'radio' : 'checkbox';
?>
<div class="modal fade cb-sa-dialog cb-sa-staff-dialog" id="cb-sa-staff-dialog" tabindex="-1" aria-labelledby="cb-sa-staff-dialog-title" aria-hidden="true">
	<div class="modal-dialog modal-lg">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-staff-dialog-title"><?php echo KText::_('SETUP_STAFF_INVITE', 'Invite somebody');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<div class="cb-sa-staff-fields">
					<?php foreach (array(
						'first_name' => array(KText::_('PERMISSIONS_FIRST_NAME', 'First name'), 'text', 120),
						'last_name' => array(KText::_('PERMISSIONS_LAST_NAME', 'Last name'), 'text', 120),
						'email' => array(KText::_('PERMISSIONS_EMAIL', 'E-mail'), 'email', 255),
					) as $name => $field) { ?>
						<div class="cb-sa-dialog-field" data-property="<?php echo hsc($name);?>">
							<label class="form-label" for="cb-sa-staff-<?php echo hsc($name);?>"><?php echo hsc($field[0]);?></label>
							<input type="<?php echo hsc($field[1]);?>" class="form-control" id="cb-sa-staff-<?php echo hsc($name);?>" name="<?php echo hsc($name);?>" value="" maxlength="<?php echo (int) $field[2];?>" autocomplete="off">
							<div class="cb-sa-field-error text-danger" role="alert"></div>
						</div>
					<?php } ?>
					<?php if (count($this->staffLanguages) > 1) { ?>
						<div class="cb-sa-dialog-field" data-property="language_tag">
							<label class="form-label" for="cb-sa-staff-language"><?php echo KText::_('PERMISSIONS_INVITE_LANGUAGE', 'Language of the invitation');?></label>
							<select class="form-select<?php echo (count($this->staffLanguages) > 10) ? ' chosen-dropdown' : '';?>" id="cb-sa-staff-language" name="language_tag"><?php foreach ($this->staffLanguages as $tag => $label) { ?><option value="<?php echo hsc($tag);?>"<?php echo ((string) $tag === KText::getLanguageTag()) ? ' selected' : '';?>><?php echo hsc($label);?></option><?php } ?></select>
							<div class="cb-sa-field-error text-danger" role="alert"></div>
						</div>
					<?php } ?>
				</div>
				<fieldset class="cb-sa-dialog-field cb-sa-staff-choose" data-property="roles">
					<legend class="form-label"><?php echo KText::_('PERMISSIONS_INVITE_ROLES', 'What will they do?');?></legend>
					<div class="cb-sa-staff-fields">
						<?php foreach ($this->staffRoles as $choice) { $id = 'cb-sa-staff-role-'.$choice['role']->id; ?>
							<div class="form-check">
								<input class="form-check-input" type="<?php echo $type;?>" name="roles[<?php echo $this->staffOneRole ? 'one' : hsc($choice['role']->id);?>]" value="<?php echo hsc($choice['role']->id);?>" id="<?php echo hsc($id);?>">
								<label class="form-check-label" for="<?php echo hsc($id);?>"><?php echo hsc($choice['role']->title);?><?php if ($choice['purpose'] !== '') { ?><span class="form-text d-block mt-0"><?php echo hsc($choice['purpose']);?></span><?php } ?></label>
							</div>
						<?php } ?>
					</div>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</fieldset>
				<div class="cb-sa-dialog-field" data-property="note">
					<label class="form-label" for="cb-sa-staff-note"><?php echo KText::_('PERMISSIONS_INVITE_NOTE', 'Note in the e-mail (optional)');?></label>
					<textarea class="form-control" id="cb-sa-staff-note" name="note" rows="2" maxlength="2000"></textarea>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</div>
				<?php if ($this->staffAsksForPassword) { ?>
					<div class="cb-sa-dialog-field" data-property="password">
						<label class="form-label" for="cb-sa-staff-password"><?php echo KText::_('PERMISSIONS_PASSWORD', 'Your password');?></label>
						<input type="password" class="form-control" id="cb-sa-staff-password" name="password" value="" autocomplete="current-password">
						<div class="cb-sa-field-error text-danger" role="alert"></div>
					</div>
				<?php } ?>
				<p class="cb-sa-note"><?php echo hsc(sprintf(KText::_('SETUP_STAFF_MAIL', 'They get an e-mail with a link that works once, for %d days, and choose their own password.'), $this->staffValidDays));?></p>
				<div class="alert alert-danger cb-sa-dialog-error" role="alert" hidden></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-dialog-submit" data-task="inviteStaff" data-show-again="1">
					<span class="cb-sa-idle"><?php echo KText::_('PERMISSIONS_INVITE_SEND', 'Send invitation');?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('INVITATION_FORM_SENDING', 'Sending…');?></span>
				</button>
			</div>
		</div>
	</div>
</div>
