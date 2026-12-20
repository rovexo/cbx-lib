<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Partner */

$showApplyForm = in_array($this->state, array('none', 'rejected', 'visitor'), true);
$isVisitor = ($this->state === 'visitor');
$isPortal = ($this->state === 'approved');
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$isPortal) { ?>

		<header class="c2p-hero">
			<div class="c2p-hero-text">
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="c2p-lede commerce2-partner-intro"><?php echo KText::_('COMMERCE2_PARTNER_INTRO', 'Sales partners are companies that sell our products to customers of their own. As a sales partner you keep your customers here, and raise quotes and orders for them.');?></p>
			</div>
			<ol class="c2p-steps">
				<li class="<?php echo ($this->state === 'none' || $this->state === 'signed_out' || $this->state === 'visitor' || $this->state === 'rejected') ? 'is-current' : 'is-done';?>">
					<span class="c2p-step-number">1</span>
					<span><strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_APPLY', 'Apply');?></strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_ASK_TEXT', 'Tell us who you work for.');?></span>
				</li>
				<li class="<?php echo ($this->state === 'pending') ? 'is-current' : '';?>">
					<span class="c2p-step-number">2</span>
					<span><strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_REVIEW', 'We get back to you');?></strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_REVIEW_ACCOUNT_TEXT', 'We check your request and add you to your company.');?></span>
				</li>
				<li>
					<span class="c2p-step-number">3</span>
					<span><strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_SELL', 'Start selling');?></strong><?php echo KText::_('COMMERCE2_PARTNER_STEP_SELL_TEXT', 'Quote and order for your customers, and see what you earn.');?></span>
				</li>
			</ol>
		</header>

	<?php } ?>

	<?php if ($this->state === 'signed_out') { ?>

		<div class="cb-card c2p-card c2p-sign-in commerce2-partner-sign-in">
			<p><?php echo KText::_('COMMERCE2_PARTNER_SIGN_IN_FIRST', 'Sign in to apply or to get to your customers.');?></p>
			<?php if ($this->urlLogin) { ?>
				<a class="cb-btn cb-btn-primary" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('Login');?></a>
			<?php } ?>
		</div>

	<?php } ?>

	<?php if ($this->state === 'pending') { ?>
		<div class="cb-card c2p-card c2p-status c2p-status-pending commerce2-partner-status commerce2-partner-status-pending">
			<h2><?php echo hsc($this->employee->display_name);?></h2>
			<p><?php echo KText::_('COMMERCE2_PARTNER_REQUEST_PENDING', 'We have your request and will get back to you. Until then you can use the shop as a regular customer.');?></p>
			<?php if (trim((string) $this->employee->company_name) !== '') { ?>
				<p class="commerce2-partner-request-company"><?php echo KText::_('COMMERCE2_PARTNER_REQUEST_COMPANY', 'Your company, as you told us');?>: <strong><?php echo hsc($this->employee->company_name);?></strong></p>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->state === 'rejected' || $this->state === 'suspended') {
		// Declined is about the person's request; suspended is about the company they work for.
		$storeNote = ($this->state === 'rejected') ? (string) $this->employee->decision_note : (string) $this->partner->decision_note; ?>
		<div class="cb-card c2p-card c2p-status c2p-status-<?php echo hsc($this->state);?> commerce2-partner-status commerce2-partner-status-<?php echo hsc($this->state);?>">
			<h2><?php echo hsc(($this->state === 'rejected') ? $this->employee->display_name : $this->partner->company_name);?></h2>
			<p><?php echo ($this->state === 'rejected')
				? KText::_('COMMERCE2_PARTNER_REQUEST_REJECTED', 'We could not accept your request.')
				: KText::_('COMMERCE2_PARTNER_COMPANY_SUSPENDED', 'The sales partner account of your company is paused. Please get in touch with us.');?></p>
			<?php if (trim($storeNote) !== '') { ?>
				<blockquote class="commerce2-partner-decision-note"><?php echo nl2br(hsc($storeNote));?></blockquote>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($showApplyForm) { ?>

		<form method="post" action="<?php echo $this->urlApply;?>" class="cb-card c2p-card c2p-form commerce2-partner-apply-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('partner-apply');?>>

			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<h2><?php echo ($this->state === 'rejected') ? KText::_('COMMERCE2_PARTNER_APPLY_AGAIN', 'Apply again') : KText::_('COMMERCE2_PARTNER_APPLY', 'Apply as a sales partner');?></h2>

			<?php if ($this->isRequestPage) { ?>
				<input type="hidden" name="from" value="request" />
			<?php } ?>

			<div class="c2p-form-errors" role="alert" tabindex="-1" data-form-issues-summary<?php echo $this->fieldErrors ? '' : ' hidden="hidden"';?>>
				<?php echo (count($this->fieldErrors) === 1) ? KText::_('COMMERCE2_PARTNER_ISSUES_ONE', 'One field needs your attention - it is marked below.') : sprintf(KText::_('COMMERCE2_PARTNER_ISSUES_MANY', '%s fields need your attention - they are marked below.'), count($this->fieldErrors));?>
			</div>

			<?php if ($isVisitor) {
				// No account yet: the application creates it. Name, address and password are the account's.
				$accountFields = array(
					'account_first_name' => array(KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'), 'text', 6, 'given-name'),
					'account_last_name'  => array(KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'), 'text', 6, 'family-name'),
					'account_email'      => array(KText::_('COMMERCE2_PARTNER_ACCOUNT_EMAIL', 'E-mail address'), 'email', 12, 'email'),
					'account_password'   => array(KText::_('COMMERCE2_PARTNER_ACCOUNT_PASSWORD', 'Password'), 'password', 6, 'new-password'),
					'account_password2'  => array(KText::_('COMMERCE2_PARTNER_ACCOUNT_PASSWORD_AGAIN', 'Password, once more'), 'password', 6, 'new-password'),
				); ?>

				<fieldset class="c2p-section c2p-section-account commerce2-partner-account">
					<legend><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SECTION', 'Your account');?></legend>
					<p class="c2p-account-intro">
						<?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_INTRO', 'You sign in with this e-mail address and password once we have added you to your company.');?>
						<?php if ($this->urlLogin) { ?>
							<?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_HAVE_ONE', 'Have an account already?');?>
							<a class="commerce2-partner-sign-in-link" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SIGN_IN', 'Sign in');?></a>
						<?php } ?>
					</p>
					<div class="c2p-grid">
						<?php foreach ($accountFields as $name => $accountField) {
							$id = 'commerce2-partner-'.str_replace('_', '-', $name); ?>
							<div class="c2p-field c2p-col-<?php echo (int) $accountField[2];?> c2p-field-<?php echo hsc($name);?> is-required<?php echo isset($this->fieldErrors[$name]) ? ' is-invalid' : '';?>">
								<label for="<?php echo hsc($id);?>"><?php echo hsc($accountField[0]);?> <span class="c2p-required" aria-hidden="true">*</span></label>
								<input type="<?php echo hsc($accountField[1]);?>" id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>" value="<?php echo hsc(isset($this->accountValues[$name]) ? $this->accountValues[$name] : '');?>" required="required"<?php echo isset($this->fieldErrors[$name]) ? ' aria-invalid="true"' : '';?><?php echo ($name === 'account_password2') ? ' data-repeats="account_password"' : '';?> autocomplete="<?php echo hsc($accountField[3]);?>"<?php echo ($name === 'account_password') ? ' aria-describedby="'.hsc($id).'-hint"' : '';?> />
								<?php if ($name === 'account_password') { ?><p class="cb-hint" id="<?php echo hsc($id);?>-hint"><?php echo hsc(ConfigboxPasswordRules::getHint());?></p><?php } ?>
								<?php if (isset($this->fieldErrors[$name])) { ?><div class="c2p-field-error"><?php echo hsc($this->fieldErrors[$name]);?></div><?php } ?>
							</div>
						<?php } ?>
						<?php // The time zone the account sees times in - preselected from the browser, so nobody has to touch it ?>
						<div class="c2p-field c2p-col-12 c2p-field-timezone">
							<label for="commerce2-partner-timezone"><?php echo KText::_('TIMEZONE_FIELD_LABEL', 'Time zone');?></label>
							<?php echo ConfigboxTimeZoneHelper::getAccountSelectHtml(isset($this->accountValues['timezone']) ? (string) $this->accountValues['timezone'] : '', 'timezone', 'commerce2-partner-timezone', 'chosen-dropdown'); ?>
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
							// A visitor gave their name with the account; it is the contact's too (apply()).
							if ($isVisitor && in_array($field['name'], array('contact_first_name', 'contact_last_name'), true)) { continue; }
							$id = 'commerce2-partner-'.str_replace('_', '-', $field['name']);
							$value = isset($this->values[$field['name']]) ? $this->values[$field['name']] : '';
							$required = ($field['mode'] === 'required'); ?>

							<div class="c2p-field c2p-col-<?php echo (int) $field['width'];?> c2p-field-<?php echo hsc($field['name']);?><?php echo $required ? ' is-required' : '';?><?php echo isset($this->fieldErrors[$field['name']]) ? ' is-invalid' : '';?>">
								<label for="<?php echo hsc($id);?>">
									<?php echo hsc($field['formLabel']);?>
									<?php if ($required) { ?><span class="c2p-required" aria-hidden="true">*</span><?php } else { ?><span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span><?php } ?>
								</label>

								<?php if ($field['input'] === 'currency') {
									echo '<span class="cb-select">'.ConfigboxDocumentCurrency::renderPreferenceSelect($field['name'], $id, ($value !== '') ? (int) $value : null, 'cb-field').ConfigboxStorefrontIconHelper::get('chevron-down').'</span>';
								} elseif ($field['input'] === 'textarea') { ?>
									<textarea id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>" rows="4"<?php echo $required ? ' required="required"' : '';?>><?php echo hsc($value);?></textarea>
								<?php } elseif ($field['input'] === 'country' && $this->countries) { ?>
									<select class="chosen-dropdown c2p-select" data-always-search="1" id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>"<?php echo $required ? ' required="required"' : '';?>>
										<option value=""><?php echo KText::_('COMMERCE2_PARTNER_CHOOSE_COUNTRY', 'Please choose');?></option>
										<?php foreach ($this->countries as $code => $name) { ?>
											<option value="<?php echo hsc($code);?>"<?php echo (strtoupper($value) === $code) ? ' selected="selected"' : '';?>><?php echo hsc($name);?></option>
										<?php } ?>
									</select>
								<?php } elseif ($field['input'] === 'tel') {
									echo ConfigboxPhoneHelper::renderField($field['name'], $value, array('id' => $id, 'countryField' => 'country_code', 'required' => $required));
								} else {
									// A website is typed without its scheme more often than with: no browser URL check.
									$type = ($field['input'] === 'email') ? 'email' : 'text';
									// The browser may fill in the applicant's company data.
									$autocomplete = array('company_name' => 'organization', 'website' => 'url', 'company_email' => 'email', 'address_line1' => 'address-line1', 'postal_code' => 'postal-code', 'city' => 'address-level2', 'contact_first_name' => 'given-name', 'contact_last_name' => 'family-name');
									$inputMode = ($field['name'] === 'website') ? 'url' : ''; ?>
									<input type="<?php echo hsc($type);?>" id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>" value="<?php echo hsc($value);?>"<?php echo isset($autocomplete[$field['name']]) ? ' autocomplete="'.hsc($autocomplete[$field['name']]).'"' : '';?><?php echo ($inputMode !== '') ? ' inputmode="'.hsc($inputMode).'"' : '';?><?php echo $required ? ' required="required"' : '';?><?php echo ($field['input'] === 'country') ? ' maxlength="2"' : '';?> />
								<?php } ?>
								<?php if (isset($this->fieldErrors[$field['name']])) { ?><div class="c2p-field-error"><?php echo hsc($this->fieldErrors[$field['name']]);?></div><?php } ?>
							</div>

						<?php } ?>
					</div>
				</fieldset>

			<?php } ?>

			<div class="c2p-form-actions">
				<button type="submit" class="cb-btn cb-btn-primary button-commerce2-partner-apply">
					<?php echo KText::_('COMMERCE2_PARTNER_APPLY_BUTTON', 'Send application');?>
				</button>
				<span class="c2p-form-note"><span class="c2p-required" aria-hidden="true">*</span> <?php echo KText::_('COMMERCE2_PARTNER_REQUIRED_NOTE', 'needed for your application');?></span>
			</div>

		</form>

	<?php } ?>

	<?php if ($isPortal) { ?>

		<?php $this->renderView('portal_head');?>

		<?php echo ConfigboxStorefrontCommerceHelper::renderAreaTabs($this->tabs, $this->tabUrls, $this->tab, array(), $this->getPageTitle());?>

		<?php
		// Each tab is a part of its own (tab_overview.php, tab_quotes.php ...): a store overrides one alone, and a
		// copied default.php still finds the others.
		$this->renderView('tab_'.preg_replace('/[^a-z_]/', '', $this->tab));
		?>

		<?php // Log out: at the end of the Account tab - of every tab where the platform has no Account tab. ?>
		<?php if ($this->tab === 'security' || !isset($this->tabs['security'])) { $this->renderPartOf('commerce2customer', 'signed_in'); } ?>

	<?php } ?>

	<?php
	// "Add a customer" and "Edit" open the form in a dialog (configbox/formmodal); without the script
	// they lead to the form below, which configbox/storefrontarea brings into view.
	// Sending the forms - the busy button, no second click, the answer - is configbox/xhrforms'.
	?>

</div>
