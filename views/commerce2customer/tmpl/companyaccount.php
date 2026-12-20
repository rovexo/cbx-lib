<?php
defined('CB_VALID_ENTRY') or die();
/**
 * How somebody without a company account gets one: what the store said about their request, the
 * request form (company accounts on request) or the form that sets the account up at once (company
 * accounts open to everyone). Used by the request page and by the area's company tab.
 *
 * @var $this ConfigboxViewCommerce2customer
 */

$isVisitor = ($this->state === 'visitor');
$showRequestForm = ($this->onRequest && ($isVisitor || in_array($this->companyState, array('none', 'rejected'), true)));
$showCreateForm = (!$this->onRequest && !$isVisitor && in_array($this->companyState, array('none', 'rejected', 'pending'), true));
?>

<?php if ($this->companyState === 'pending' && $this->request) { ?>
	<div class="cb-card c2p-card c2p-status c2p-status-pending commerce2-customer-request-status commerce2-customer-request-pending">
		<h2><?php echo KText::_('COMMERCE2_CUSTOMER_REQUEST_PENDING_TITLE', 'Your request is with us');?></h2>
		<p><?php echo KText::_('COMMERCE2_CUSTOMER_REQUEST_PENDING', 'We have your request for a company account and get back to you by e-mail. Until then you can order as a private customer.');?></p>
		<dl class="c2p-facts commerce2-customer-request-facts">
			<dt><?php echo KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name');?></dt>
			<dd class="commerce2-customer-request-company"><?php echo hsc($this->request->company_name);?></dd>
			<dt><?php echo KText::_('COMMERCE2_CUSTOMER_REQUEST_SENT_ON', 'Sent on');?></dt>
			<dd><?php echo hsc($this->request->requested_at ? KenedoTimeHelper::getFormatted($this->request->requested_at, 'date') : '');?></dd>
		</dl>
	</div>
<?php } ?>

<?php if ($this->companyState === 'rejected' && $this->request) { ?>
	<div class="cb-card c2p-card c2p-status c2p-status-rejected commerce2-customer-request-status commerce2-customer-request-rejected">
		<h2><?php echo KText::_('COMMERCE2_CUSTOMER_REQUEST_REJECTED_TITLE', 'We could not set up your company account');?></h2>
		<p><?php echo sprintf(KText::_('COMMERCE2_CUSTOMER_REQUEST_REJECTED', 'Your request for %s was declined. You can keep ordering as a private customer.'), '<strong>'.hsc($this->request->company_name).'</strong>');?></p>
		<?php if (trim((string) $this->request->decision_note) !== '') { ?>
			<blockquote class="commerce2-customer-decision-note"><?php echo nl2br(hsc($this->request->decision_note));?></blockquote>
		<?php } ?>
	</div>
<?php } ?>

<?php if ($showCreateForm) { ?>

	<form method="post" action="<?php echo $this->urlCreateCompany;?>" class="cb-card c2p-card c2p-form commerce2-company-create-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('company-create');?>>
		<h2><?php echo KText::_('COMMERCE2_COMPANY_CREATE', 'Set up a company account');?></h2>
		<p class="c2p-muted"><?php echo KText::_('COMMERCE2_CUSTOMER_CREATE_HINT', 'It is ready at once and you administer it: add your colleagues, give each a role and an order limit, and see each other\'s quotes and orders.');?></p>
		<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<div class="c2p-grid">
			<div class="c2p-field c2p-col-<?php echo ($this->taxIdMode === 'hidden') ? '12' : '8';?> c2p-field-company_name is-required">
				<label for="commerce2-company-name"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
				<input type="text" id="commerce2-company-name" name="company_name" required="required" />
			</div>
			<?php // The VAT ID shows and is needed as the store's customer fields say ("Account" column).
			if ($this->taxIdMode !== 'hidden') {
				$taxRequired = ($this->taxIdMode === 'required'); ?>
				<div class="c2p-field c2p-col-4 c2p-field-company_tax_id<?php echo $taxRequired ? ' is-required' : '';?>">
					<label for="commerce2-company-tax-id">
						<?php echo KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID');?>
						<?php if ($taxRequired) { ?><span class="c2p-required" aria-hidden="true">*</span><?php } else { ?><span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span><?php } ?>
					</label>
					<input type="text" id="commerce2-company-tax-id" name="company_tax_id"<?php echo $taxRequired ? ' required="required"' : '';?> />
				</div>
			<?php } ?>
		</div>
		<div class="c2p-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary button-commerce2-company-create"><?php echo KText::_('COMMERCE2_COMPANY_CREATE_BUTTON', 'Set up the account');?></button>
		</div>
	</form>

<?php } ?>

<?php if ($showRequestForm) { ?>

	<form method="post" action="<?php echo $this->urlApply;?>" class="cb-card c2p-card c2p-form commerce2-customer-request-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('company-request');?>>

		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

		<h2><?php echo ($this->companyState === 'rejected') ? KText::_('COMMERCE2_CUSTOMER_REQUEST_AGAIN', 'Send a new request') : KText::_('COMMERCE2_CUSTOMER_REQUEST_FORM_TITLE', 'Request a company account');?></h2>
		<p class="c2p-muted commerce2-customer-request-hint"><?php echo KText::_('COMMERCE2_CUSTOMER_REQUEST_HINT', 'We look at every request and answer by e-mail. Until your company account is set up you can order as a private customer.');?></p>

		<?php if ($this->isRequestPage) { ?>
			<input type="hidden" name="from" value="request" />
		<?php } ?>

		<div class="c2p-form-errors" role="alert" tabindex="-1" data-form-issues-summary<?php echo $this->fieldErrors ? '' : ' hidden="hidden"';?>>
			<?php echo (count($this->fieldErrors) === 1) ? KText::_('COMMERCE2_PARTNER_ISSUES_ONE', 'One field needs your attention - it is marked below.') : sprintf(KText::_('COMMERCE2_PARTNER_ISSUES_MANY', '%s fields need your attention - they are marked below.'), count($this->fieldErrors));?>
		</div>

		<?php if ($isVisitor) {
			// No account yet: the request creates it. Name, address and password are the account's.
			$accountFields = array(
				'account_first_name' => array(KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'), 'text', 6, 'given-name'),
				'account_last_name'  => array(KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'), 'text', 6, 'family-name'),
				'account_email'      => array(KText::_('COMMERCE2_PARTNER_ACCOUNT_EMAIL', 'E-mail address'), 'email', 12, 'email'),
				'account_password'   => array(KText::_('COMMERCE2_PARTNER_ACCOUNT_PASSWORD', 'Password'), 'password', 6, 'new-password'),
				'account_password2'  => array(KText::_('COMMERCE2_PARTNER_ACCOUNT_PASSWORD_AGAIN', 'Password, once more'), 'password', 6, 'new-password'),
			); ?>

			<fieldset class="c2p-section c2p-section-account commerce2-customer-account">
				<legend><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SECTION', 'Your account');?></legend>
				<p class="c2p-account-intro">
					<?php echo KText::_('COMMERCE2_CUSTOMER_ACCOUNT_INTRO', 'You sign in with this e-mail address and password. You can order with it right away, as a private customer.');?>
					<?php if ($this->urlLogin) { ?>
						<?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_HAVE_ONE', 'Have an account already?');?>
						<a class="commerce2-customer-sign-in-link" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SIGN_IN', 'Sign in');?></a>
					<?php } ?>
				</p>
				<div class="c2p-grid">
					<?php foreach ($accountFields as $name => $accountField) {
						$id = 'commerce2-customer-'.str_replace('_', '-', $name); ?>
						<div class="c2p-field c2p-col-<?php echo (int) $accountField[2];?> c2p-field-<?php echo hsc($name);?> is-required<?php echo isset($this->fieldErrors[$name]) ? ' is-invalid' : '';?>">
							<label for="<?php echo hsc($id);?>"><?php echo hsc($accountField[0]);?> <span class="c2p-required" aria-hidden="true">*</span></label>
							<input type="<?php echo hsc($accountField[1]);?>" id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>" value="<?php echo hsc(isset($this->accountValues[$name]) ? $this->accountValues[$name] : '');?>" required="required"<?php echo isset($this->fieldErrors[$name]) ? ' aria-invalid="true"' : '';?><?php echo ($name === 'account_password2') ? ' data-repeats="account_password"' : '';?> autocomplete="<?php echo hsc($accountField[3]);?>"<?php echo ($name === 'account_password') ? ' aria-describedby="'.hsc($id).'-hint"' : '';?> />
							<?php if ($name === 'account_password') { ?><p class="cb-hint" id="<?php echo hsc($id);?>-hint"><?php echo hsc(ConfigboxPasswordRules::getHint());?></p><?php } ?>
							<?php if (isset($this->fieldErrors[$name])) { ?><div class="c2p-field-error"><?php echo hsc($this->fieldErrors[$name]);?></div><?php } ?>
						</div>
					<?php } ?>
					<?php // The time zone the account sees times in - preselected from the browser, so nobody has to touch it ?>
					<div class="c2p-field c2p-col-12 c2p-field-timezone">
						<label for="commerce2-customer-timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
						<?php echo ConfigboxTimeZoneHelper::getAccountSelectHtml(isset($this->accountValues['timezone']) ? (string) $this->accountValues['timezone'] : '', 'timezone', 'commerce2-customer-timezone', 'chosen-dropdown'); ?>
					</div>
				</div>
			</fieldset>

		<?php } ?>

		<?php foreach ($this->sections as $sectionKey => $sectionTitle) {
			if (empty($this->fieldsBySection[$sectionKey])) { continue; } ?>

			<fieldset class="c2p-section c2p-section-<?php echo hsc($sectionKey);?>">
				<legend><?php echo hsc($sectionTitle);?></legend>
				<div class="c2p-grid">
					<?php foreach ($this->fieldsBySection[$sectionKey] as $field) {
						$name = $field['name'];
						$id = 'commerce2-customer-'.str_replace('_', '-', $name);
						$value = isset($this->values[$name]) ? $this->values[$name] : '';
						$required = $field['required'];
						$extraClasses = '';

						// The state is chosen from the country's list; a country without states shows none.
						if ($field['input'] === 'state') {
							$extraClasses = ' c2p-field-state customer-field'.($this->requestHasStates ? '' : ' has-no-data');
						}
						// The shop's selects carry the field's name as their id.
						$labelFor = in_array($field['input'], array('country', 'state'), true) ? $name : $id; ?>

						<div class="c2p-field c2p-col-<?php echo (int) $field['width'];?> c2p-field-<?php echo hsc($name);?><?php echo $extraClasses;?><?php echo $required ? ' is-required' : '';?><?php echo isset($this->fieldErrors[$name]) ? ' is-invalid' : '';?>">
							<label for="<?php echo hsc($labelFor);?>">
								<?php echo hsc($field['label']);?>
								<?php if ($required) { ?><span class="c2p-required" aria-hidden="true">*</span><?php } elseif ($field['input'] !== 'state') { ?><span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span><?php } ?>
							</label>

							<?php if ($field['input'] === 'currency') {
								echo '<span class="cb-select">'.ConfigboxDocumentCurrency::renderPreferenceSelect($name, $id, ($value !== '') ? (int) $value : null, 'cb-field').ConfigboxStorefrontIconHelper::get('chevron-down').'</span>';
							} elseif ($field['input'] === 'textarea') { ?>
								<textarea id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>" rows="4"<?php echo $required ? ' required="required"' : '';?>><?php echo hsc($value);?></textarea>
							<?php } elseif ($field['input'] === 'tel') {
								echo ConfigboxPhoneHelper::renderField($name, $value, array('id' => $id, 'countryField' => 'country_id', 'required' => $required));
							} elseif ($field['input'] === 'country') {
								echo ConfigboxCountryHelper::createCountrySelect('country_id', (int) $value, KText::_('Select a country'), 'state_id', 'c2p-select', array('data-always-search' => '1'));
							} elseif ($field['input'] === 'state') {
								echo ConfigboxCountryHelper::createStateSelect('state_id', (int) $value, isset($this->values['country_id']) ? (int) $this->values['country_id'] : 0, NULL, NULL, 'c2p-select');
							} else {
								// The browser may fill in the company's address.
								$autocomplete = array('company_name' => 'organization', 'address_line1' => 'address-line1', 'address_line2' => 'address-line2', 'postal_code' => 'postal-code', 'city' => 'address-level2'); ?>
								<input type="text" id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>"<?php echo isset($autocomplete[$name]) ? ' autocomplete="'.hsc($autocomplete[$name]).'"' : '';?><?php echo $required ? ' required="required"' : '';?> />
							<?php } ?>
							<?php if (isset($this->fieldErrors[$name])) { ?><div class="c2p-field-error"><?php echo hsc($this->fieldErrors[$name]);?></div><?php } ?>
						</div>

					<?php } ?>
				</div>
			</fieldset>

		<?php } ?>

		<div class="c2p-form-actions">
			<button type="submit" class="cb-btn cb-btn-primary button-commerce2-customer-request">
				<?php echo KText::_('COMMERCE2_CUSTOMER_REQUEST_BUTTON', 'Send request');?>
			</button>
			<span class="c2p-form-note"><span class="c2p-required" aria-hidden="true">*</span> <?php echo KText::_('COMMERCE2_CUSTOMER_REQUIRED_NOTE', 'needed for your request');?></span>
		</div>

	</form>

<?php } ?>
