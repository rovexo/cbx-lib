<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The "Invite someone" dialog: header, form, footer - the content of a Bootstrap modal
 * (assets/javascript/invitations.js puts it there and sends it).
 *
 * Asks only what is needed. The company dropdown follows the kind (a sales partner's employee needs a
 * sales partner; a direct customer may have no company), and the role shows only for a direct
 * customer company - the script does both from the `data-type` of the options.
 *
 * @var $this ConfigboxViewInvitations
 */
$preset = $this->presetCompany;
$presetKind = $preset
	? (($preset->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) ? ConfigboxInvitationHelper::KIND_SALES_PARTNER : ConfigboxInvitationHelper::KIND_DIRECT_CUSTOMER)
	: ConfigboxInvitationHelper::KIND_SALES_PARTNER;
$hasPartners = (bool) array_filter($this->companies, function($company) { return $company['type'] === ConfigboxCommerce2Company::TYPE_SALES_PARTNER; });

if (!$preset && !$hasPartners) {
	$presetKind = ConfigboxInvitationHelper::KIND_DIRECT_CUSTOMER;
}

$currentLanguage = (string) KText::getLanguageTag();
?>
<form class="cb-invite-form" method="post"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>
      data-text-failed="<?php echo hsc(KText::_('COMMERCE2_COMPANY_ACTION_FAILED', 'That did not work - the server did not answer as expected. Reload the page and try again.'));?>"
      data-text-choose-partner="<?php echo hsc(KText::_('INVITATION_FIELD_COMPANY_CHOOSE', 'Choose the sales partner'));?>">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

	<div class="modal-header">
		<h5 class="modal-title cb-invite-title">
			<?php echo $preset ? sprintf(KText::_('INVITATION_FORM_TITLE_COMPANY', 'Invite a person to %s'), hsc($preset->company_name)) : KText::_('INVITATION_FORM_TITLE', 'Invite someone');?>
		</h5>
		<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Close'));?>"></button>
	</div>

	<div class="modal-body">

		<div class="alert alert-danger py-2 px-3 cb-invite-error" role="alert" data-form-issues-summary hidden></div>

		<div class="row g-3">

			<div class="col-12">
				<label class="form-label" for="cb-invite-email"><?php echo KText::_('INVITATION_FIELD_EMAIL', 'E-mail address');?></label>
				<input class="form-control" type="email" id="cb-invite-email" name="email" maxlength="255" required="required" autocomplete="off" data-msg-required="<?php echo hsc(KText::_('INVITATION_ERROR_EMAIL', 'Please enter the e-mail address of the person you are inviting.'));?>" />
				<div class="form-text"><?php echo KText::_('INVITATION_FIELD_EMAIL_HINT', 'The invitation goes here, and it is what they sign in with. Somebody who has an account already is added right away and told so.');?></div>
			</div>

			<div class="col-sm-6">
				<label class="form-label" for="cb-invite-first-name"><?php echo KText::_('INVITATION_FIELD_FIRST_NAME', 'First name');?></label>
				<input class="form-control" type="text" id="cb-invite-first-name" name="first_name" maxlength="120" required="required" autocomplete="off" data-msg-required="<?php echo hsc(KText::_('INVITATION_ERROR_FIRST_NAME', 'Please enter the first name of the person.'));?>" />
			</div>

			<div class="col-sm-6">
				<label class="form-label" for="cb-invite-last-name"><?php echo KText::_('INVITATION_FIELD_LAST_NAME', 'Last name');?></label>
				<input class="form-control" type="text" id="cb-invite-last-name" name="last_name" maxlength="120" required="required" autocomplete="off" data-msg-required="<?php echo hsc(KText::_('INVITATION_ERROR_LAST_NAME', 'Please enter the last name of the person.'));?>" />
			</div>

			<?php if (count($this->languages) > 1) { ?>
				<div class="col-sm-6">
					<label class="form-label" for="cb-invite-language"><?php echo KText::_('INVITATION_FIELD_LANGUAGE', 'Language of the e-mail');?></label>
					<select class="form-select" id="cb-invite-language" name="language_tag">
						<?php foreach ($this->languages as $tag => $name) { ?>
							<option value="<?php echo hsc($tag);?>"<?php echo ($tag === $currentLanguage) ? ' selected="selected"' : '';?>><?php echo hsc($name);?></option>
						<?php } ?>
					</select>
				</div>
			<?php } else { ?>
				<input type="hidden" name="language_tag" value="<?php echo hsc((string) key($this->languages));?>" />
			<?php } ?>

			<?php if ($preset) { ?>

				<input type="hidden" name="kind" value="<?php echo hsc($presetKind);?>" />
				<input type="hidden" name="company_id" value="<?php echo (int) $preset->id;?>" />

			<?php } else { ?>

				<div class="col-sm-6 cb-invite-kind">
					<label class="form-label" for="cb-invite-kind"><?php echo KText::_('INVITATION_FIELD_KIND', 'Who are you inviting?');?></label>
					<select class="form-select" id="cb-invite-kind" name="kind">
						<?php foreach ($this->kinds as $kind => $label) { ?>
							<option value="<?php echo hsc($kind);?>"<?php echo ($kind === $presetKind) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>

				<div class="col-12 cb-invite-company">
					<label class="form-label" for="cb-invite-company"><?php echo KText::_('INVITATION_FIELD_COMPANY', 'Company');?></label>
					<select class="form-select" id="cb-invite-company" name="company_id" data-msg-required="<?php echo hsc(KText::_('INVITATION_ERROR_PARTNER_NEEDED', 'Please choose the sales partner the person works for.'));?>">
						<option value="" data-type="choose"><?php echo KText::_('INVITATION_FIELD_COMPANY_CHOOSE', 'Choose the sales partner');?></option>
						<option value="0" data-type="none"><?php echo KText::_('INVITATION_FIELD_COMPANY_NONE', 'No company - a customer on their own');?></option>
						<?php foreach ($this->companies as $company) { ?>
							<option value="<?php echo (int) $company['id'];?>" data-type="<?php echo hsc($company['type']);?>"><?php echo hsc($company['name']);?></option>
						<?php } ?>
					</select>
					<div class="form-text cb-invite-no-partners" hidden><?php echo KText::_('INVITATION_FIELD_NO_PARTNERS', 'You have no sales partner yet. Add the company first, under Companies.');?></div>
				</div>

			<?php } ?>

			<div class="col-sm-6 cb-invite-role"<?php echo ($preset && $presetKind === ConfigboxInvitationHelper::KIND_DIRECT_CUSTOMER) ? '' : ' hidden';?>>
				<label class="form-label" for="cb-invite-role"><?php echo KText::_('INVITATION_FIELD_ROLE', 'Role in the company');?></label>
				<select class="form-select" id="cb-invite-role" name="role">
					<?php foreach ($this->roles as $role => $label) { ?>
						<option value="<?php echo hsc($role);?>"><?php echo hsc($label);?></option>
					<?php } ?>
				</select>
				<div class="form-text"><?php echo KText::_('INVITATION_FIELD_ROLE_HINT', 'A buyer orders within their limit, an approver releases orders above it, an administrator also manages the colleagues.');?></div>
			</div>

			<div class="col-12">
				<label class="form-label" for="cb-invite-note"><?php echo KText::_('INVITATION_FIELD_NOTE', 'Personal note');?> <span class="text-body-secondary"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
				<textarea class="form-control" id="cb-invite-note" name="note" rows="3" maxlength="2000"></textarea>
				<div class="form-text"><?php echo KText::_('INVITATION_FIELD_NOTE_HINT', 'Goes into the e-mail as you write it.');?></div>
			</div>

		</div>

	</div>

	<div class="modal-footer gap-2">
		<span class="me-auto text-body-secondary cb-invite-validity"><?php echo sprintf(KText::_('INVITATION_FORM_VALIDITY', 'The link in the e-mail works once, for %s days.'), (int) $this->validityDays);?></span>
		<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
		<button type="submit" class="btn btn-primary cb-invite-send">
			<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
			<span class="cb-invite-send-idle"><?php echo KText::_('INVITATION_FORM_SEND', 'Send invitation');?></span>
			<span class="cb-invite-send-busy d-none"><?php echo KText::_('INVITATION_FORM_SENDING', 'Sending…');?></span>
		</button>
	</div>

</form>
