<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Company */

$noLimit = KText::_('COMMERCE2_COMPANY_NO_LIMIT', 'no limit');
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->state !== 'member') { ?>

		<header class="c2p-hero">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede"><?php echo KText::_('COMMERCE2_COMPANY_INTRO', 'Buy as a team: your colleagues see the same quotes and orders, and you decide how much each of them - and each assistant - may order without asking.');?></p>
			</div>
			<ol class="c2p-steps">
				<li class="is-current">
					<span class="c2p-step-number">1</span>
					<span><strong><?php echo KText::_('COMMERCE2_COMPANY_STEP_1', 'Set up the account');?></strong><?php echo KText::_('COMMERCE2_COMPANY_STEP_1_TEXT', 'You become its administrator.');?></span>
				</li>
				<li>
					<span class="c2p-step-number">2</span>
					<span><strong><?php echo KText::_('COMMERCE2_COMPANY_STEP_2', 'Add your colleagues');?></strong><?php echo KText::_('COMMERCE2_COMPANY_STEP_2_TEXT', 'Buyers with a limit, approvers for what goes above it.');?></span>
				</li>
				<li>
					<span class="c2p-step-number">3</span>
					<span><strong><?php echo KText::_('COMMERCE2_COMPANY_STEP_3', 'Order with a second pair of eyes');?></strong><?php echo KText::_('COMMERCE2_COMPANY_STEP_3_TEXT', 'An order above a limit waits until an approver has looked at it.');?></span>
				</li>
			</ol>
		</header>

	<?php } ?>

	<?php if ($this->state === 'signed_out') { ?>
		<div class="cb-card c2p-card c2p-sign-in commerce2-company-sign-in">
			<p><?php echo KText::_('COMMERCE2_COMPANY_SIGN_IN_FIRST', 'Sign in to set up or open your company account.');?></p>
			<?php if ($this->urlLogin) { ?>
				<a class="cb-btn cb-btn-primary" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('Login');?></a>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->state === 'partner') { ?>
		<div class="cb-card c2p-card c2p-status c2p-status-suspended commerce2-company-is-partner">
			<p><?php echo KText::_('COMMERCE2_COMPANY_IS_PARTNER', 'Your account belongs to a sales partner. A company account is for companies that buy for themselves.');?></p>
		</div>
	<?php } ?>

	<?php if ($this->state === 'none') { ?>
		<form method="post" action="<?php echo $this->urlCreate;?>" class="cb-card c2p-card c2p-form commerce2-company-create-form">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<h2><?php echo KText::_('COMMERCE2_COMPANY_CREATE', 'Set up a company account');?></h2>
			<div class="c2p-grid">
				<div class="c2p-field c2p-col-8 is-required">
					<label for="commerce2-company-name"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
					<input type="text" id="commerce2-company-name" name="company_name" required="required" />
				</div>
				<div class="c2p-field c2p-col-4">
					<label for="commerce2-company-tax-id"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
					<input type="text" id="commerce2-company-tax-id" name="company_tax_id" />
				</div>
			</div>
			<div class="c2p-form-actions">
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-company-create"><?php echo KText::_('COMMERCE2_COMPANY_CREATE_BUTTON', 'Set up the account');?></button>
			</div>
		</form>
	<?php } ?>

	<?php if ($this->state === 'member') { ?>

		<header class="c2p-portal-head">
			<div class="c2p-portal-title">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<span class="cb-badge cb-badge-quiet c2p-badge commerce2-company-own-role"><?php echo hsc($this->roles[$this->membership->role]);?></span>
				<p class="c2p-portal-company commerce2-company-name"><?php echo hsc($this->membership->company_name);?></p>
			</div>
			<div class="c2p-muted commerce2-company-own-mandate">
				<?php echo KText::_('COMMERCE2_COMPANY_YOU_MAY_ORDER', 'You may order');?>:
				<strong><?php echo ($this->mandate['perOrder'] !== null) ? hsc(cbdocprice($this->mandate['perOrder'], $this->currency).' '.KText::_('COMMERCE2_COMPANY_PER_ORDER', 'per order')) : hsc($noLimit);?></strong><?php if ($this->mandate['perMonth'] !== null) { ?>,
					<strong><?php echo hsc(cbdocprice($this->mandate['perMonth'], $this->currency).' '.KText::_('COMMERCE2_COMPANY_PER_MONTH', 'per month'));?></strong>
					(<?php echo hsc(cbdocprice($this->mandate['orderedThisMonth'], $this->currency).' '.KText::_('COMMERCE2_COMPANY_SO_FAR', 'so far'));?>)
				<?php } ?>
			</div>
		</header>

		<section class="cb-card c2p-card commerce2-company-approvals">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('COMMERCE2_COMPANY_APPROVALS', 'Waiting for an approval');?></h2>
				<span class="cb-badge c2p-badge <?php echo $this->pending ? '' : 'cb-badge-quiet';?> commerce2-company-approvals-count"><?php echo count($this->pending);?></span>
			</div>
			<?php if (!$this->pending) { ?>
				<p class="c2p-empty commerce2-company-approvals-empty"><?php echo KText::_('COMMERCE2_COMPANY_NO_APPROVALS', 'Nothing is waiting.');?></p>
			<?php } else { ?>
				<div class="c2p-table-wrap cb-line-cards-wrap">
					<table class="c2p-table cb-line-cards commerce2-company-approvals-table">
						<thead>
							<tr>
								<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
								<th><?php echo KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_BY', 'Requested by');?></th>
								<th><?php echo KText::_('COMMERCE2_CUSTOMER_APPROVAL_SINCE', 'Waiting since');?></th>
								<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
								<th class="num"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT', 'Limit');?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->pending as $quote) { ?>
								<tr class="commerce2-company-approval-row" data-quote-id="<?php echo (int) $quote->id;?>">
									<td>
										<a class="c2p-doc-number" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo hsc($quote->quote_number);?></a>
										<?php if (!empty($quote->approval_note)) { ?><div class="c2p-muted"><?php echo hsc($quote->approval_note);?></div><?php } ?>
									</td>
									<td data-label="<?php echo hsc(KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_BY', 'Requested by'));?>"><?php echo hsc((string) $quote->requested_by_name);?></td>
									<td class="commerce2-company-approval-requested-at" data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_APPROVAL_SINCE', 'Waiting since'));?>"><?php echo hsc($quote->approval_requested_at ? KenedoTimeHelper::getFormatted($quote->approval_requested_at) : '');?></td>
									<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo cbdocprice($quote->total_net, $quote);?></td>
									<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT', 'Limit'));?>"><?php echo cbdocprice($quote->approval_limit_net);?></td>
									<td class="c2p-actions">
										<a class="button-commerce2-open-approval" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo $quote->may_decide ? KText::_('COMMERCE2_COMPANY_DECIDE', 'Look at it and decide') : KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
									</td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
				</div>
			<?php } ?>
		</section>

		<section class="cb-card c2p-card commerce2-company-members">
			<h2><?php echo KText::_('COMMERCE2_COMPANY_MEMBERS', 'Who belongs to the account');?></h2>
			<div class="c2p-table-wrap cb-line-cards-wrap">
				<table class="c2p-table cb-line-cards commerce2-company-members-table">
					<thead>
						<tr>
							<th><?php echo KText::_('Name');?></th>
							<th><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></th>
							<th class="num"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net');?></th>
							<th class="num"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net');?></th>
							<?php if ($this->isAdmin) { ?><th></th><?php } ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->members as $member) { ?>
							<tr class="commerce2-company-member-row" data-member-id="<?php echo (int) $member->from_party_id;?>">
								<td>
									<strong class="commerce2-company-member-name"><?php echo hsc($member->display_name);?></strong>
									<div class="c2p-muted commerce2-company-member-email"><?php echo hsc((string) $member->email);?></div>
								</td>
								<td data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_ROLE', 'Role'));?>"><span class="cb-badge cb-badge-quiet c2p-badge commerce2-company-member-role"><?php echo hsc(isset($this->roles[$member->role]) ? $this->roles[$member->role] : $member->role);?></span></td>
								<td class="num commerce2-company-member-limit" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net'));?>"><?php echo ($member->order_limit_net !== null) ? cbdocprice($member->order_limit_net) : '<span class="c2p-muted">'.hsc($noLimit).'</span>';?></td>
								<td class="num commerce2-company-member-month-limit" data-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net'));?>"><?php echo ($member->order_limit_month_net !== null) ? cbdocprice($member->order_limit_month_net) : '<span class="c2p-muted">'.hsc($noLimit).'</span>';?></td>
								<?php if ($this->isAdmin) { ?>
									<td class="c2p-actions">
										<?php if ((int) $member->from_party_id !== $this->partyId) { ?>
											<form method="post" action="<?php echo $this->urlRemoveMember;?>" class="c2p-inline-form">
												<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
												<input type="hidden" name="member_party_id" value="<?php echo (int) $member->from_party_id;?>" />
												<button type="submit" class="cb-link button-commerce2-company-remove"><?php echo KText::_('COMMERCE2_COMPANY_REMOVE_PERSON', 'Remove');?></button>
											</form>
										<?php } ?>
									</td>
								<?php } ?>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		</section>

		<?php if ($this->isAdmin) { ?>
			<form method="post" action="<?php echo $this->urlSaveMember;?>" class="cb-card c2p-card c2p-form commerce2-company-member-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<h2><?php echo KText::_('COMMERCE2_COMPANY_MEMBER_FORM', 'Add a colleague, or change what one may do');?></h2>
				<p class="c2p-muted"><?php echo KText::_('COMMERCE2_COMPANY_MEMBER_FORM_HINT', 'Your colleague needs an account in this shop - enter the e-mail address of that account. Entering somebody who already belongs changes their role and limits.');?></p>
				<div class="c2p-grid">
					<div class="c2p-field c2p-col-3 is-required">
						<label for="commerce2-member-email"><?php echo KText::_('Email');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<input type="email" id="commerce2-member-email" name="member_email" required="required" />
					</div>
					<div class="c2p-field c2p-col-3">
						<label for="commerce2-member-role"><?php echo KText::_('COMMERCE2_COMPANY_ROLE', 'Role');?></label>
						<select id="commerce2-member-role" name="member_role">
							<?php foreach ($this->roles as $role => $label) { ?>
								<option value="<?php echo hsc($role);?>"><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
					</div>
					<div class="c2p-field c2p-col-3">
						<label for="commerce2-member-limit"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_ORDER', 'Per order, net');?> <span class="c2p-optional"><?php echo hsc($this->currency);?></span></label>
						<input type="text" inputmode="decimal" id="commerce2-member-limit" name="order_limit_net" placeholder="<?php echo hsc($noLimit);?>" />
					</div>
					<div class="c2p-field c2p-col-3">
						<label for="commerce2-member-month-limit"><?php echo KText::_('COMMERCE2_COMPANY_LIMIT_MONTH', 'Per month, net');?> <span class="c2p-optional"><?php echo hsc($this->currency);?></span></label>
						<input type="text" inputmode="decimal" id="commerce2-member-month-limit" name="order_limit_month_net" placeholder="<?php echo hsc($noLimit);?>" />
					</div>
				</div>
				<ul class="c2p-muted c2p-role-help">
					<li><strong><?php echo hsc($this->roles['buyer']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_BUYER_HELP', 'orders up to the limit; above it an approver decides.');?></li>
					<li><strong><?php echo hsc($this->roles['approver']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_APPROVER_HELP', 'is told about orders that wait, and approves what is within their own limit.');?></li>
					<li><strong><?php echo hsc($this->roles['admin']);?></strong> - <?php echo KText::_('COMMERCE2_COMPANY_ROLE_ADMIN_HELP', 'an approver who also decides who belongs to the account.');?></li>
				</ul>
				<div class="c2p-form-actions">
					<button type="submit" class="cb-btn cb-btn-primary button-commerce2-company-save-member"><?php echo KText::_('Save');?></button>
				</div>
			</form>
		<?php } ?>

	<?php } ?>

	<script>
		(() => {
			document.querySelectorAll('.commerce2-company-view form.c2p-form').forEach((form) => {
				form.addEventListener('submit', () => {
					const button = form.querySelector('button[type="submit"]');
					button?.classList.add('is-busy');
					window.setTimeout(() => { if (button) { button.disabled = true; } }, 0);
				});
			});
		})();
	</script>

</div>
