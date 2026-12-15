<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The invitations as a table - on its own file because it is rendered with the screen and again
 * after every filter change and every task (ConfigboxControllerInvitations::answer()).
 *
 * @var $this ConfigboxViewInvitations
 */
$badges = array(
	ConfigboxInvitationHelper::STATUS_SENT      => 'text-bg-primary',
	ConfigboxInvitationHelper::STATUS_OPENED    => 'text-bg-info',
	ConfigboxInvitationHelper::STATUS_ACCEPTED  => 'text-bg-success',
	ConfigboxInvitationHelper::STATUS_EXPIRED   => 'text-bg-warning',
	ConfigboxInvitationHelper::STATUS_WITHDRAWN => 'text-bg-secondary',
);
$isFiltered = (implode('', $this->filters) !== '');
?>
<?php if (!$this->invitations) { ?>

	<div class="card cb-invitations-empty">
		<div class="card-body text-body-secondary">
			<?php echo $isFiltered
				? KText::_('INVITATION_LIST_NONE_MATCH', 'No invitation matches. Change the filters to see more.')
				: KText::_('INVITATION_LIST_EMPTY', 'Nobody was invited yet. Use Invite someone to send the first invitation.');?>
		</div>
	</div>

<?php } else { ?>

	<div class="table-responsive">
	<table class="table align-middle cb-invitations-table">
		<thead>
			<tr>
				<th scope="col"><?php echo KText::_('INVITATION_COLUMN_PERSON', 'Person');?></th>
				<th scope="col"><?php echo KText::_('INVITATION_COLUMN_FOR', 'Invited to');?></th>
				<th scope="col"><?php echo KText::_('Status');?></th>
				<th scope="col"><?php echo KText::_('INVITATION_COLUMN_SENT', 'Sent');?></th>
				<th scope="col"><?php echo KText::_('INVITATION_COLUMN_BY', 'Invited by');?></th>
				<th scope="col" class="text-end"><span class="visually-hidden"><?php echo KText::_('INVITATION_COLUMN_ACTIONS', 'What you can do');?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($this->invitations as $invitation) {
				$id = (int) $invitation->id;
				$status = (string) $invitation->effective_status;
				$canResend = in_array($status, array(ConfigboxInvitationHelper::STATUS_SENT, ConfigboxInvitationHelper::STATUS_OPENED, ConfigboxInvitationHelper::STATUS_EXPIRED), true);
				$canWithdraw = in_array($status, array(ConfigboxInvitationHelper::STATUS_SENT, ConfigboxInvitationHelper::STATUS_OPENED, ConfigboxInvitationHelper::STATUS_EXPIRED), true);

				// A regional sales manager the store does not let invite people sees the list and no buttons.
				if (ConfigboxCommerce2ManagerScope::may('invite') == false) {
					$canResend = false;
					$canWithdraw = false;
				}
				?>
				<tr class="cb-invitation-row" data-invitation-id="<?php echo $id;?>" data-status="<?php echo hsc($status);?>" data-email="<?php echo hsc($invitation->email);?>">
					<td class="cb-invitation-person">
						<?php if (isset($this->customerUrls[$id])) { ?>
							<a class="ajax-target-link fw-semibold cb-invitation-customer" href="<?php echo hsc($this->customerUrls[$id]);?>"><?php echo hsc($invitation->display_name);?></a>
						<?php } else { ?>
							<span class="fw-semibold"><?php echo hsc($invitation->display_name);?></span>
						<?php } ?>
						<div class="text-body-secondary cb-invitation-email"><?php echo hsc($invitation->email);?></div>
					</td>
					<td class="cb-invitation-for">
						<?php if (!empty($invitation->company_id) && isset($this->companyUrls[(int) $invitation->company_id])) { ?>
							<a class="ajax-target-link cb-invitation-company" href="<?php echo hsc($this->companyUrls[(int) $invitation->company_id]);?>"><?php echo hsc($invitation->company_name);?></a>
						<?php } elseif (!empty($invitation->company_id)) { ?>
							<span class="text-body-secondary"><?php echo KText::_('INVITATION_COMPANY_GONE', 'A company that no longer exists');?></span>
						<?php } else { ?>
							<span class="cb-invitation-no-company"><?php echo KText::_('INVITATION_NO_COMPANY', 'A customer account of their own');?></span>
						<?php } ?>
						<div class="text-body-secondary cb-invitation-kind">
							<?php echo hsc(isset($this->kinds[$invitation->kind]) ? $this->kinds[$invitation->kind] : $invitation->kind);?>
							<?php if (!empty($invitation->role) && isset($this->roles[$invitation->role])) { ?> · <span class="cb-invitation-role"><?php echo hsc($this->roles[$invitation->role]);?></span><?php } ?>
						</div>
					</td>
					<td class="cb-invitation-status">
						<span class="badge <?php echo isset($badges[$status]) ? $badges[$status] : 'text-bg-secondary';?> cb-invitation-status-badge"><?php echo hsc(isset($this->statuses[$status]) ? $this->statuses[$status] : $status);?></span>
						<div class="text-body-secondary cb-invitation-status-note">
							<?php if ($status === ConfigboxInvitationHelper::STATUS_ACCEPTED && (int) $invitation->existing_account === 1 && empty($invitation->opened_at)) { ?>
								<?php echo KText::_('INVITATION_NOTE_ADDED', 'Had an account - added right away');?>
							<?php } elseif ($status === ConfigboxInvitationHelper::STATUS_ACCEPTED) { ?>
								<?php echo hsc(KenedoTimeHelper::getFormatted($invitation->accepted_at, 'date'));?>
								<?php if ((int) $invitation->password_by_host === 1) { ?> · <?php echo KText::_('INVITATION_NOTE_HOST_PASSWORD', 'password by the second e-mail');?><?php } ?>
							<?php } elseif ($status === ConfigboxInvitationHelper::STATUS_WITHDRAWN) { ?>
								<?php echo hsc(KenedoTimeHelper::getFormatted($invitation->withdrawn_at, 'date'));?>
							<?php } elseif ($status === ConfigboxInvitationHelper::STATUS_EXPIRED) { ?>
								<?php echo sprintf(KText::_('INVITATION_NOTE_EXPIRED_ON', 'on %s'), hsc(KenedoTimeHelper::getFormatted($invitation->expires_at, 'date')));?>
							<?php } else { ?>
								<?php echo sprintf(KText::_('INVITATION_NOTE_VALID_UNTIL', 'link works until %s'), hsc(KenedoTimeHelper::getFormatted($invitation->expires_at, 'date')));?>
							<?php } ?>
						</div>
					</td>
					<td class="cb-invitation-sent">
						<span class="text-nowrap"><?php echo hsc($invitation->sent_at ? KenedoTimeHelper::getFormatted($invitation->sent_at, 'date') : '—');?></span>
						<?php if ((int) $invitation->resend_count > 0) { ?>
							<div class="text-body-secondary cb-invitation-resent"><?php echo ((int) $invitation->resend_count === 1) ? KText::_('INVITATION_NOTE_RESENT_ONCE', 'sent again once') : sprintf(KText::_('INVITATION_NOTE_RESENT', 'sent again %s times'), (int) $invitation->resend_count);?></div>
						<?php } ?>
					</td>
					<td class="cb-invitation-by"><?php echo hsc((string) $invitation->invited_by_name !== '' ? $invitation->invited_by_name : '—');?></td>
					<td class="text-end text-nowrap cb-invitation-actions">
						<?php if ($canResend) { ?>
							<button type="button" class="btn btn-sm btn-outline-primary cb-invitation-resend" data-task="resend">
								<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
								<?php echo KText::_('INVITATION_ACTION_RESEND', 'Send again');?>
							</button>
						<?php } ?>
						<?php if ($canWithdraw) { ?>
							<button type="button" class="btn btn-sm btn-outline-danger cb-invitation-withdraw" data-task="withdraw">
								<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
								<?php echo KText::_('INVITATION_ACTION_WITHDRAW', 'Withdraw');?>
							</button>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
	</div>

<?php } ?>
