<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdmincustomer $this */
?>
<div <?php echo $this->getViewAttributes();?>>

	<form data-view="<?php echo hsc($this->view);?>" class="cb-form" method="post" enctype="multipart/form-data" action="<?php echo hsc($this->formAction);?>" data-record="<?php echo hsc(json_encode($this->getRecordForClient()));?>" data-properties="<?php echo hsc(json_encode($this->properties));?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

		<?php echo (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks) : ''; ?>
		<?php if (!empty($this->pageTitle)) { ?><h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1><?php } ?>

		<div class="cb-messages">
			<div class="cb-messages-error alert alert-danger"></div>
			<div class="cb-messages-notice alert alert-success"></div>
		</div>

		<div class="cb-customer-data">
			<?php echo $this->customerFormHtml;?>
		</div>

		<?php $this->renderView('vatidcheck');?>

		<?php if (ConfigboxTaxReport::isOffered()) { $this->renderView('taxexemptions'); } ?>

		<?php if (!empty($this->recordUsage)) { ?>
			<div class="cb-item-usage">
				<div class="cb-usage-message"><?php echo KText::_('The item is in use in the following entries:');?></div>
				<?php foreach ($this->recordUsage as $fieldName=>$items) { ?>
					<?php foreach ($items as $item) { ?>
						<div>
							<span class="cb-usage-entry-name"><?php echo hsc($fieldName);?></span> - <a class="kenedo-new-tab cb-usage-entry-link" href="<?php echo $item->link;?>"><?php echo hsc($item->title);?></a>
						</div>
					<?php } ?>
				<?php } ?>
			</div>
		<?php } ?>

		<div class="cb-hidden-fields">
			<input type="hidden" id="option" 		name="option" 			value="<?php echo hsc($this->component);?>" />
			<input type="hidden" id="controller"	name="controller" 		value="<?php echo hsc($this->controllerName);?>" />
			<input type="hidden" id="task" 			name="task" 			value="" />
			<!-- record ID is skipped here because customer ID field comes from the customerform view -->
			<input type="hidden" id="lang"			name="lang" 			value="<?php echo hsc(KenedoPlatform::p()->getLanguageUrlCode());?>" />
			<!-- unencoded return url "<?php echo $this->returnUrl;?>" -->
			<input type="hidden" id="return" 		name="return" 			value="<?php echo KLink::base64UrlEncode($this->returnUrl);?>" />
			<input type="hidden" id="form_custom_1" name="form_custom_1" 	value="<?php echo hsc(KRequest::getString('form_custom_1'));?>" />
			<input type="hidden" id="form_custom_2" name="form_custom_2" 	value="<?php echo hsc(KRequest::getString('form_custom_2'));?>" />
			<input type="hidden" id="form_custom_3" name="form_custom_3" 	value="<?php echo hsc(KRequest::getString('form_custom_3'));?>" />
			<input type="hidden" id="form_custom_4" name="form_custom_4" 	value="<?php echo hsc(KRequest::getString('form_custom_4'));?>" />

			<input type="hidden"
			       id="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
			       name="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
			       value="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenValue());?>" />

		</div>

		<div class="clear"></div>

	</form>

	<?php if ($this->canHaveCompany) {
		$companyTypes = ConfigboxCommerce2Company::getTypes(); ?>
		<div class="card mt-3 cb-customer-company">
			<div class="card-body">
				<h2 class="h6"><?php echo KText::_('COMMERCE2_TITLE_COMPANY', 'Company');?></h2>

				<?php if ($this->company) { ?>

					<div class="d-flex flex-wrap align-items-center gap-2">
						<a class="fw-semibold cb-customer-company-link" href="<?php echo $this->urlCompany;?>"><?php echo hsc($this->company->company_name);?></a>
						<span class="badge border text-body fw-normal cb-customer-company-type"><?php echo hsc(isset($companyTypes[$this->company->company_type]) ? $companyTypes[$this->company->company_type] : $this->company->company_type);?></span>
						<?php if ($this->company->status !== 'approved') { ?><span class="badge text-bg-secondary"><?php echo KText::_('COMMERCE2_PARTNER_STATUS_SUSPENDED', 'Suspended');?></span><?php } ?>
					</div>
					<div class="small text-body-secondary mt-1 cb-customer-company-group">
						<?php if ($this->companyGroupTitle !== '') { ?>
							<?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_GROUP_FROM_COMPANY', 'The customer group comes from the company: %s. The group chosen above only counts while the customer belongs to no company.'), $this->companyGroupTitle));?>
						<?php } else { ?>
							<?php echo KText::_('COMMERCE2_CUSTOMER_GROUP_OWN', 'The company names no customer group, so the group chosen above counts.');?>
						<?php } ?>
					</div>

				<?php } else { ?>

					<p class="small text-body-secondary mb-2 cb-customer-no-company"><?php echo KText::_('COMMERCE2_CUSTOMER_NO_COMPANY', 'This customer belongs to no company. Create one from the data above - company name, address and VAT ID - and the customer is put in it. Colleagues are added on the company afterwards.');?></p>

					<form method="post" action="<?php echo $this->urlCreateCompany;?>" class="input-group input-group-sm cb-create-company-form">
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="customer_id" value="<?php echo (int) $this->record->id;?>" />
						<select class="form-select cb-create-company-type" name="company_type" aria-label="<?php echo hsc(KText::_('COMMERCE2_COMPANY_LABEL_TYPE', 'Type'));?>">
							<?php foreach ($companyTypes as $type => $label) { ?>
								<option value="<?php echo hsc($type);?>"><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
						<button type="submit" class="btn btn-primary cb-create-company-button">
							<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
							<?php echo KText::_('COMMERCE2_CUSTOMER_CREATE_COMPANY', 'Create company and assign');?>
						</button>
					</form>

					<script>
						(() => {
							const form = document.querySelector('.cb-create-company-form');
							form?.addEventListener('submit', () => {
								const button = form.querySelector('.cb-create-company-button');
								button.querySelector('.spinner-border').classList.remove('d-none');
								button.classList.add('disabled');
							});
						})();
					</script>

				<?php } ?>
			</div>
		</div>
	<?php } ?>
	<?php if ($this->showSignInSecurity) {
		$protecting = array_filter($this->signInFactors, function($factor) { return $factor['kind'] !== 'backup_codes'; }); ?>
		<div class="card mt-3 cb-customer-signin-security">
			<div class="card-body">
				<h2 class="h6"><?php echo KText::_('ACCOUNT_SECURITY_SETTINGS_TITLE', 'Sign-in security');?></h2>

				<p class="small text-body-secondary mb-2 cb-signin-policy"><?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_ADMIN_POLICY', '%1$s - second step: %2$s'), $this->signInKindLabel, $this->signInPolicy));?></p>

				<?php if ($this->signInFactors) { ?>
					<table class="table table-sm align-middle mb-3 cb-signin-factors">
						<thead>
							<tr>
								<th scope="col"><?php echo KText::_('ACCOUNT_SECURITY_ADMIN_FACTOR', 'Way to confirm');?></th>
								<th scope="col"><?php echo KText::_('ACCOUNT_SECURITY_ADMIN_ADDED', 'Added');?></th>
								<th scope="col"><?php echo KText::_('ACCOUNT_SECURITY_ADMIN_LAST_USED', 'Last used');?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($this->signInFactors as $factor) { ?>
								<tr class="cb-signin-factor" data-kind="<?php echo hsc($factor['kind']);?>">
									<td>
										<?php echo hsc(ConfigboxAccountSecurity::getFactorKindLabel($factor['kind']));?>
										<?php if ($factor['kind'] === 'backup_codes') { ?>
											<span class="text-body-secondary">(<?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_BACKUP_LEFT', '%d of 10 codes left'), (int) $factor['remaining']));?>)</span>
										<?php } elseif ($factor['title'] !== '') { ?>
											<span class="text-body-secondary">- <?php echo hsc($factor['title']);?></span>
										<?php } ?>
									</td>
									<td><?php echo ($factor['createdAt'] !== '') ? hsc(ConfigboxAccountSecurity::formatDate($factor['createdAt'])) : '<span class="text-body-secondary">-</span>';?></td>
									<td><?php echo ($factor['lastUsedAt'] !== '') ? hsc(ConfigboxAccountSecurity::formatDate($factor['lastUsedAt'])) : '<span class="text-body-secondary">'.KText::_('ACCOUNT_SECURITY_NEVER_USED', 'Not used yet').'</span>';?></td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
				<?php } else { ?>
					<p class="small mb-3 cb-signin-none"><span class="badge border text-body fw-normal"><?php echo KText::_('ACCOUNT_SECURITY_STATE_OFF', 'Password only');?></span> <?php echo KText::_('ACCOUNT_SECURITY_ADMIN_NONE', 'This customer signs in with the password alone.');?></p>
				<?php } ?>

				<?php if ($protecting) { ?>
					<details class="cb-signin-reset">
						<summary class="btn btn-sm btn-outline-danger"><?php echo KText::_('ACCOUNT_SECURITY_RESET_BUTTON', 'Reset two-factor sign-in');?></summary>
						<form method="post" action="<?php echo $this->urlResetSignIn;?>" class="mt-2 cb-signin-reset-form">
							<p class="small text-body-secondary"><?php echo KText::_('ACCOUNT_SECURITY_RESET_TEXT', 'Their authenticator apps, backup codes and passkeys are removed. They sign in with their password only and are asked to set up again. They get an e-mail about it. Only do this when you are sure it is them - for example after a call to a number you know.');?></p>
							<input type="hidden" name="customer_id" value="<?php echo (int) $this->record->id;?>" />
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<label class="form-label" for="cb-signin-reset-reason"><?php echo KText::_('ACCOUNT_SECURITY_RESET_REASON', 'Why (kept in the log)');?></label>
							<textarea class="form-control form-control-sm mb-2" id="cb-signin-reset-reason" name="reason" rows="2" required></textarea>
							<button type="submit" class="btn btn-sm btn-danger cb-signin-reset-submit">
								<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
								<?php echo KText::_('ACCOUNT_SECURITY_RESET_CONFIRM', 'Reset');?>
							</button>
						</form>
					</details>
					<script>
						(() => {
							const form = document.querySelector('.cb-signin-reset-form');
							form?.addEventListener('submit', () => {
								const button = form.querySelector('.cb-signin-reset-submit');
								button.querySelector('.spinner-border').classList.remove('d-none');
								button.classList.add('disabled');
							});
						})();
					</script>
				<?php } ?>

				<?php if ($this->signInResets) { ?>
					<h3 class="h6 mt-3"><?php echo KText::_('ACCOUNT_SECURITY_ADMIN_RESETS', 'Resets');?></h3>
					<ul class="list-unstyled small mb-0 cb-signin-resets">
						<?php foreach ($this->signInResets as $reset) { ?>
							<li class="mb-1 cb-signin-reset-entry">
								<strong><?php echo hsc(ConfigboxAccountSecurity::formatDate($reset->created_at));?></strong>
								<?php echo hsc(sprintf(KText::_('ACCOUNT_SECURITY_ADMIN_RESET_BY', 'by %s'), $reset->reset_by_name));?>:
								<span class="cb-signin-reset-reason"><?php echo hsc($reset->reason);?></span>
								<?php if (trim((string) $reset->removed) !== '') { ?>
									<span class="text-body-secondary">(<?php echo hsc(str_replace("\n", ', ', $reset->removed));?>)</span>
								<?php } ?>
							</li>
						<?php } ?>
					</ul>
				<?php } ?>
			</div>
		</div>
	<?php } ?>

	<?php $this->renderView('signinlock'); ?>

	<?php if ($this->agentConnections) { ?>
		<div class="card mt-3 cb-customer-agents">
			<div class="card-body">
				<h2 class="h6"><?php echo KText::_('AGENT_CUSTOMER_AGENTS_TITLE', 'Connected AI agents');?></h2>
				<p class="small text-body-secondary mb-2"><?php echo KText::_('AGENT_CUSTOMER_AGENTS_TEXT', 'The agents this customer connected, under the names they gave them. The customer turns an agent off and sets its limits in their account.');?></p>
				<ul class="list-group list-group-flush cb-customer-agent-list">
					<?php foreach ($this->agentConnections as $connection) { ?>
						<li class="list-group-item px-0 d-flex flex-wrap align-items-center gap-2 cb-customer-agent" data-connection-id="<?php echo (int) $connection->connection_id;?>">
							<span class="fw-semibold cb-customer-agent-name"><?php echo hsc($connection->name);?></span>
							<?php if ($connection->app_name !== '' && mb_strtolower($connection->app_name) !== mb_strtolower($connection->name)) { ?>
								<span class="small text-body-secondary"><?php echo hsc(sprintf(KText::_('AGENT_PAGE_CONNECTION_APP', 'connected as %s'), $connection->app_name));?></span>
							<?php } ?>
							<?php if ($connection->revoked) { ?>
								<span class="badge text-bg-secondary"><?php echo KText::_('Turned off');?></span>
							<?php } ?>
							<span class="small text-body-secondary"><?php echo KText::_('Last used');?>: <?php echo $connection->last_used ? hsc(KenedoTimeHelper::getFormatted($connection->last_used)) : KText::_('Never');?></span>
							<a class="btn btn-sm btn-outline-primary ms-auto cb-customer-agent-activity" href="<?php echo $connection->activity_url;?>"><?php echo KText::_('AGENT_PAGE_SEE_ACTIVITY', 'See what it did');?></a>
						</li>
					<?php } ?>
				</ul>
			</div>
		</div>
	<?php } ?>

	<?php $this->renderView('privacy'); ?>
</div>
