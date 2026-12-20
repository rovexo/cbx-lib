<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One card of the Account requests screen: a request for a company account (a customer who buys for
 * themselves). Rendered by default.php for each request ($this->request).
 *
 * Like every request card: the head (kind, who, when), then "What they told you" and "Your decision"
 * side by side on a wide screen. Setting the company up from the request comes first; adding the person
 * to a company account the store has folds away unless one sounds like theirs or the server refused it.
 *
 * @var $this ConfigboxViewCompanies
 */
$employee = $this->request;
$eid = (int) $employee->id;
$info = $employee->info;
$suggestedId = $this->requestSuggestedCompanyId;

$startWithNewCompany = (!$this->existingDirectCompanies || !$suggestedId);

// A refused decision comes back to this card: the field marked, what was typed there again.
$card = 'employee-'.$eid;
$chosenCompanyId = (int) $this->getCardValue($card, 'existing_partner_id', $suggestedId);
$chosenGroupId = (int) $this->getCardValue($card, 'customer_group_id', 0);

$countryName = !empty($info['country_id']) ? (string) ConfigboxCountryHelper::getCountryName((int) $info['country_id']) : ConfigboxCountryHelper::getRegionLine(isset($info['country_code']) ? $info['country_code'] : '');
$stateName = !empty($info['state_id']) ? (string) ConfigboxCountryHelper::getStateName((int) $info['state_id']) : '';

$addressParts = array_filter(array(
	trim((string) (isset($info['address_line1']) ? $info['address_line1'] : '')),
	trim((string) (isset($info['address_line2']) ? $info['address_line2'] : '')),
	trim(trim((string) (isset($info['postal_code']) ? $info['postal_code'] : '')).' '.trim((string) (isset($info['city']) ? $info['city'] : ''))),
	trim($stateName),
	trim($countryName),
));

$joinOpen = ($suggestedId > 0 || $this->getCardInvalidClass($card, 'existing_partner_id') !== '');

$contact = trim(trim((string) (isset($info['contact_first_name']) ? $info['contact_first_name'] : '')).' '.trim((string) (isset($info['contact_last_name']) ? $info['contact_last_name'] : '')));
?>
<div class="col-12">
	<form method="post" action="<?php echo $this->urlDecide;?>" class="card h-100 cb-approval-card cb-approval-card-company" data-employee-id="<?php echo $eid;?>" data-request-type="direct_customer"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="employee_id" value="<?php echo $eid;?>" />
		<input type="hidden" name="request_type" value="<?php echo hsc($this->requestType);?>" />
		<div class="card-header cb-approval-head">
				<span class="badge text-bg-secondary cb-approval-type"><?php echo KText::_('COMMERCE2_REQUEST_TYPE_DIRECT', 'Direct customer');?></span>
				<span class="h5 m-0 cb-approval-person"><?php echo hsc($employee->display_name);?></span>
				<?php if (!empty($employee->email) && strcasecmp(trim((string) $employee->email), trim((string) $employee->display_name)) !== 0) { ?><span class="text-body-secondary cb-approval-person-email">&lt;<?php echo hsc($employee->email);?>&gt;</span><?php } ?>
				<span class="text-body-secondary cb-approval-asked"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($employee->requested_at ? KenedoTimeHelper::getFormatted($employee->requested_at, 'date') : '');?></span>
		</div>

		<div class="card-body cb-approval-body">

			<section class="cb-approval-section cb-approval-told">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_TOLD', 'What they told you');?></h3>
				<p class="text-body-secondary small mb-2"><?php echo KText::_('ACCOUNT_REQUEST_TOLD_HINT_CUSTOMER', 'They ask for a company account to buy with.');?></p>
				<div class="fw-semibold cb-approval-company"><?php echo hsc($employee->company_name);?></div>
				<?php if ($addressParts) { ?><div class="cb-approval-address"><?php echo hsc(implode(', ', $addressParts));?></div><?php } ?>

				<dl class="cb-approval-facts">
					<?php foreach (array('tax_id', 'company_phone') as $name) {
						if (isset($info[$name]) && trim((string) $info[$name]) !== '' && isset($this->companyRequestFields[$name])) { ?>
							<div class="cb-approval-fact"><dt><?php echo hsc($this->companyRequestFields[$name]['label']);?></dt><dd><?php echo hsc(($this->companyRequestFields[$name]['input'] === 'currency') ? ConfigboxDocumentCurrency::describe($info[$name]) : $info[$name]);?></dd></div>
						<?php }
					}
					if ($contact !== '') { ?>
						<div class="cb-approval-fact"><dt><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person');?></dt><dd><?php echo hsc($contact);?></dd></div>
					<?php } ?>
				</dl>

				<?php if (isset($info['purchase_intent']) && trim((string) $info['purchase_intent']) !== '') { ?>
					<div class="cb-approval-intent">
						<div class="cb-approval-quote-label"><?php echo KText::_('COMMERCE2_CUSTOMER_INTENT_TITLE', 'What they plan to buy');?></div>
						<blockquote class="cb-approval-quote"><?php echo nl2br(hsc($info['purchase_intent']));?></blockquote>
					</div>
				<?php } ?>

				<?php if (isset($info['application_note']) && trim((string) $info['application_note']) !== '') { ?>
					<blockquote class="cb-approval-quote cb-approval-note"><?php echo nl2br(hsc($info['application_note']));?></blockquote>
				<?php } ?>
			</section>

			<section class="cb-approval-section cb-approval-decide">
				<h3 class="cb-approval-section-title"><?php echo KText::_('ACCOUNT_REQUEST_SECTION_DECIDE', 'Your decision');?></h3>

			<?php if ($employee->similar) { ?>
				<div class="alert alert-info py-2 px-3 mb-2 cb-approval-similar" role="status">
					<div class="fw-semibold"><?php echo KText::_('COMMERCE2_CUSTOMER_SIMILAR_OWN_TITLE', 'Sounds like a company account you have already:');?></div>
					<?php foreach ($employee->similar as $similar) { ?>
						<div class="d-flex flex-wrap align-items-center gap-2 cb-approval-similar-item" data-partner-id="<?php echo (int) $similar->id;?>">
							<span>
								<?php echo hsc($similar->company_name);?>
								<?php $where = trim(implode(', ', array_filter(array(trim((string) $similar->city), ConfigboxCountryHelper::getRegionLine((string) $similar->country_code)))));
								if ($where !== '') { ?><span class="text-body-secondary">· <?php echo hsc($where);?></span><?php } ?>
							</span>
							<button type="button" class="btn btn-sm btn-outline-primary cb-approval-use-similar" data-partner-id="<?php echo (int) $similar->id;?>"><?php echo KText::_('COMMERCE2_PARTNER_SIMILAR_CHOOSE', 'Choose it');?></button>
						</div>
					<?php } ?>
				</div>
			<?php } ?>

			<div class="cb-approval-company-choice">

				<div class="card mb-2 cb-approval-create">
					<div class="card-header"><?php echo KText::_('COMMERCE2_CUSTOMER_CREATE_INTRO', 'Set up the company account from what they told you');?></div>
					<div class="card-body">
					<input class="form-control cb-approval-company-name<?php echo $this->getCardInvalidClass($card, 'company_name');?>" type="text" name="company_name" maxlength="255" value="<?php echo hsc($this->getCardValue($card, 'company_name', $employee->company_name));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name'));?>" data-msg-required="<?php echo hsc(sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name')));?>"<?php echo $this->getCardAriaInvalid($card, 'company_name');?> />
					<?php echo $this->getCardIssueNote($card, 'company_name');?>
					<?php if ($this->customerGroups) { ?>
						<div class="d-flex align-items-center gap-2 mt-2">
							<label class="text-nowrap" for="cb-approval-group-<?php echo $eid;?>"><?php echo KText::_('COMMERCE2_CUSTOMER_GROUP_LABEL', 'Customer group');?></label>
							<div class="flex-grow-1">
								<select class="form-select cb-approval-group<?php echo $this->getCardInvalidClass($card, 'customer_group_id');?>" id="cb-approval-group-<?php echo $eid;?>" name="customer_group_id"<?php echo $this->getCardAriaInvalid($card, 'customer_group_id');?>>
									<option value="0"><?php echo KText::_('COMMERCE2_CUSTOMER_GROUP_KEEP', 'None - everybody keeps the group of their own account');?></option>
									<?php foreach ($this->customerGroups as $groupId => $groupTitle) { ?>
										<option value="<?php echo (int) $groupId;?>"<?php echo ((int) $groupId === $chosenGroupId) ? ' selected="selected"' : '';?>><?php echo hsc($groupTitle);?></option>
									<?php } ?>
								</select>
								<?php echo $this->getCardIssueNote($card, 'customer_group_id');?>
							</div>
						</div>
					<?php } ?>
					<div class="text-body-secondary small mt-2"><?php echo KText::_('COMMERCE2_CUSTOMER_CREATE_HINT', 'The company is added with the name, address and VAT ID from the request. The person administers it: they add colleagues and set roles and order limits in the customer area.');?></div>
					<button type="submit" name="decision" value="approve_new" class="btn <?php echo $startWithNewCompany ? 'btn-success' : 'btn-outline-secondary';?> mt-3 cb-create-company-button">
						<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
						<?php echo KText::_('COMMERCE2_PARTNER_CREATE_AND_APPROVE', 'Create company and approve');?>
					</button>
					</div>
				</div>

				<?php if ($this->existingDirectCompanies) { ?>
					<details class="card cb-fold mb-2 cb-approval-join"<?php echo $joinOpen ? ' open' : '';?>>
					<summary class="card-header cb-fold-summary" aria-expanded="<?php echo $joinOpen ? 'true' : 'false';?>"><span class="cb-fold-chevron" aria-hidden="true"></span><span><?php echo KText::_('COMMERCE2_CUSTOMER_JOIN_INTRO', 'Or add them to a company account you have already');?></span></summary>
					<div class="card-body d-flex align-items-start gap-2 cb-approval-existing">
						<div class="flex-grow-1">
							<select class="form-select make-me-chosen cb-approval-existing-partner<?php echo $this->getCardInvalidClass($card, 'existing_partner_id');?>" data-always-search="1" placeholder="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_SELECT_COMPANY', 'Select a company'));?>" data-placeholder="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_SELECT_COMPANY', 'Select a company'));?>" name="existing_partner_id" aria-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_SELECT_COMPANY', 'Select a company'));?>" data-msg-required="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));?>"<?php echo $this->getCardAriaInvalid($card, 'existing_partner_id');?>>
								<option value=""><?php echo KText::_('COMMERCE2_CUSTOMER_SELECT_COMPANY', 'Select a company');?></option>
								<?php foreach ($this->existingDirectCompanies as $existingId => $existingName) { ?>
									<option value="<?php echo (int) $existingId;?>"<?php echo ((int) $existingId === $chosenCompanyId) ? ' selected="selected"' : '';?>><?php echo hsc($existingName);?></option>
								<?php } ?>
							</select>
							<?php echo $this->getCardIssueNote($card, 'existing_partner_id');?>
						</div>
						<button type="submit" name="decision" value="approve_existing" class="btn <?php echo $startWithNewCompany ? 'btn-outline-secondary' : 'btn-success';?> cb-approve-button">
							<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
							<?php echo KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?>
						</button>
					</div>
					</details>
				<?php } ?>
			</div>

			<label class="form-label mb-1" for="cb-approval-note-<?php echo $eid;?>"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_MESSAGE_PERSON', 'Message to the person');?></label>
			<textarea class="form-control mb-2 cb-approval-message" id="cb-approval-note-<?php echo $eid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_NOTE_PLACEHOLDER', 'Optional - part of the e-mail they get, and shown on their account page'));?>"><?php echo hsc($this->getCardValue($card, 'decision_note', ''));?></textarea>

			<div class="cb-approval-actions">
				<button type="submit" name="decision" value="reject" class="btn btn-outline-danger cb-reject-button">
					<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
					<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
				</button>
				<span class="text-body-secondary small"><?php echo KText::_('COMMERCE2_CUSTOMER_DECISION_SENDS_MAIL', 'They are told your decision by e-mail.');?></span>
			</div>
			</section>

		</div>
	</form>
</div>
