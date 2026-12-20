<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2customer */

// Without a company account: what it is, and how to get one.
if (!$this->membership) { ?>

	<section class="cb-card c2p-card commerce2-customer-company-intro">
		<h2><?php echo KText::_('COMMERCE2_COMPANY_TITLE', 'Company account');?></h2>
		<p><?php echo KText::_('COMMERCE2_COMPANY_INTRO', 'Buy as a team: your colleagues see the same quotes and orders, and you decide how much each of them - and each assistant - may order without asking.');?></p>
		<ul class="c2p-role-help">
			<li><strong><?php echo hsc($this->roles['buyer']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_BUYER_HELP', 'orders up to the limit; above it an approver decides.');?></li>
			<li><strong><?php echo hsc($this->roles['approver']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_APPROVER_HELP', 'is told about orders that wait, and approves what is within their own limit.');?></li>
			<li><strong><?php echo hsc($this->roles['admin']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_ADMIN_HELP', 'an approver who also decides who belongs to the account.');?></li>
		</ul>
	</section>

	<?php
	$this->renderView('companyaccount');
	return;
}

$money = function($value) { return ($value === null || $value === '') ? '' : number_format((float) $value, 2, '.', ''); };
$noLimit = KText::_('COMMERCE2_COMPANY_NO_LIMIT', 'no limit');
?>

<div class="c2p-columns">

	<div class="commerce2-customer-company-column">
	<section class="cb-card c2p-card c2p-company-facts commerce2-customer-company-profile">
		<div class="c2p-card-head">
			<h2><?php echo KText::_('COMMERCE2_PARTNER_GROUP_COMPANY', 'The company');?></h2>
			<?php $this->changePart = 'button'; $this->renderView('company_change'); ?>
		</div>
		<dl class="c2p-facts">
			<?php foreach ($this->companyFacts as $label => $value) { ?>
				<dt><?php echo hsc($label);?></dt>
				<dd><?php echo nl2br(hsc($value));?></dd>
			<?php } ?>
		</dl>
		<p class="c2p-muted commerce2-customer-company-change-hint"><?php echo $this->mayRequestChange
			? KText::_('COMPANY_CHANGE_HINT_DIALOG', 'Something changed? Edit the company details - we check your request and update them.')
			: KText::_('COMPANY_CHANGE_HINT_ADMIN', 'Something changed? An administrator of your company account can request a change.');?></p>
	</section>

	<?php
	// The last change request: waiting (with Withdraw), or what became of it.
	$this->changePart = 'status';
	$this->renderView('company_change');
	?>
	</div>

	<section class="cb-card c2p-card c2p-company-facts commerce2-customer-own-mandate">
		<h2><?php echo KText::_('COMMERCE2_CUSTOMER_YOUR_MANDATE', 'What you may order');?></h2>
		<dl class="c2p-facts">
			<dt><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></dt>
			<dd class="commerce2-company-own-role"><?php echo hsc(isset($this->roles[$this->membership->role]) ? $this->roles[$this->membership->role] : $this->membership->role);?></dd>
			<dt><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net');?></dt>
			<dd class="commerce2-company-own-mandate"><?php echo ($this->mandate['perOrder'] !== null) ? hsc(cbdocprice($this->mandate['perOrder'], $this->currency)) : hsc($noLimit);?></dd>
			<dt><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net');?></dt>
			<dd class="commerce2-company-own-month"><?php echo ($this->mandate['perMonth'] !== null)
				? hsc(cbdocprice($this->mandate['perMonth'], $this->currency).' ('.cbdocprice($this->mandate['orderedThisMonth'], $this->currency).' '.KText::_('COMMERCE2_COMPANY_SO_FAR', 'so far').')')
				: hsc($noLimit);?></dd>
		</dl>
		<p class="c2p-muted"><?php echo KText::_('COMMERCE2_CUSTOMER_MANDATE_HINT', 'An order above your limit is not lost: it waits until an approver of your company has looked at it.');?></p>
	</section>

</div>

<?php // The company's currency, with its other data (prepared only when this tab holds it). ?>
<?php $this->renderView('currency_card'); ?>

<?php $this->changePart = 'dialog'; $this->renderView('company_change'); ?>

<section class="cb-card c2p-card commerce2-company-members">
	<h2><?php echo KText::_('COMMERCE2_COMPANY_MEMBERS', 'Accounts in this company');?></h2>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-company-members-table">
			<thead>
				<tr>
					<th><?php echo KText::_('Name');?></th>
					<th><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></th>
					<th class="num"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net');?></th>
					<th class="num"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net');?></th>
					<th><?php echo KText::_('COMMERCE2_COMPANY_AGENT_COLUMN', 'AI agent');?></th>
					<?php if ($this->isAdmin) { ?><th></th><?php } ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->members as $member) {
					$memberId = (int) $member->from_party_id;
					$isSelf = ($memberId === (int) $this->partyId);
					$agentCount = isset($this->memberAgentCounts[$memberId]) ? (int) $this->memberAgentCounts[$memberId] : 0;
					$system = isset($this->memberSystems[$memberId]) ? $this->memberSystems[$memberId] : null;
					if ($system) { ?>
					<tr class="commerce2-company-member-row commerce2-company-system-row" data-member-id="<?php echo $memberId;?>" data-machine-access-id="<?php echo (int) $system->id;?>">
						<td>
							<strong class="commerce2-company-member-name"><?php echo hsc($system->name);?></strong>
							<div class="c2p-muted commerce2-company-system-software"><?php echo hsc($system->software !== '' ? $system->software : KText::_('COMMERCE2_COMPANY_SYSTEM_GENERIC', 'Purchasing or ERP system'));?></div>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_ROLE', 'Role'));?>"><span class="cb-badge c2p-badge commerce2-company-system-badge"><?php echo KText::_('COMMERCE2_COMPANY_SYSTEM_ROLE', 'System');?></span></td>
						<td class="num commerce2-company-member-limit" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net'));?>"><?php echo ($member->order_limit_net !== null) ? cbdocprice($member->order_limit_net) : '<span class="c2p-muted">'.hsc($noLimit).'</span>';?></td>
						<td class="num commerce2-company-member-month-limit" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net'));?>"><?php echo ($member->order_limit_month_net !== null) ? cbdocprice($member->order_limit_month_net) : '<span class="c2p-muted">'.hsc($noLimit).'</span>';?></td>
						<td class="commerce2-company-system-access" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_AGENT_COLUMN', 'AI agent'));?>"><span class="c2p-muted"><?php echo KText::_('COMMERCE2_COMPANY_SYSTEM_ACCESS', 'system access');?></span></td>
						<?php if ($this->isAdmin) { ?>
							<td class="c2p-actions"><a class="button-commerce2-company-manage-system" href="<?php echo hsc($this->urlSystems);?>"><?php echo KText::_('COMMERCE2_COMPANY_SYSTEM_MANAGE', 'Manage');?></a></td>
						<?php } ?>
					</tr>
					<?php continue; }
					$isSuspended = !empty($member->suspended_at); ?>
					<tr class="commerce2-company-member-row<?php echo $isSuspended ? ' is-suspended' : '';?>" data-member-id="<?php echo (int) $member->from_party_id;?>">
						<td>
							<strong class="commerce2-company-member-name"><?php echo hsc($member->display_name);?></strong><?php if ((int) $member->from_party_id === $this->partyId) { ?> <span class="c2p-muted">(<?php echo KText::_('COMMERCE2_CUSTOMER_BY_YOU', 'You');?>)</span><?php } ?>
							<div class="c2p-muted commerce2-company-member-email"><?php echo hsc((string) $member->email);?></div>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_ROLE', 'Role'));?>">
							<span class="cb-badge cb-badge-quiet c2p-badge commerce2-company-member-role"><?php echo hsc(isset($this->roles[$member->role]) ? $this->roles[$member->role] : $member->role);?></span>
							<?php if ($isSuspended) { ?>
								<span class="cb-badge cb-badge-quiet c2p-badge commerce2-company-member-suspended" title="<?php echo hsc(KText::_('COMMERCE2_COMPANY_SUSPENDED_HINT', 'Cannot sign in, and their API keys and AI agents do not work, until an administrator reactivates the account.'));?>"><?php echo KText::_('COMMERCE2_COMPANY_SUSPENDED', 'Suspended');?></span>
							<?php } ?>
						</td>
						<td class="num commerce2-company-member-limit" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net'));?>"><?php echo ($member->order_limit_net !== null) ? cbdocprice($member->order_limit_net) : '<span class="c2p-muted">'.hsc($noLimit).'</span>';?></td>
						<td class="num commerce2-company-member-month-limit" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net'));?>"><?php echo ($member->order_limit_month_net !== null) ? cbdocprice($member->order_limit_month_net) : '<span class="c2p-muted">'.hsc($noLimit).'</span>';?></td>
						<td class="commerce2-company-member-agents" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_AGENT_COLUMN', 'AI agent'));?>" data-agent-connections="<?php echo (int) $agentCount;?>">
							<?php
							// Set up or none (connections they made), and a mark when the company does not allow them.
							$agentText = $agentCount
								? (($agentCount === 1) ? KText::_('COMMERCE2_COMPANY_AGENT_SET_UP_ONE', 'set up (1 connection)') : sprintf(KText::_('COMMERCE2_COMPANY_AGENT_SET_UP_MANY', 'set up (%s connections)'), $agentCount))
								: KText::_('COMMERCE2_COMPANY_AGENT_NONE', 'none');
							if ($agentCount && $isSelf && $this->urlOwnAgents !== '') { ?>
								<a class="commerce2-company-member-agents-link" href="<?php echo hsc($this->urlOwnAgents);?>"><?php echo hsc($agentText);?></a>
							<?php } else { ?>
								<span class="<?php echo $agentCount ? 'commerce2-company-member-agents-text' : 'c2p-muted commerce2-company-member-agents-text';?>"><?php echo hsc($agentText);?></span>
							<?php } ?>
							<?php if (isset($member->agents_allowed) && (int) $member->agents_allowed === 0) { ?>
								<div><span class="cb-badge cb-badge-quiet c2p-badge commerce2-company-member-agents-denied"><?php echo KText::_('COMMERCE2_COMPANY_AGENTS_NOT_ALLOWED_SHORT', 'not allowed');?></span></div>
							<?php } ?>
						</td>
						<?php if ($this->isAdmin) { ?>
							<td class="c2p-actions">
								<?php // Opens in a dialog (configbox/formmodal); without the script it leads to the form on the page. ?>
								<a class="button-commerce2-company-edit-member" href="<?php echo hsc($this->memberEditUrls[$memberId]);?>" data-form-modal="commerce2-company-member-form" data-modal-cancel="<?php echo hsc(KText::_('Cancel'));?>" aria-haspopup="dialog"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('Edit');?></a>
								<?php if (!$isSelf) {
									$name = (string) $member->display_name; ?>
									<?php if ($isSuspended) { ?>
										<form method="post" action="<?php echo $this->urlReactivateMember;?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('member-reactivate-'.$memberId, sprintf(KText::_('COMMERCE2_COMPANY_REACTIVATE_CONFIRM', 'Reactivate %s? They can sign in again, and their API keys and AI agents work again.'), $name));?>>
											<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
											<input type="hidden" name="member_party_id" value="<?php echo $memberId;?>" />
											<button type="submit" class="cb-link button-commerce2-company-reactivate"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_COMPANY_REACTIVATE', 'Reactivate');?></button>
										</form>
									<?php } else { ?>
										<form method="post" action="<?php echo $this->urlSuspendMember;?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('member-suspend-'.$memberId, sprintf(KText::_('COMMERCE2_COMPANY_SUSPEND_CONFIRM', 'Suspend %s? They are signed out and cannot sign in, and their API keys and AI agents stop working - until you reactivate the account. Nothing is deleted.'), $name));?>>
											<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
											<input type="hidden" name="member_party_id" value="<?php echo $memberId;?>" />
											<button type="submit" class="cb-link button-commerce2-company-suspend"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_COMPANY_SUSPEND', 'Suspend');?></button>
										</form>
									<?php } ?>
									<form method="post" action="<?php echo $this->urlRemoveMember;?>" class="c2p-inline-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('member-remove-'.$memberId, isset($this->memberRemoveConfirms[$memberId]) ? $this->memberRemoveConfirms[$memberId] : '');?>>
										<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
										<input type="hidden" name="member_party_id" value="<?php echo $memberId;?>" />
										<button type="submit" class="cb-link button-commerce2-company-remove"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_COMPANY_REMOVE_PERSON', 'Remove');?></button>
									</form>
								<?php } ?>
							</td>
						<?php } ?>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
	<?php if (!$this->isAdmin) { ?>
		<p class="c2p-muted"><?php echo KText::_('COMMERCE2_CUSTOMER_MEMBERS_HINT', 'Roles and limits are set by your company\'s administrator.');?></p>
	<?php } ?>
</section>

<?php
// ---------------------------------------------------------------------------------------------------
// HOOK: inviting a colleague who has no shop account yet.
// Not built here. The invitations feature renders into this element (an "Invite a colleague" form
// and the list of open invitations), for the company's administrator only. Until then a colleague
// needs a shop account first - the form below says so.
// ---------------------------------------------------------------------------------------------------
if ($this->isAdmin) { ?>
	<div class="commerce2-company-invite-hook" data-hook="company-invitations" data-company-party-id="<?php echo (int) $this->membership->to_party_id;?>" hidden="hidden"></div>
<?php } ?>

<?php if ($this->isAdmin) {
	// Add a colleague - or, after a member's Edit, change what that one may do (the same form, filled in).
	$edit = $this->editMember;
	$editAllowed = $edit ? (!isset($edit->agents_allowed) || (int) $edit->agents_allowed === 1) : true;
	$agentHint = $edit ? $this->memberAgentHints[(int) $edit->from_party_id] : $this->agentStoreHint; ?>
	<form method="post" action="<?php echo $this->urlSaveMember;?>" class="cb-card c2p-card c2p-form commerce2-company-member-form<?php echo $edit ? ' is-wanted is-editing' : '';?>" id="commerce2-company-member-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('member');?>>
		<?php if ($edit) { ?>
			<h2><?php echo hsc(sprintf(KText::_('COMMERCE2_COMPANY_MEMBER_FORM_EDIT', 'Change what %s may do'), $edit->display_name));?></h2>
			<p class="c2p-muted c2p-form-intro"><?php echo KText::_('COMMERCE2_COMPANY_MEMBER_FORM_EDIT_HINT', 'Their role, their limits and whether they may set up AI agents. A company account always keeps at least one administrator.');?></p>
		<?php } else { ?>
			<h2><?php echo KText::_('COMMERCE2_COMPANY_MEMBER_FORM', 'Add a colleague, or change what one may do');?></h2>
			<p class="c2p-muted c2p-form-intro"><?php echo KText::_('COMMERCE2_COMPANY_MEMBER_FORM_HINT', 'Your colleague needs an account in this shop - enter the e-mail address of that account. Entering somebody who already belongs changes their role and limits.');?></p>
		<?php } ?>
		<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<?php if ($edit) { ?>
			<input type="hidden" name="member_party_id" value="<?php echo (int) $edit->from_party_id;?>" />
		<?php } ?>
		<div class="c2p-grid">
			<?php if ($edit) { ?>
				<div class="c2p-field c2p-col-12 commerce2-company-member-editing">
					<strong><?php echo hsc($edit->display_name);?></strong> <span class="c2p-muted"><?php echo hsc((string) $edit->email);?></span>
				</div>
			<?php } else { ?>
				<div class="c2p-field c2p-col-3 is-required">
					<label for="commerce2-member-email"><?php echo KText::_('Email');?> <span class="c2p-required" aria-hidden="true">*</span></label>
					<input type="email" id="commerce2-member-email" name="member_email" required="required" />
				</div>
			<?php } ?>
			<div class="c2p-field c2p-col-3">
				<label for="commerce2-member-role"><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></label>
				<span class="cb-select">
					<select class="cb-field" id="commerce2-member-role" name="member_role">
						<?php foreach ($this->roles as $role => $label) { ?>
							<option value="<?php echo hsc($role);?>"<?php echo ($edit && $edit->role === $role) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
				</span>
			</div>
			<div class="c2p-field c2p-col-3">
				<label for="commerce2-member-limit"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net');?> <span class="c2p-optional"><?php echo hsc($this->currency);?></span></label>
				<input type="text" inputmode="decimal" id="commerce2-member-limit" name="order_limit_net" value="<?php echo hsc($edit ? $money($edit->order_limit_net) : '');?>" placeholder="<?php echo hsc($noLimit);?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_ORDER_INVALID', 'Please enter the limit per order as an amount above zero, or leave the field empty for no limit.'));?>" />
			</div>
			<div class="c2p-field c2p-col-3">
				<label for="commerce2-member-month-limit"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net');?> <span class="c2p-optional"><?php echo hsc($this->currency);?></span></label>
				<input type="text" inputmode="decimal" id="commerce2-member-month-limit" name="order_limit_month_net" value="<?php echo hsc($edit ? $money($edit->order_limit_month_net) : '');?>" placeholder="<?php echo hsc($noLimit);?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_MONTH_INVALID', 'Please enter the limit per month as an amount above zero, or leave the field empty for no limit.'));?>" />
			</div>
			<div class="c2p-field c2p-col-<?php echo $edit ? '3' : '12';?>">
				<label for="commerce2-member-agents"><?php echo KText::_('COMMERCE2_COMPANY_AGENTS_ALLOWED', 'May set up AI agents');?></label>
				<span class="cb-select">
					<select class="cb-field" id="commerce2-member-agents" name="agents_allowed">
						<option value="1"<?php echo $editAllowed ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_COMPANY_AGENTS_ALLOWED_YES', 'Allowed');?></option>
						<option value="0"<?php echo $editAllowed ? '' : ' selected="selected"';?>><?php echo KText::_('COMMERCE2_COMPANY_AGENTS_ALLOWED_NO', 'Not allowed');?></option>
					</select>
					<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
				</span>
				<div class="c2p-muted c2p-field-hint commerce2-company-member-agents-hint"><?php echo hsc($agentHint);?></div>
			</div>
		</div>
		<ul class="c2p-muted c2p-role-help">
			<li><strong><?php echo hsc($this->roles['buyer']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_BUYER_HELP', 'orders up to the limit; above it an approver decides.');?></li>
			<li><strong><?php echo hsc($this->roles['approver']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_APPROVER_HELP', 'is told about orders that wait, and approves what is within their own limit.');?></li>
			<li><strong><?php echo hsc($this->roles['admin']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_ADMIN_HELP', 'an approver who also decides who belongs to the account.');?></li>
		</ul>
		<div class="c2p-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary button-commerce2-company-save-member"><?php echo KText::_('Save');?></button>
			<?php if ($edit) { ?>
				<a class="cb-btn cb-btn-outline button-commerce2-company-cancel-edit" href="<?php echo hsc(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('company'), false));?>"><?php echo KText::_('Cancel');?></a>
			<?php } ?>
		</div>
	</form>
	<?php if ($edit) { ?>
		<script>
			(() => {
				// The member's Edit leads here: bring the form into view.
				const form = document.getElementById('commerce2-company-member-form');
				if (form && window.location.hash === '#commerce2-company-member-form') {
					window.requestAnimationFrame(() => {
						form.scrollIntoView({ block: 'start' });
						form.querySelector('#commerce2-member-role')?.focus({ preventScroll: true });
					});
				}
			})();
		</script>
	<?php } ?>
<?php } ?>
