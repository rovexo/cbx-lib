<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Partner */

// The Company tab's "Accounts in this company" (ConfigboxCommerce2PartnerTeam): everybody sees who works
// for the company and their role; a supervisor also invites, changes roles, suspends, reactivates and
// takes colleagues out. The role form opens in a dialog (configbox/formmodal); the forms send by XHR
// (configbox/xhrforms), each button with its busy state.
$dash = '<span class="c2p-muted">&ndash;</span>';
?>
<section class="cb-card c2p-card commerce2-company-members commerce2-partner-colleagues">
	<h2><?php echo KText::_('COMMERCE2_COMPANY_MEMBERS', 'Accounts in this company');?></h2>
	<p class="c2p-muted commerce2-partner-visibility-note">
		<?php echo ($this->employeeVisibility === ConfigboxCommerce2PartnerTeam::VISIBILITY_OWN)
			? KText::_('PARTNER_TEAM_NOTE_OWN', 'Employees see the quotes and orders they raised themselves. Supervisors see all quotes and orders of the company, and look after the accounts. Everybody sees all customers.')
			: KText::_('PARTNER_TEAM_NOTE_ALL', 'Everybody sees all quotes, orders and customers of the company. Supervisors also look after the accounts.');?>
	</p>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-company-members-table commerce2-partner-colleagues-table">
			<thead>
				<tr>
					<th><?php echo KText::_('Name');?></th>
					<th><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></th>
					<th><?php echo KText::_('PARTNER_TEAM_LAST_SIGN_IN', 'Last sign-in');?></th>
					<th class="num"><?php echo KText::_('PARTNER_TEAM_DOCUMENTS', 'Quotes and orders');?></th>
					<?php if ($this->isSupervisor) { ?><th><span class="visually-hidden"><?php echo KText::_('PARTNER_TEAM_ACTIONS', 'Actions');?></span></th><?php } ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->colleagues as $colleague) {
					$id = (int) $colleague->party_id;
					$isSelf = ($id === (int) $this->partyId);
					$isSuspended = !empty($colleague->suspended_at);
					$name = (string) $colleague->display_name; ?>
					<tr class="commerce2-company-member-row commerce2-partner-colleague-row<?php echo $isSuspended ? ' is-suspended' : '';?>" data-member-id="<?php echo $id;?>" data-role="<?php echo hsc($colleague->role);?>">
						<td>
							<strong class="commerce2-company-member-name"><?php echo hsc($name);?></strong><?php if ($isSelf) { ?> <span class="c2p-muted">(<?php echo KText::_('COMMERCE2_CUSTOMER_BY_YOU', 'You');?>)</span><?php } ?>
							<div class="c2p-muted commerce2-company-member-email"><?php echo hsc((string) $colleague->email);?></div>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_ROLE', 'Role'));?>">
							<span class="cb-badge c2p-badge<?php echo ($colleague->role === ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR) ? '' : ' cb-badge-quiet';?> commerce2-partner-colleague-role"><?php echo hsc($this->roles[$colleague->role]);?></span>
							<?php if ($isSuspended) { ?>
								<span class="cb-badge cb-badge-quiet c2p-badge commerce2-company-member-suspended" title="<?php echo hsc(KText::_('PARTNER_TEAM_SUSPENDED_HINT', 'Cannot sign in, and their API keys and AI agents do not work, until a supervisor reactivates the account.'));?>"><?php echo KText::_('COMMERCE2_COMPANY_SUSPENDED', 'Suspended');?></span>
							<?php } ?>
						</td>
						<td class="commerce2-partner-colleague-last-sign-in" data-label="<?php echo hsc(KText::_('PARTNER_TEAM_LAST_SIGN_IN', 'Last sign-in'));?>"><?php echo ($colleague->last_sign_in !== '') ? hsc(KenedoTimeHelper::getFormatted($colleague->last_sign_in)) : $dash;?></td>
						<td class="num commerce2-partner-colleague-documents" data-label="<?php echo hsc(KText::_('PARTNER_TEAM_DOCUMENTS', 'Quotes and orders'));?>" data-quotes="<?php echo (int) $colleague->quotes;?>" data-orders="<?php echo (int) $colleague->orders;?>">
							<?php $what = ConfigboxCommerce2Mandate::describeCounts(array('quotes' => $colleague->quotes, 'orders' => $colleague->orders));
							echo ($what !== '') ? hsc($what) : $dash;?>
						</td>
						<?php if ($this->isSupervisor) { ?>
							<td class="c2p-actions">
								<?php if (!$isSelf) { ?>
									<?php // Opens in a dialog (configbox/formmodal); without the script it leads to the form on the page. ?>
									<a class="button-commerce2-partner-edit-colleague" href="<?php echo hsc($this->colleagueEditUrls[$id]);?>" data-form-modal="commerce2-partner-colleague-form" data-modal-cancel="<?php echo hsc(KText::_('Cancel'));?>" aria-haspopup="dialog"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('PARTNER_TEAM_CHANGE_ROLE', 'Change role');?></a>
									<?php if ($isSuspended) { ?>
										<form method="post" action="<?php echo hsc($this->urlColleagueReactivate);?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('colleague-reactivate-'.$id, sprintf(KText::_('COMMERCE2_COMPANY_REACTIVATE_CONFIRM', 'Reactivate %s? They can sign in again, and their API keys and AI agents work again.'), $name));?>>
											<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
											<input type="hidden" name="colleague_party_id" value="<?php echo $id;?>" />
											<button type="submit" class="cb-link button-commerce2-partner-reactivate"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_COMPANY_REACTIVATE', 'Reactivate');?></button>
										</form>
									<?php } else { ?>
										<form method="post" action="<?php echo hsc($this->urlColleagueSuspend);?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('colleague-suspend-'.$id, sprintf(KText::_('COMMERCE2_COMPANY_SUSPEND_CONFIRM', 'Suspend %s? They are signed out and cannot sign in, and their API keys and AI agents stop working - until you reactivate the account. Nothing is deleted.'), $name));?>>
											<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
											<input type="hidden" name="colleague_party_id" value="<?php echo $id;?>" />
											<button type="submit" class="cb-link button-commerce2-partner-suspend"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_COMPANY_SUSPEND', 'Suspend');?></button>
										</form>
									<?php } ?>
									<form method="post" action="<?php echo hsc($this->urlColleagueRemove);?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('colleague-remove-'.$id, $this->colleagueRemoveConfirms[$id]);?>>
										<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
										<input type="hidden" name="colleague_party_id" value="<?php echo $id;?>" />
										<button type="submit" class="cb-link button-commerce2-partner-remove-colleague"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_COMPANY_REMOVE_PERSON', 'Remove');?></button>
									</form>
								<?php } ?>
							</td>
						<?php } ?>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>

	<?php if (!$this->isSupervisor) { ?>
		<p class="c2p-muted commerce2-partner-colleagues-hint"><?php echo KText::_('PARTNER_TEAM_HINT_EMPLOYEE', 'A colleague needs access, or somebody left? Your company\'s supervisor looks after the accounts - or ask us.');?></p>
	<?php } ?>

	<?php if ($this->isSupervisor && $this->openInvitations) { ?>
		<h3 class="c2p-facts-heading"><?php echo KText::_('PARTNER_TEAM_OPEN_INVITATIONS', 'Invitations not accepted yet');?></h3>
		<ul class="c2p-people commerce2-partner-open-invitations">
			<?php foreach ($this->openInvitations as $invitation) { ?>
				<li class="commerce2-partner-open-invitation" data-invitation-id="<?php echo (int) $invitation->id;?>">
					<strong><?php echo hsc($invitation->display_name !== '' ? $invitation->display_name : $invitation->email);?></strong>
					<span class="c2p-muted"><?php echo hsc($invitation->email);?> &middot; <?php echo hsc(sprintf(KText::_('PARTNER_TEAM_INVITATION_VALID_UNTIL', 'link works until %s'), KenedoTimeHelper::getFormatted($invitation->expires_at, 'date')));?></span>
					<form method="post" action="<?php echo hsc($this->urlInvitationWithdraw);?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('invitation-withdraw-'.(int) $invitation->id, sprintf(KText::_('PARTNER_TEAM_WITHDRAW_CONFIRM', 'Withdraw the invitation to %s? Its link stops working.'), $invitation->email));?>>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="invitation_id" value="<?php echo (int) $invitation->id;?>" />
						<button type="submit" class="cb-link button-commerce2-partner-withdraw-invitation"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('PARTNER_TEAM_WITHDRAW', 'Withdraw');?></button>
					</form>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
</section>

<?php if ($this->isSupervisor) { ?>

	<?php if ($this->editColleague) {
		// A colleague's role - what the row's "Change role" opens in a dialog.
		$edit = $this->editColleague; ?>
		<form method="post" action="<?php echo hsc($this->urlColleagueRole);?>" class="cb-card c2p-card c2p-form commerce2-partner-colleague-form is-wanted is-editing" id="commerce2-partner-colleague-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('colleague-role');?>>
			<h2><?php echo hsc(sprintf(KText::_('PARTNER_TEAM_ROLE_FORM_TITLE', 'Role of %s'), $edit->display_name));?></h2>
			<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<input type="hidden" name="colleague_party_id" value="<?php echo (int) $edit->party_id;?>" />
			<div class="c2p-grid">
				<div class="c2p-field c2p-col-12 commerce2-company-member-editing">
					<strong><?php echo hsc($edit->display_name);?></strong> <span class="c2p-muted"><?php echo hsc((string) $edit->email);?></span>
				</div>
				<div class="c2p-field c2p-col-6">
					<label for="commerce2-partner-colleague-role"><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></label>
					<span class="cb-select">
						<select class="cb-field" id="commerce2-partner-colleague-role" name="colleague_role">
							<?php foreach ($this->roles as $role => $label) { ?>
								<option value="<?php echo hsc($role);?>"<?php echo ($edit->role === $role) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
						<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
					</span>
				</div>
			</div>
			<?php $this->renderView('colleague_roles_help'); ?>
			<div class="c2p-form-actions">
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-partner-save-role"><?php echo KText::_('Save');?></button>
				<a class="cb-btn cb-btn-outline button-commerce2-partner-cancel-role" href="<?php echo hsc(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company'), false));?>"><?php echo KText::_('Cancel');?></a>
			</div>
		</form>
	<?php } ?>

	<?php // Invite a colleague: an e-mail with a link; somebody with a shop account joins with it after accepting. ?>
	<form method="post" action="<?php echo hsc($this->urlColleagueInvite);?>" class="cb-card c2p-card c2p-form commerce2-partner-invite-form<?php echo $this->showInviteForm ? ' is-wanted' : '';?>" id="commerce2-partner-invite-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('colleague-invite');?>>
		<h2><?php echo KText::_('PARTNER_TEAM_INVITE_TITLE', 'Invite a colleague');?></h2>
		<p class="c2p-muted c2p-form-intro">
			<?php echo ConfigboxCommerce2PartnerTeam::invitesNeedApproval()
				? KText::_('PARTNER_TEAM_INVITE_INTRO_APPROVAL', 'Your colleague gets an e-mail with a link. With it they set up their account - or accept with the account they have in our shop already. We then check the request and let them in.')
				: KText::_('PARTNER_TEAM_INVITE_INTRO', 'Your colleague gets an e-mail with a link. With it they set up their account - or accept with the account they have in our shop already - and they are in.');?>
		</p>
		<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<div class="c2p-grid">
			<div class="c2p-field c2p-col-6 is-required">
				<label for="commerce2-partner-invite-first-name"><?php echo KText::_('INVITATION_FIELD_FIRST_NAME', 'First name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
				<input type="text" id="commerce2-partner-invite-first-name" name="colleague_first_name" required="required" autocomplete="off" />
			</div>
			<div class="c2p-field c2p-col-6 is-required">
				<label for="commerce2-partner-invite-last-name"><?php echo KText::_('INVITATION_FIELD_LAST_NAME', 'Last name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
				<input type="text" id="commerce2-partner-invite-last-name" name="colleague_last_name" required="required" autocomplete="off" />
			</div>
			<div class="c2p-field c2p-col-6 is-required">
				<label for="commerce2-partner-invite-email"><?php echo KText::_('Email');?> <span class="c2p-required" aria-hidden="true">*</span></label>
				<input type="email" id="commerce2-partner-invite-email" name="colleague_email" required="required" autocomplete="off" />
			</div>
			<div class="c2p-field c2p-col-6">
				<label for="commerce2-partner-invite-role"><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></label>
				<span class="cb-select">
					<select class="cb-field" id="commerce2-partner-invite-role" name="colleague_role">
						<?php foreach ($this->roles as $role => $label) { ?>
							<option value="<?php echo hsc($role);?>"<?php echo ($role === ConfigboxCommerce2PartnerTeam::ROLE_EMPLOYEE) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
				</span>
			</div>
			<div class="c2p-field c2p-col-12">
				<label for="commerce2-partner-invite-note"><?php echo KText::_('PARTNER_TEAM_INVITE_NOTE', 'A few words in the e-mail');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
				<textarea id="commerce2-partner-invite-note" name="colleague_note" rows="2"></textarea>
			</div>
		</div>
		<?php $this->renderView('colleague_roles_help'); ?>
		<div class="c2p-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary button-commerce2-partner-send-invitation"><?php echo KText::_('PARTNER_TEAM_INVITE_SEND', 'Send the invitation');?></button>
		</div>
	</form>

<?php } ?>
