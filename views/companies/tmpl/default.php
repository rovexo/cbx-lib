<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCompanies */

// Approvals where the partners are worked. Only on the full listing - a filtered or paged reload of
// the list replaces the list, not this.
if ($this->urlDecide && $this->queueOpen) {

	// What a card repeats of what the person said about their company, in this order.
	$facts = array('company_email', 'company_phone', 'website', 'tax_id', 'registration_number', 'contact_role', 'sales_region');
	?>
	<?php if (!$this->onlyRequests) { ?>

	<div class="cb-companies-head mb-3">

		<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
			<span class="small text-body-secondary cb-sales-partner-counts flex-grow-1">
				<?php echo (int) (isset($this->counts['sales_partner']) ? $this->counts['sales_partner'] : 0);?> <?php echo KText::_('COMMERCE2_COMPANY_COUNT_PARTNERS', 'sales partners');?>
				· <?php echo (int) (isset($this->counts['direct_customer']) ? $this->counts['direct_customer'] : 0);?> <?php echo KText::_('COMMERCE2_COMPANY_COUNT_DIRECT', 'direct customers');?>
				· <?php echo (int) (isset($this->counts['suspended']) ? $this->counts['suspended'] : 0);?> <?php echo KText::_('COMMERCE2_PARTNER_COUNT_SUSPENDED', 'suspended');?>
				· <?php echo (int) (isset($this->counts['rejected']) ? $this->counts['rejected'] : 0);?> <?php echo KText::_('COMMERCE2_PARTNER_COUNT_REQUESTS_DECLINED', 'requests declined');?>
			</span>
			<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-map-link" href="<?php echo $this->urlMap;?>"><?php echo KText::_('COMMERCE2_PARTNER_MAP_LINK', 'Map');?></a>
			<?php if ($this->urlMine) { ?>
				<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-mine-link" href="<?php echo $this->urlMine;?>"><?php echo KText::_('COMMERCE2_MANAGER_HOME_TITLE', 'My sales partners');?></a>
			<?php } ?>
			<?php if (!$this->isRestricted) { ?>
			<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-managers-link" href="<?php echo $this->urlManagers;?>"><?php echo KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers');?></a>
			<?php } ?>
			<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-sales-partner-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
			<?php } ?>
		</div>

		<?php if ($this->pending) { ?>
			<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2 cb-requests-waiting">
				<span class="flex-grow-1">
					<?php echo (count($this->pending) === 1) ? KText::_('COMMERCE2_REQUESTS_WAITING_ONE_REQUEST', 'One request waits for your decision.') : sprintf(KText::_('COMMERCE2_REQUESTS_WAITING_MANY_REQUESTS', '%s requests wait for your decision.'), count($this->pending));?>
				</span>
				<a class="btn btn-sm btn-primary ajax-target-link cb-requests-open" href="<?php echo $this->urlRequests;?>"><?php echo KText::_('COMMERCE2_REQUESTS_OPEN', 'Show the requests');?></a>
			</div>
		<?php } ?>

		<?php if ($this->withoutManager > 0) { ?>
			<div class="alert alert-warning py-2 small cb-partners-without-manager">
				<?php echo sprintf(KText::_('COMMERCE2_PARTNER_WITHOUT_MANAGER', 'Active sales partners without a regional sales manager: %s. Open them from the list below and choose one.'), (int) $this->withoutManager);?>
			</div>
		<?php } ?>

	</div>

	<?php } else { ?>

	<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-sales-partner-approvals mb-3">

		<?php // The screen's bar, as every list has it: title, then the buttons. ?>
		<div class="cb-toolbar">
			<h1 class="cb-title">
				<?php echo KText::_('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests');?>
				<span class="badge align-middle text-bg-warning cb-approvals-count<?php echo $this->pending ? '' : ' d-none';?>"><?php echo count($this->pending);?></span>
			</h1>
			<div class="cb-task-buttons">
				<a class="btn btn-outline-secondary ajax-target-link cb-requests-to-companies" href="<?php echo $this->urlCompanies;?>"><?php echo KText::_('COMMERCE2_REQUESTS_TO_COMPANIES', 'All companies');?></a>
				<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
				<a class="btn btn-outline-secondary ajax-target-link cb-sales-partner-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
				<?php } ?>
			</div>
		</div>

		<p class="text-body-secondary cb-requests-intro"><?php echo KText::_('COMMERCE2_REQUESTS_INTRO_BOTH', 'People who asked for an account in your shop - a sales partner account to sell with, or a company account to buy with. Approve each of them for one of your companies, or create the company from what they told you.');?></p>

		<?php // One list for both kinds of request; the buttons narrow it to one. ?>
		<div class="btn-group btn-group-sm mb-3 cb-requests-type-filter" role="group" aria-label="<?php echo hsc(KText::_('COMMERCE2_REQUEST_TYPE_FILTER', 'Kind of request'));?>">
			<?php foreach ($this->typeFilters as $filter) { ?>
				<a class="btn btn-outline-secondary<?php echo $filter['active'] ? ' active' : '';?> ajax-target-link cb-requests-type" data-request-type="<?php echo hsc($filter['type']);?>" href="<?php echo $filter['url'];?>"<?php echo $filter['active'] ? ' aria-current="true"' : '';?>>
					<?php echo hsc($filter['label']);?> <span class="badge text-bg-secondary cb-requests-type-count"><?php echo (int) $filter['count'];?></span>
				</a>
			<?php } ?>
		</div>
		<p class="text-body-secondary cb-sales-partner-counts">
				<?php echo (int) (isset($this->counts['sales_partner']) ? $this->counts['sales_partner'] : 0);?> <?php echo KText::_('COMMERCE2_COMPANY_COUNT_PARTNERS', 'sales partners');?>
				· <?php echo (int) (isset($this->counts['direct_customer']) ? $this->counts['direct_customer'] : 0);?> <?php echo KText::_('COMMERCE2_COMPANY_COUNT_DIRECT', 'direct customers');?>
				· <?php echo (int) (isset($this->counts['suspended']) ? $this->counts['suspended'] : 0);?> <?php echo KText::_('COMMERCE2_PARTNER_COUNT_SUSPENDED', 'suspended');?>
				· <?php echo (int) (isset($this->counts['rejected']) ? $this->counts['rejected'] : 0);?> <?php echo KText::_('COMMERCE2_PARTNER_COUNT_REQUESTS_DECLINED', 'requests declined');?>
			</p>

		<?php if (!$this->hasNotifyAddresses && ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2 cb-requests-nobody-notified">
				<span class="flex-grow-1"><?php echo KText::_('COMMERCE2_REQUESTS_NOBODY_NOTIFIED', 'Nobody is notified by e-mail when a request comes in. Enter the recipients in Settings, under Sales partners, in the field Who is notified about a new request.');?></span>
				<a class="alert-link text-nowrap ajax-target-link cb-requests-notify-settings" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_REQUESTS_OPEN_SETTINGS', 'Open the settings');?></a>
			</div>
		<?php } ?>

		<?php if (!$this->pending) { ?>
			<div class="card cb-approvals-empty">
				<div class="card-body text-body-secondary">
					<?php
					$typeRegistry = ConfigboxCommerce2CustomerArea::getRequestTypeRegistry();
					echo isset($typeRegistry[$this->requestType])
						? $typeRegistry[$this->requestType]['emptyText']
						: KText::_('COMMERCE2_REQUESTS_EMPTY', 'Nobody is waiting for an account. New requests show up here.');?>
				</div>
			</div>
		<?php } ?>

		<div class="row g-3">
			<?php foreach ($this->pending as $employee) {
				$eid = (int) $employee->id;
				$info = $employee->info;
				// The closest of the store's companies is the likely answer; none alike means a new one.
				$suggestedId = $employee->similar ? (int) $employee->similar[0]->id : 0;
				$startWithNew = (!$this->existingPartners || !$suggestedId);

				// Every kind of request but the sales partner's brings its own card (the registry names it).
				$typeDefinition = ConfigboxCommerce2CustomerArea::getRequestTypeDefinition($employee);
				if ($typeDefinition['card'] !== '') {
					require(__DIR__.'/'.$typeDefinition['card'].'.php');
					continue;
				}
				// A refused decision comes back to this card: the field marked, what was typed there again.
				$card = 'employee-'.$eid;
				$chosenPartnerId = (int) $this->getCardValue($card, 'existing_partner_id', $suggestedId);
				$chosenManagerId = (int) $this->getCardValue($card, 'regional_sales_manager_id', 0);
				?>
				<div class="col-12">
					<form method="post" action="<?php echo $this->urlDecide;?>" class="card h-100 cb-approval-card" data-employee-id="<?php echo $eid;?>" data-request-type="sales_partner"<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?>>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="employee_id" value="<?php echo $eid;?>" />
						<div class="card-body">

							<div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
								<span class="badge text-bg-info cb-approval-type"><?php echo KText::_('COMMERCE2_REQUEST_TYPE_PARTNER', 'Sales partner');?></span>
								<span class="h5 m-0 cb-approval-person"><?php echo hsc($employee->display_name);?></span>
								<?php if (!empty($employee->email) && strcasecmp(trim((string) $employee->email), trim((string) $employee->display_name)) !== 0) { ?><span class="text-body-secondary cb-approval-person-email">&lt;<?php echo hsc($employee->email);?>&gt;</span><?php } ?>
								<span class="text-body-secondary ms-auto"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_REQUESTED_AT', 'Asked');?> <?php echo hsc($employee->requested_at ? KenedoTimeHelper::getFormatted($employee->requested_at, 'date') : '');?></span>
							</div>

							<div class="mb-2 cb-approval-told">
								<div class="text-body-secondary mb-1"><?php echo KText::_('COMMERCE2_PARTNER_TOLD_TITLE', 'What they say about their company - for your information, your own company data is what counts');?></div>
								<div class="fw-semibold cb-approval-company"><?php echo hsc($employee->company_name);?></div>
								<?php
								$address = trim(implode(', ', array_filter(array(
									trim((string) (isset($info['address_line1']) ? $info['address_line1'] : '')),
									trim(trim((string) (isset($info['postal_code']) ? $info['postal_code'] : '')).' '.trim((string) (isset($info['city']) ? $info['city'] : ''))),
									trim((string) (isset($info['country_code']) ? $info['country_code'] : '')),
								))));
								if ($address !== '') { ?><div class="cb-approval-address"><?php echo hsc($address);?></div><?php }

								foreach ($facts as $name) {
									if (isset($info[$name]) && trim((string) $info[$name]) !== '' && isset($this->applicationFields[$name])) { ?>
										<div><span class="text-body-secondary"><?php echo hsc($this->applicationFields[$name]['label']);?>:</span> <?php echo hsc(($this->applicationFields[$name]['input'] === 'currency') ? ConfigboxDocumentCurrency::describe($info[$name]) : $info[$name]);?></div>
									<?php }
								}

								$contact = trim(trim((string) (isset($info['contact_first_name']) ? $info['contact_first_name'] : '')).' '.trim((string) (isset($info['contact_last_name']) ? $info['contact_last_name'] : '')));
								if ($contact !== '') { ?>
									<div><span class="text-body-secondary"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person');?>:</span> <?php echo hsc($contact);?></div>
								<?php } ?>
							</div>

							<?php if (isset($info['application_note']) && trim((string) $info['application_note']) !== '') { ?>
								<blockquote class="border-start border-3 ps-2 mb-2 cb-approval-note"><?php echo nl2br(hsc($info['application_note']));?></blockquote>
							<?php } ?>

							<?php if ($employee->similar) { ?>
								<div class="alert alert-info py-2 px-3 mb-2 cb-approval-similar" role="status">
									<div class="fw-semibold"><?php echo KText::_('COMMERCE2_PARTNER_SIMILAR_OWN_TITLE', 'Sounds like one of your sales partners:');?></div>
									<?php foreach ($employee->similar as $similar) { ?>
										<div class="d-flex flex-wrap align-items-center gap-2 cb-approval-similar-item" data-partner-id="<?php echo (int) $similar->id;?>">
											<span>
												<?php echo hsc($similar->company_name);?>
												<?php $where = trim(implode(', ', array_filter(array(trim((string) $similar->partner_code), trim((string) $similar->city), trim((string) $similar->country_code)))));
												if ($where !== '') { ?><span class="text-body-secondary">· <?php echo hsc($where);?></span><?php } ?>
											</span>
											<button type="button" class="btn btn-sm btn-outline-primary cb-approval-use-similar" data-partner-id="<?php echo (int) $similar->id;?>"><?php echo KText::_('COMMERCE2_PARTNER_SIMILAR_CHOOSE', 'Choose it');?></button>
										</div>
									<?php } ?>
								</div>
							<?php } ?>

							<?php // Without the permission "Decide approvals" the request is there to see (ConfigboxApprovals).
							if (ConfigboxCommerce2ManagerScope::may('requests') == false || ConfigboxApprovals::mayDecideStore() == false) { ?>
								<div class="alert alert-secondary py-2 px-3 mb-0 cb-approval-locked" role="note">
									<?php echo KText::_('COMMERCE2_REQUESTS_LOCKED', 'You can see this request. Approving and declining is done by the administration of your store.');?>
								</div>
							<?php } else { ?>

							<div class="mb-2 cb-approval-company-choice">
								<div class="form-label mb-1"><?php echo KText::_('COMMERCE2_PARTNER_CHOICE_WORKS_FOR', 'Approve as an employee of');?></div>

								<?php if ($this->existingPartners) { ?>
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

								<div class="border rounded p-2 cb-approval-create">
									<div class="text-body-secondary mb-1"><?php echo KText::_('COMMERCE2_PARTNER_CREATE_INTRO', 'Not one of your companies yet? Create it from what they told you:');?></div>
									<div class="input-group">
										<input class="form-control cb-approval-company-name<?php echo $this->getCardInvalidClass($card, 'company_name');?>" type="text" name="company_name" maxlength="255" value="<?php echo hsc($this->getCardValue($card, 'company_name', $employee->company_name));?>" aria-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name'));?>" data-msg-required="<?php echo hsc(sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name')));?>"<?php echo $this->getCardAriaInvalid($card, 'company_name');?> />
										<button type="submit" name="decision" value="approve_new" class="btn <?php echo $startWithNew ? 'btn-success' : 'btn-outline-secondary';?> cb-create-company-button">
											<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
											<?php echo KText::_('COMMERCE2_PARTNER_CREATE_AND_APPROVE', 'Create company and approve');?>
										</button>
									</div>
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
									<div class="text-body-secondary mt-2"><?php echo KText::_('COMMERCE2_PARTNER_CREATE_HINT', 'The company is added as a sales partner with the name, address and VAT ID from the request, and the person is put in it. You complete it afterwards - partner code, prices, commission, territories.');?></div>
								</div>
							</div>

							<label class="form-label mb-1" for="cb-approval-note-<?php echo $eid;?>"><?php echo KText::_('COMMERCE2_PARTNER_LABEL_MESSAGE_PERSON', 'Message to the person');?></label>
							<textarea class="form-control mb-2 cb-approval-message" id="cb-approval-note-<?php echo $eid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('COMMERCE2_PARTNER_REQUEST_NOTE_PLACEHOLDER', 'Optional - shown to them with your decision'));?>"><?php echo hsc($this->getCardValue($card, 'decision_note', ''));?></textarea>

							<div class="d-flex flex-wrap align-items-center gap-2">
								<button type="submit" name="decision" value="reject" class="btn btn-outline-danger cb-reject-button">
									<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
									<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
								</button>
								<?php if ($this->welcomeAuto) { ?>
									<span class="text-body-secondary ms-auto"><?php echo KText::_('COMMERCE2_PARTNER_APPROVE_SENDS_WELCOME', 'Approving sends the welcome e-mail.');?></span>
								<?php } ?>
							</div>

							<?php } ?>

						</div>
					</form>
				</div>
			<?php } ?>
		</div>

		<?php // The cards' behaviour - what each button needs, the busy state - is configbox/accountRequests. ?>

	</div>
	</div>

	<?php } ?>
<?php }
elseif (ConfigboxViewCompanies::showsRequests()) { ?>
	<div class="alert alert-info cb-requests-off"><?php echo hsc(KText::_('COMMERCE2_REQUESTS_OFF', 'There are no account requests: sales partners are switched off, and company accounts are open to everyone. Change either in Settings.'));?></div>
<?php }

// The requests have the screen to themselves; the companies are the list.
if (ConfigboxViewCompanies::showsRequests()) {
	return;
}

require(KPATH_LISTING_TMPL);
