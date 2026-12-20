<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One card of the Account requests screen: a person who asks for a sales partner account. Rendered by
 * default.php for each request ($this->request, $this->requestSuggestedCompanyId).
 *
 * Like every request card: the head (kind, who, when), then "What they told you" and "Your decision"
 * side by side on a wide screen. The decision is approving for one of the store's sales partners, or
 * creating the company from the request - that second way folds away while a sales partner of the
 * store sounds like theirs, and is open when nothing alike was found or the server refused its field.
 *
 * Hooks: form.cb-approval-card[data-employee-id][data-request-type], .cb-approval-told, .cb-approval-decide,
 * select.cb-approval-existing-partner, .cb-approve-button, .cb-approval-create, .cb-create-company-button,
 * .cb-reject-button (configbox/accountRequests reads them).
 *
 * @var $this ConfigboxViewCompanies
 */
$employee = $this->request;
$eid = (int) $employee->id;
$info = $employee->info;
$suggestedId = (int) $this->requestSuggestedCompanyId;
$startWithNew = (!$this->existingPartners || !$suggestedId);

// What the card repeats of what the person said about their company, in this order.
$facts = array('company_email', 'company_phone', 'website', 'tax_id', 'registration_number', 'contact_role', 'sales_region');

// A refused decision comes back to this card: the field marked, what was typed there again.
$card = 'employee-'.$eid;
$chosenPartnerId = (int) $this->getCardValue($card, 'existing_partner_id', $suggestedId);
$chosenManagerId = (int) $this->getCardValue($card, 'regional_sales_manager_id', 0);
$createOpen = ($startWithNew || $this->getCardInvalidClass($card, 'company_name') !== '');

$address = trim(implode(', ', array_filter(array(
	trim((string) (isset($info['address_line1']) ? $info['address_line1'] : '')),
	trim(trim((string) (isset($info['postal_code']) ? $info['postal_code'] : '')).' '.trim((string) (isset($info['city']) ? $info['city'] : ''))),
	ConfigboxCountryHelper::getRegionLine(isset($info['country_code']) ? $info['country_code'] : ''),
))));
$contact = trim(trim((string) (isset($info['contact_first_name']) ? $info['contact_first_name'] : '')).' '.trim((string) (isset($info['contact_last_name']) ? $info['contact_last_name'] : '')));
$mayDecide = (ConfigboxCommerce2ManagerScope::may('requests') && ConfigboxApprovals::mayDecideStore());
?>
<div class="col-12">
	<form method="post" action="<?php echo $this->urlDecide;?>" class="card h-100 cb-approval-card" data-employee-id="<?php echo $eid;?>" data-request-type="sales_partner"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="employee_id" value="<?php echo $eid;?>" />

		<div class="card-header cb-approval-head">
			<span class="badge text-bg-info cb-approval-type"><?php echo KText::_('COMMERCE2_REQUEST_TYPE_PARTNER', 'Sales partner');?></span>
			<span class="h5 m-0 cb-approval-person"><?php echo hsc($employee->display_name);?></span>
			<?php if (!empty($employee->email) && strcasecmp(trim((string) $employee->email), trim((string) $employee->display_name)) !== 0) { ?><span class="text-body-secondary cb-approval-person-email">&lt;<?php echo hsc($employee->email);?>&gt;</span><?php } ?>
			<span class="text-body-secondary cb-approval-asked"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($employee->requested_at ? KenedoTimeHelper::getFormatted($employee->requested_at, 'date') : '');?></span>
		</div>

		<div class="card-body cb-approval-body">

			<section class="cb-approval-section cb-approval-told">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_TOLD', 'What they told you');?></h3>
				<p class="text-body-secondary small mb-2"><?php echo KText::_('ACCOUNT_REQUEST_TOLD_HINT_PARTNER', 'For your information - your own company data is what counts.');?></p>
				<div class="fw-semibold cb-approval-company"><?php echo hsc($employee->company_name);?></div>
				<?php if ($address !== '') { ?><div class="cb-approval-address"><?php echo hsc($address);?></div><?php } ?>

				<dl class="cb-approval-facts">
					<?php foreach ($facts as $name) {
						if (isset($info[$name]) && trim((string) $info[$name]) !== '' && isset($this->applicationFields[$name])) { ?>
							<div class="cb-approval-fact"><dt><?php echo hsc($this->applicationFields[$name]['label']);?></dt><dd><?php echo hsc(($this->applicationFields[$name]['input'] === 'currency') ? ConfigboxDocumentCurrency::describe($info[$name]) : $info[$name]);?></dd></div>
						<?php }
					}
					if ($contact !== '') { ?>
						<div class="cb-approval-fact"><dt><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person');?></dt><dd><?php echo hsc($contact);?></dd></div>
					<?php } ?>
				</dl>

				<?php if (isset($info['application_note']) && trim((string) $info['application_note']) !== '') { ?>
					<blockquote class="cb-approval-quote cb-approval-note"><?php echo nl2br(hsc($info['application_note']));?></blockquote>
				<?php } ?>
			</section>

			<section class="cb-approval-section cb-approval-decide">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_DECIDE', 'Your decision');?></h3>

				<?php if ($employee->similar) { ?>
					<div class="alert alert-info py-2 px-3 mb-2 cb-approval-similar" role="status">
						<div class="fw-semibold"><?php echo KText::_('COMMERCE2_PARTNER_SIMILAR_OWN_TITLE', 'Sounds like one of your sales partners:');?></div>
						<?php foreach ($employee->similar as $similar) { ?>
							<div class="d-flex flex-wrap align-items-center gap-2 cb-approval-similar-item" data-partner-id="<?php echo (int) $similar->id;?>">
								<span>
									<?php echo hsc($similar->company_name);?>
									<?php $where = trim(implode(', ', array_filter(array(trim((string) $similar->partner_code), trim((string) $similar->city), ConfigboxCountryHelper::getRegionLine((string) $similar->country_code)))));
									if ($where !== '') { ?><span class="text-body-secondary">· <?php echo hsc($where);?></span><?php } ?>
								</span>
								<button type="button" class="btn btn-sm btn-outline-primary cb-approval-use-similar" data-partner-id="<?php echo (int) $similar->id;?>"><?php echo KText::_('COMMERCE2_PARTNER_SIMILAR_CHOOSE', 'Choose it');?></button>
							</div>
						<?php } ?>
					</div>
				<?php } ?>

				<?php // Without the permission "Decide approvals" the request is there to see (ConfigboxApprovals).
				if (!$mayDecide) { ?>
					<div class="alert alert-secondary py-2 px-3 mb-0 cb-approval-locked" role="note">
						<?php echo KText::_('COMMERCE2_REQUESTS_LOCKED', 'You can see this request. Approving and declining is done by the administration of your store.');?>
					</div>
				<?php } else { ?>

				<div class="cb-approval-company-choice">

					<?php if ($this->existingPartners) { ?>
						<div class="form-label mb-1"><?php echo KText::_('COMMERCE2_PARTNER_CHOICE_WORKS_FOR', 'Approve as an employee of');?></div>
						<div class="d-flex align-items-start gap-2 mb-2 cb-approval-existing">
							<div class="flex-grow-1">
								<select class="form-select make-me-chosen cb-approval-existing-partner<?php echo $this->getCardInvalidClass($card, 'existing_partner_id');?>" data-always-search="1" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_SELECT', 'Select a sales partner'));?>" data-placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_SELECT', 'Select a sales partner'));?>" name="existing_partner_id" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_SELECT', 'Select a sales partner'));?>" data-msg-required="<?php echo hsc(KText::_('COMMERCE2_PARTNER_JOIN_CHOOSE', 'Choose the company the applicant belongs to.'));?>"<?php echo $this->getCardAriaInvalid($card, 'existing_partner_id');?>>
									<option value=""><?php echo KText::_('COMMERCE2_PARTNER_SELECT', 'Select a sales partner');?></option>
									<?php foreach ($this->existingPartners as $existingId => $existingName) { ?>
										<option value="<?php echo (int) $existingId;?>"<?php echo ((int) $existingId === $chosenPartnerId) ? ' selected="selected"' : '';?>><?php echo hsc($existingName);?></option>
									<?php } ?>
								</select>
								<?php echo $this->getCardIssueNote($card, 'existing_partner_id');?>
							</div>
							<button type="submit" name="decision" value="approve_existing" class="btn <?php echo $startWithNew ? 'btn-outline-secondary' : 'btn-success';?> cb-approve-button">
								<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
								<?php echo KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?>
							</button>
						</div>
					<?php } ?>

					<?php // The second way folds away while one of the store's partners is the likely answer;
					      // with no partner to choose from it is the only way and does not fold. ?>
					<?php if ($this->existingPartners) { ?>
					<details class="card cb-fold mb-2 cb-approval-create"<?php echo $createOpen ? ' open' : '';?>>
						<summary class="card-header cb-fold-summary" aria-expanded="<?php echo $createOpen ? 'true' : 'false';?>"><span class="cb-fold-chevron" aria-hidden="true"></span><span><?php echo KText::_('COMMERCE2_PARTNER_CREATE_INTRO', 'Not one of your companies yet? Create it from what they told you:');?></span></summary>
					<?php } else { ?>
					<div class="card mb-2 cb-approval-create">
						<div class="card-header"><?php echo KText::_('COMMERCE2_PARTNER_CREATE_INTRO', 'Not one of your companies yet? Create it from what they told you:');?></div>
					<?php } ?>
						<div class="card-body">
							<input class="form-control cb-approval-company-name<?php echo $this->getCardInvalidClass($card, 'company_name');?>" type="text" name="company_name" maxlength="255" value="<?php echo hsc($this->getCardValue($card, 'company_name', $employee->company_name));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name'));?>" data-msg-required="<?php echo hsc(sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name')));?>"<?php echo $this->getCardAriaInvalid($card, 'company_name');?> />
							<?php echo $this->getCardIssueNote($card, 'company_name');?>
							<?php if ($this->managers) { ?>
								<div class="d-flex align-items-center gap-2 mt-2">
									<label class="text-nowrap" for="cb-approval-manager-<?php echo $eid;?>"><?php echo KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGER', 'Regional sales manager');?></label>
									<select class="form-select cb-approval-manager" id="cb-approval-manager-<?php echo $eid;?>" name="regional_sales_manager_id">
										<option value="0"><?php echo KText::_('COMMERCE2_PARTNER_MANAGER_LATER', 'Choose later');?></option>
										<?php foreach ($this->managers as $managerId => $managerName) { ?>
											<option value="<?php echo (int) $managerId;?>"<?php echo ((int) $managerId === $chosenManagerId) ? ' selected="selected"' : '';?>><?php echo hsc($managerName);?></option>
										<?php } ?>
									</select>
								</div>
							<?php } ?>
							<div class="text-body-secondary small mt-2"><?php echo KText::_('COMMERCE2_PARTNER_CREATE_HINT', 'The company is added as a sales partner with the name, address and VAT ID from the request, and the person is put in it. You complete it afterwards - partner code, prices, commission, territories.');?></div>
							<button type="submit" name="decision" value="approve_new" class="btn <?php echo $startWithNew ? 'btn-success' : 'btn-outline-secondary';?> mt-3 cb-create-company-button">
								<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
								<?php echo KText::_('COMMERCE2_PARTNER_CREATE_AND_APPROVE', 'Create company and approve');?>
							</button>
						</div>
					<?php echo $this->existingPartners ? '</details>' : '</div>';?>
				</div>

				<label class="form-label mb-1" for="cb-approval-note-<?php echo $eid;?>"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_MESSAGE_PERSON', 'Message to the person');?></label>
				<textarea class="form-control mb-2 cb-approval-message" id="cb-approval-note-<?php echo $eid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"><?php echo hsc($this->getCardValue($card, 'decision_note', ''));?></textarea>

				<div class="cb-approval-actions">
					<button type="submit" name="decision" value="reject" class="btn btn-outline-danger cb-reject-button">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
					</button>
					<?php if ($this->welcomeAuto) { ?>
						<span class="text-body-secondary small"><?php echo KText::_('COMMERCE2_PARTNER_APPROVE_SENDS_WELCOME', 'Approving sends the welcome e-mail.');?></span>
					<?php } ?>
				</div>

				<?php } ?>
			</section>

		</div>
	</form>
</div>
