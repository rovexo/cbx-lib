<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The summary card above a company's form: what it did so far, and - for a sales partner - earnings,
 * manager and the welcome e-mail. (The territories are in the form: the `territories` property.)
 *
 * On its own file because it is rendered twice: with the page, and again after each thing done in it
 * (ConfigboxViewCompany::getSummaryHtml()) - assets/javascript/companyRecord.js swaps it in, so nothing
 * here reloads the page.
 *
 * @var $this ConfigboxViewCompany
 */
$statusClass = array('approved' => 'text-bg-success', 'suspended' => 'text-bg-secondary');
	$status = (string) $this->partner->status;
	$partnerId = (int) $this->partner->id;
	$isPartner = ($this->partner->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);
	$typeLabels = ConfigboxCommerce2Company::getTypes();
	$percent = function($value) { return ConfigboxCommerceHelper::getFormattedPercent($value); };
	?>
	<div class="card mb-3 cb-sales-partner-summary">
		<div class="card-body">

			<div class="alert py-2 px-3 small cb-company-message" role="status" aria-live="polite" hidden></div>

			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<h2 class="h5 m-0 cb-sales-partner-company"><?php echo hsc($this->partner->company_name);?></h2>
				<span class="badge border text-body fw-normal cb-company-type" data-company-type="<?php echo hsc($this->partner->company_type);?>"><?php echo hsc(isset($typeLabels[$this->partner->company_type]) ? $typeLabels[$this->partner->company_type] : $this->partner->company_type);?></span>
				<?php if ($isPartner && trim((string) $this->partner->partner_code) !== '') { ?>
					<span class="badge border text-body fw-normal cb-sales-partner-code"><?php echo hsc($this->partner->partner_code);?></span>
				<?php } ?>
				<span class="badge <?php echo hsc(isset($statusClass[$status]) ? $statusClass[$status] : 'text-bg-secondary');?> cb-sales-partner-status"><?php echo hsc(isset($this->statusLabels[$status]) ? $this->statusLabels[$status] : $status);?></span>
				<span class="text-body-secondary">
					<?php echo KText::_('COMMERCE2_PARTNER_LABEL_ADDED_AT', 'Added');?> <?php echo hsc($this->partner->applied_at ? KenedoTimeHelper::getFormatted($this->partner->applied_at, 'date') : '—');?>
				</span>
				<?php if ($status !== 'suspended' && ConfigboxCommerce2ManagerScope::may('invite')) { ?>
					<?php // Somebody who has no account yet gets an invitation e-mail - the dialog of configbox/invitations, with this company chosen. ?>
					<button type="button" class="btn btn-sm btn-outline-primary ms-auto cb-invite-person"><?php echo KText::_('INVITATION_INVITE_PERSON', 'Invite a person');?></button>
				<?php } ?>
			</div>

			<?php if (!$this->people) { ?>
				<div class="alert alert-warning py-2 px-3 cb-summary-text cb-sales-partner-no-people">
					<?php if ($isPartner) { ?>
						<?php echo KText::_('COMMERCE2_PARTNER_NO_PEOPLE', 'This sales partner has no user accounts yet - nobody can sign in for it, so it cannot use the partner area.');?>
					<?php } else { ?>
						<?php echo KText::_('COMMERCE2_COMPANY_NO_PEOPLE', 'This company has no user accounts yet - nobody can sign in for it, so it cannot use the customer area.');?>
					<?php } ?>
					<?php if ($status !== 'suspended' && ConfigboxCommerce2ManagerScope::may('invite')) { ?>
						<?php // A button, not a link: it opens the same invitation dialog as "Invite a person" above, in this document - so it works the same when the record is shown in a modal. ?>
						<br><button type="button" class="btn btn-link p-0 align-baseline cb-invite-person cb-no-people-invite"><?php echo KText::_('COMMERCE2_NO_PEOPLE_INVITE', 'Invite an employee');?></button>
						<?php echo KText::_('COMMERCE2_NO_PEOPLE_INVITE_HINT', '- they get an e-mail with a link to set up their account.');?>
					<?php } ?>
				</div>
			<?php } ?>

			<div class="row g-4 cb-summary-text">

				<div class="col-lg-4 cb-sales-partner-activity">
					<div class="text-body-secondary mb-1"><?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_ACTIVITY', 'So far');?></div>
					<?php if ($isPartner) { ?>
						<?php // Each opens its list with this company chosen in the list's own filter. ?>
						<?php foreach ($this->listLinks as $what => $link) { ?>
							<div><a class="cb-partner-list-link cb-partner-list-link-<?php echo hsc($what);?>" href="<?php echo hsc($link['url']);?>"><?php echo hsc($link['text']);?></a> <span class="text-body-secondary cb-partner-list-count">(<?php echo (int) $this->counts[$what];?>)</span></div>
						<?php } ?>
					<?php } else { ?>
						<div><?php echo (int) $this->counts['quotes'];?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_QUOTES', 'quotes');?></div>
						<div><?php echo (int) $this->counts['orders'];?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_ORDERS', 'orders');?></div>
					<?php } ?>
				</div>

				<?php if ($isPartner) { ?>
				<div class="col-lg-8 cb-sales-partner-earnings">
					<div class="text-body-secondary mb-1"><?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_EARNINGS', 'Earns');?></div>
					<div class="cb-sales-partner-rates">
						<?php echo hsc($percent($this->rates['commissionPercent']));?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_COMMISSION', 'commission');?>
						· <?php echo hsc($percent($this->rates['overagePercent']));?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_OVERAGE', 'of the overage');?>
					</div>
					<div class="cb-sales-partner-earned">
						<?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_EARNED', 'On its orders so far');?>:
						<strong><?php echo hsc(cbdocprice($this->earnings['total'], $this->currency));?></strong>
						<span class="text-body-secondary">(<?php echo hsc(cbdocprice($this->earnings['commission'], $this->currency));?> + <?php echo hsc(cbdocprice($this->earnings['overage'], $this->currency));?><?php if ($this->deductions) { ?> − <?php echo hsc(cbdocprice($this->earnings['deducted'], $this->currency));?><?php } ?>)</span>
					</div>
					<?php if ($this->deductions) { $this->renderView('deductions'); } ?>
				</div>
				<?php } ?>

			</div>

			<?php if ($isPartner) { ?>
			<div class="mt-3 pt-3 border-top cb-summary-text cb-sales-partner-manager">
				<span class="text-body-secondary"><?php echo KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGER', 'Regional sales manager');?>:</span>
				<?php if (!empty($this->partner->manager_name) && ConfigboxCommerce2ManagerScope::isRestricted()) { ?>
					<span class="cb-sales-partner-manager-name"><?php echo hsc($this->partner->manager_name);?></span>
				<?php } elseif (!empty($this->partner->manager_name)) { ?>
					<a class="cb-open-record cb-sales-partner-manager-name" data-controller="regionalsalesmanagers" data-id="<?php echo (int) $this->partner->regional_sales_manager_id;?>" href="<?php echo hsc($this->urlManagerRecord.(int) $this->partner->regional_sales_manager_id);?>"><?php echo hsc($this->partner->manager_name);?></a>
				<?php } else { ?>
					<span class="text-warning-emphasis cb-sales-partner-no-manager"><?php echo KText::_('COMMERCE2_PARTNER_NO_MANAGER', 'Nobody yet - choose one under Status, below.');?></span>
				<?php } ?>
			</div>
			<?php } ?>

			<?php if ($this->signInSecurity) { ?>
			<div class="mt-3 pt-3 border-top cb-summary-text cb-company-signin-security">
				<div class="text-body-secondary mb-1"><?php echo KText::_('ACCOUNT_SECURITY_SETTINGS_TITLE', 'Sign-in security');?></div>
				<ul class="list-unstyled mb-0">
					<?php foreach ($this->signInSecurity as $person) { ?>
						<li class="d-flex flex-wrap align-items-center gap-2 py-1 cb-signin-person" data-party-id="<?php echo (int) $person['partyId'];?>">
							<span class="cb-signin-person-name"><?php echo hsc($person['name']);?></span>
							<?php if ($person['protected']) { ?>
								<span class="badge text-bg-success cb-signin-person-state"><?php echo $person['asksSecondStep'] ? KText::_('ACCOUNT_SECURITY_STATE_ON', 'Second step on') : KText::_('ACCOUNT_SECURITY_STATE_PASSKEY', 'Passkey on');?></span>
							<?php } else { ?>
								<span class="badge border text-body fw-normal cb-signin-person-state"><?php echo KText::_('ACCOUNT_SECURITY_STATE_OFF', 'Password only');?></span>
							<?php } ?>
							<?php if ($person['waits']) { ?>
								<span class="badge text-bg-warning cb-signin-person-waits"><?php echo hsc(KText::_('SIGNIN_HELP_NEEDED', 'Needs help signing in'));?></span>
							<?php } ?>
							<?php if ($this->mayResetSignIn && ($person['protected'] || $person['waits'])) { ?>
								<button type="button" class="btn btn-sm btn-outline-danger ms-auto cb-reset-signin" data-party-id="<?php echo (int) $person['partyId'];?>" data-name="<?php echo hsc($person['name']);?>"><?php echo hsc(KText::_('SIGNIN_RESET_OPEN', 'Reset sign-in'));?></button>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
			</div>
			<?php } ?>

			<?php if ($isPartner) { ?>
			<div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-3 border-top cb-summary-text cb-sales-partner-welcome">
				<span class="cb-welcome-state">
					<?php if (!empty($this->partner->welcome_sent_at)) { ?>
						<?php echo KText::_('COMMERCE2_PARTNER_WELCOME_SENT_ON', 'Welcome e-mail sent');?> <?php echo hsc(KenedoTimeHelper::getFormatted($this->partner->welcome_sent_at));?>
					<?php } else { ?>
						<?php echo KText::_('COMMERCE2_PARTNER_WELCOME_NOT_YET', 'No welcome e-mail has been sent.');?>
					<?php } ?>
				</span>
				<?php if ($status === 'approved') { ?>
					<button type="button" class="btn btn-sm btn-outline-primary cb-send-welcome">
						<?php echo empty($this->partner->welcome_sent_at) ? KText::_('COMMERCE2_PARTNER_WELCOME_WRITE', 'Write the welcome e-mail') : KText::_('COMMERCE2_PARTNER_WELCOME_WRITE_AGAIN', 'Send it again');?>
					</button>
					<script type="application/json" class="cb-welcome-draft"><?php echo json_encode($this->welcomeDraft, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);?></script>
				<?php } else { ?>
					<span class="text-body-secondary"><?php echo KText::_('COMMERCE2_PARTNER_WELCOME_ONLY_APPROVED', 'It can be sent once the company is approved.');?></span>
				<?php } ?>
			</div>
			<?php } ?>

		</div>
	</div>
