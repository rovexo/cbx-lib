<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Partner */

$showApplyForm = in_array($this->state, array('none', 'rejected', 'visitor'), true);
$isVisitor = ($this->state === 'visitor');
$isPortal = ($this->state === 'approved');
$percent = function($value) { return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').' %'; };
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

		<div class="c2p-card c2p-sign-in commerce2-partner-sign-in">
			<p><?php echo KText::_('COMMERCE2_PARTNER_SIGN_IN_FIRST', 'Please sign in to apply or to get to your customers.');?></p>
			<?php if ($this->urlLogin) { ?>
				<a class="btn btn-primary" href="<?php echo hsc($this->urlLogin);?>"><?php echo KText::_('Login');?></a>
			<?php } ?>
		</div>

	<?php } ?>

	<?php if ($this->state === 'pending') { ?>
		<div class="c2p-card c2p-status c2p-status-pending commerce2-partner-status commerce2-partner-status-pending">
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
		<div class="c2p-card c2p-status c2p-status-<?php echo hsc($this->state);?> commerce2-partner-status commerce2-partner-status-<?php echo hsc($this->state);?>">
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

		<form method="post" action="<?php echo $this->urlApply;?>" class="c2p-card c2p-form commerce2-partner-apply-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('partner-apply');?>>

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
								<input type="<?php echo hsc($accountField[1]);?>" id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>" value="<?php echo hsc(isset($this->accountValues[$name]) ? $this->accountValues[$name] : '');?>" required="required"<?php echo isset($this->fieldErrors[$name]) ? ' aria-invalid="true"' : '';?><?php echo ($name === 'account_password2') ? ' data-repeats="account_password"' : '';?> autocomplete="<?php echo hsc($accountField[3]);?>" />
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
									echo ConfigboxDocumentCurrency::renderPreferenceSelect($field['name'], $id, ($value !== '') ? (int) $value : null, 'c2p-select');
								} elseif ($field['input'] === 'textarea') { ?>
									<textarea id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>" rows="4"<?php echo $required ? ' required="required"' : '';?>><?php echo hsc($value);?></textarea>
								<?php } elseif ($field['input'] === 'country' && $this->countries) { ?>
									<select class="chosen-dropdown c2p-select" data-always-search="1" id="<?php echo hsc($id);?>" name="<?php echo hsc($field['name']);?>"<?php echo $required ? ' required="required"' : '';?>>
										<option value=""><?php echo KText::_('COMMERCE2_PARTNER_CHOOSE_COUNTRY', 'Please choose');?></option>
										<?php foreach ($this->countries as $code => $name) { ?>
											<option value="<?php echo hsc($code);?>"<?php echo (strtoupper($value) === $code) ? ' selected="selected"' : '';?>><?php echo hsc($name);?></option>
										<?php } ?>
									</select>
								<?php } else {
									$type = in_array($field['input'], array('email', 'tel', 'url'), true) ? $field['input'] : 'text';
									// A website is typed without its scheme more often than with: no browser URL check.
									if ($type === 'url') { $type = 'text'; }
									// The browser may fill in the applicant's company data, and a phone shows the keyboard that fits.
									$autocomplete = array('company_name' => 'organization', 'website' => 'url', 'company_email' => 'email', 'company_phone' => 'tel', 'address_line1' => 'address-line1', 'postal_code' => 'postal-code', 'city' => 'address-level2', 'contact_first_name' => 'given-name', 'contact_last_name' => 'family-name');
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
				<button type="submit" class="btn btn-primary button-commerce2-partner-apply">
					<span class="c2p-spinner" aria-hidden="true"></span>
					<?php echo KText::_('COMMERCE2_PARTNER_APPLY_BUTTON', 'Send application');?>
				</button>
				<span class="c2p-form-note"><span class="c2p-required" aria-hidden="true">*</span> <?php echo KText::_('COMMERCE2_PARTNER_REQUIRED_NOTE', 'needed for your application');?></span>
			</div>

		</form>

	<?php } ?>

	<?php if ($isPortal) { ?>

		<header class="c2p-portal-head">
			<div>
				<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
				<div class="c2p-portal-company"><strong class="commerce2-partner-company"><?php echo hsc($this->partner->company_name);?></strong> <span class="c2p-badge c2p-badge-ok"><?php echo KText::_('COMMERCE2_PARTNER_BADGE_APPROVED', 'Sales partner');?></span></div>
			</div>
			<div class="c2p-portal-actions">
				<?php echo ConfigboxUserHelper::getSignedInBarHtml();?>
				<?php if ($this->urlProducts !== '') { ?>
					<a class="btn btn-primary c2p-new-quote" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
				<?php } ?>
			</div>
		</header>

		<?php echo ConfigboxStorefrontCommerceHelper::renderAreaTabs($this->tabs, $this->tabUrls, $this->tab, array(), $this->getPageTitle());?>

		<?php
		// ------------------------------------------------------------------------------------------
		// A quotes table, used by the overview (latest five) and the quotes tab
		// ------------------------------------------------------------------------------------------
		$renderQuotes = function() { ?>
			<div class="c2p-table-wrap cb-line-cards-wrap">
				<table class="c2p-table cb-line-cards commerce2-partner-quotes-table">
					<thead>
						<tr>
							<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
							<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></th>
							<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
							<th class="c2p-quote-deal-head"><?php echo KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal');?></th>
							<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
							<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn');?></th>
							<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->quotes as $quote) { ?>
							<tr class="commerce2-partner-quote-row status-<?php echo hsc($quote->status);?>" data-quote-id="<?php echo (int) $quote->id;?>">
								<td>
									<a class="c2p-doc-number" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo hsc($quote->quote_number);?></a>
									<?php if (!empty($quote->customer_reference)) { ?><div class="c2p-muted"><?php echo hsc($quote->customer_reference);?></div><?php } ?>
									<?php if (ConfigboxAgentAccess::getAgentLabel($quote) !== '') { ?><div class="c2p-muted c2p-doc-author by-agent"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($quote, $this->partyId));?></div><?php } ?>
								</td>
								<td class="c2p-quote-customer" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer'));?>"><?php echo !empty($quote->customer_undisclosed) ? '<span class="c2p-muted">'.KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed').'</span>' : hsc((string) $quote->customer_name);?></td>
								<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>"><span class="c2p-badge c2p-badge-<?php echo hsc($quote->status);?>"><?php echo hsc(isset($this->quoteStatusLabels[$quote->status]) ? $this->quoteStatusLabels[$quote->status] : $quote->status);?></span></td>
								<?php // The partner's deal: won or lost, or the stage it is in and when it should close. ?>
								<td class="c2p-quote-deal" data-label="<?php echo hsc(KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal'));?>">
									<?php if (!empty($quote->deal_status) && isset($this->dealStatusLabels[$quote->deal_status])) { ?>
										<span class="c2p-badge c2p-badge-<?php echo hsc($quote->deal_status);?> c2p-deal-status"><?php echo hsc($this->dealStatusLabels[$quote->deal_status]);?></span>
										<?php if ($quote->deal_status === 'open' && !empty($quote->deal_stage_id) && isset($this->dealStageTitles[(int) $quote->deal_stage_id])) { ?>
											<span class="c2p-deal-stage"><?php echo hsc($this->dealStageTitles[(int) $quote->deal_stage_id]);?></span>
										<?php } ?>
										<?php if ($quote->deal_status === 'open' && !empty($quote->deal_expected_close_date) && substr((string) $quote->deal_expected_close_date, 0, 4) !== '0000') { ?>
											<span class="c2p-deal-stage c2p-deal-close"><?php echo hsc(sprintf(KText::_('DEAL_CLOSE_BY', 'Close by %s'), KenedoTimeHelper::getFormattedOnly($quote->deal_expected_close_date, 'date')));?></span>
										<?php } ?>
									<?php } else { ?>
										<span class="c2p-muted">—</span>
									<?php } ?>
								</td>
								<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo $quote->prices_released ? cbdocprice($quote->total_net, $quote) : '<span class="c2p-muted">'.KText::_('COMMERCE2_PARTNER_PRICES_FOLLOW', 'follows').'</span>';?></td>
								<td class="num c2p-quote-earnings" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn'));?>"><?php echo ($quote->prices_released && $quote->commission_total !== null) ? cbdocprice((float) $quote->commission_total + (float) $quote->overage_total, $quote) : '—';?></td>
								<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL'));?>"><?php echo hsc(($quote->valid_until && substr((string) $quote->valid_until, 0, 4) !== '0000') ? KenedoTimeHelper::getFormattedOnly($quote->valid_until, 'date') : '—');?></td>
								<td class="c2p-actions">
									<a href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
									<a class="c2p-quote-pdf" href="<?php echo $this->quotePdfUrls[$quote->id];?>" target="_blank" rel="noopener">PDF</a>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		<?php };

		// ------------------------------------------------------------------------------------------
		// The filter bars of the quotes, orders and customers tabs. Each filter is a label and its
		// field side by side, not a field inside its label: the selects become Tom Selects
		// (configbox/storefrontarea), and a click inside a label is passed on to the hidden select.
		// ------------------------------------------------------------------------------------------
		$renderFilterForm = function($tab, $content) { ?>
			<form method="get" action="<?php echo hsc(strtok($this->tabUrls[$tab], '?'));?>" class="c2p-filters commerce2-partner-filters commerce2-partner-<?php echo hsc($tab);?>-filters">
				<?php
				// A GET form drops the query of its action: where the tab's address has one (a site
				// without search-engine-friendly addresses), its parameters go along as fields.
				parse_str((string) parse_url($this->tabUrls[$tab], PHP_URL_QUERY), $tabQuery);
				foreach ($tabQuery as $name => $value) {
					if (is_scalar($value)) { ?>
						<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
					<?php }
				} ?>
				<?php $content(); ?>
				<button type="submit" class="btn btn-outline-secondary c2p-filter-button"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_APPLY', 'Show');?></button>
			</form>
		<?php };

		$renderSearchFilter = function($tab, $value, $hint) { ?>
			<div class="c2p-filter c2p-filter-search">
				<label for="commerce2-partner-<?php echo hsc($tab);?>-filter-q"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_SEARCH', 'Search');?></label>
				<input type="search" id="commerce2-partner-<?php echo hsc($tab);?>-filter-q" name="filter_q" value="<?php echo hsc($value);?>" placeholder="<?php echo hsc($hint);?>" />
			</div>
		<?php };

		/** @var callable $renderSelectFilter (tab, name, label, options value => text, the selected value) - the first option is the one that filters nothing */
		$renderSelectFilter = function($tab, $name, $label, array $options, $selected) { ?>
			<div class="c2p-filter c2p-filter-<?php echo hsc(str_replace('filter_', '', $name));?>">
				<label for="commerce2-partner-<?php echo hsc($tab);?>-<?php echo hsc(str_replace('_', '-', $name));?>"><?php echo hsc($label);?></label>
				<select id="commerce2-partner-<?php echo hsc($tab);?>-<?php echo hsc(str_replace('_', '-', $name));?>" name="<?php echo hsc($name);?>">
					<?php foreach ($options as $value => $text) { ?>
						<option value="<?php echo hsc($value);?>"<?php echo ((string) $value === (string) $selected) ? ' selected="selected"' : '';?>><?php echo hsc($text);?></option>
					<?php } ?>
				</select>
			</div>
		<?php };

		// The quotes and orders tabs: search, customer, status - the quotes tab also the deal's stage and status.
		$renderFilters = function($tab, array $statuses) use ($renderFilterForm, $renderSearchFilter, $renderSelectFilter) {
			$renderFilterForm($tab, function() use ($tab, $statuses, $renderSearchFilter, $renderSelectFilter) {
				$customers = array('0' => KText::_('COMMERCE2_PARTNER_FILTER_ALL_CUSTOMERS', 'All customers'));
				foreach ($this->customers as $customer) {
					$customers[(int) $customer->id] = (string) $customer->display_name;
				}
				$renderSearchFilter($tab, $this->filters['q'], KText::_('COMMERCE2_PARTNER_FILTER_SEARCH_HINT', 'Number, reference or customer'));
				$renderSelectFilter($tab, 'filter_customer', KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer'), $customers, (int) $this->filters['customer']);
				$renderSelectFilter($tab, 'filter_status', KText::_('COMMERCE2_STORE_QUOTE_STATUS'), array('' => KText::_('COMMERCE2_PARTNER_FILTER_ALL_STATUSES', 'Every status')) + $statuses, $this->filters['status']);
				if ($tab === 'quotes') {
					$renderSelectFilter($tab, 'filter_deal_status', KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal'), array('' => KText::_('DEAL_FILTER_ALL', 'All deals')) + $this->dealStatusLabels, $this->filters['deal']);
					$renderSelectFilter($tab, 'filter_stage', KText::_('DEAL_LABEL_STAGE', 'Stage'), array('0' => KText::_('DEAL_FILTER_ALL_STAGES', 'Every stage')) + $this->dealStageTitles, (int) $this->filters['stage']);
				}
			});
		};
		?>

		<?php if ($this->tab === 'overview') { ?>

			<section class="c2p-tiles commerce2-partner-overview<?php echo $this->currencyTile ? ' c2p-tiles-with-currency' : '';?>">
				<a class="c2p-tile" href="<?php echo $this->tabUrls['quotes'];?>">
					<span class="c2p-tile-figure commerce2-partner-stat-open-quotes"><?php echo (int) $this->stats['openQuotes'];?></span>
					<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_OPEN_QUOTES', 'Open quotes');?></span>
				</a>
				<a class="c2p-tile<?php echo $this->stats['waitingQuotes'] ? ' is-waiting' : '';?>" href="<?php echo $this->tabUrls['quotes'];?>">
					<span class="c2p-tile-figure commerce2-partner-stat-waiting"><?php echo (int) $this->stats['waitingQuotes'];?></span>
					<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_WAITING', 'Waiting for our prices');?></span>
				</a>
				<a class="c2p-tile" href="<?php echo $this->tabUrls['orders'];?>">
					<span class="c2p-tile-figure commerce2-partner-stat-orders"><?php echo (int) $this->stats['orders'];?></span>
					<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders');?></span>
				</a>
				<a class="c2p-tile" href="<?php echo $this->tabUrls['customers'];?>">
					<span class="c2p-tile-figure commerce2-partner-stat-customers"><?php echo (int) $this->stats['customers'];?></span>
					<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_TAB_CUSTOMERS', 'Customers');?></span>
				</a>
				<?php if ($this->currencyTile) {
					require(dirname(__DIR__, 2).'/commerce2customer/tmpl/currency_tile.php');
				} ?>
				<div class="c2p-tile c2p-tile-earnings">
					<span class="c2p-tile-figure commerce2-partner-stat-earned"><?php echo cbdocprice($this->earnings['total']);?></span>
					<span class="c2p-tile-label"><?php echo KText::_('COMMERCE2_PARTNER_STAT_EARNED', 'Earned on your orders');?></span>
					<span class="c2p-tile-note"><?php echo hsc($percent($this->rates['commissionPercent']));?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_COMMISSION', 'commission');?> · <?php echo hsc($percent($this->rates['overagePercent']));?> <?php echo KText::_('COMMERCE2_PARTNER_SUMMARY_OVERAGE', 'of the overage');?></span>
				</div>
			</section>

			<section class="c2p-card">
				<div class="c2p-card-head">
					<h2><?php echo KText::_('COMMERCE2_PARTNER_LATEST_QUOTES', 'Latest quotes');?></h2>
					<a href="<?php echo $this->tabUrls['quotes'];?>"><?php echo KText::_('COMMERCE2_PARTNER_ALL_QUOTES', 'All quotes');?></a>
				</div>
				<?php if ($this->quotes) { $renderQuotes(); } else { ?>
					<p class="c2p-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_QUOTES', 'No quotes yet. Configure a product, put it in the cart and choose the customer it is for.');?></p>
				<?php } ?>
			</section>

		<?php } ?>

		<?php if ($this->tab === 'quotes') { ?>

			<section class="c2p-card commerce2-partner-quotes">
				<?php $renderFilters('quotes', $this->quoteStatusLabels); ?>
				<?php if ($this->quotes) { $renderQuotes(); } else { ?>
					<p class="c2p-empty commerce2-partner-quotes-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_QUOTES_FILTERED', 'No quotes to show.');?></p>
				<?php } ?>
			</section>

		<?php } ?>

		<?php if ($this->tab === 'orders') { ?>

			<section class="c2p-card commerce2-partner-orders">
				<?php $renderFilters('orders', $this->orderStatusLabels); ?>
				<?php if (!$this->orders) { ?>
					<p class="c2p-empty commerce2-partner-orders-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_ORDERS', 'No orders to show.');?></p>
				<?php } else { ?>
					<div class="c2p-table-wrap cb-line-cards-wrap">
						<table class="c2p-table cb-line-cards commerce2-partner-orders-table">
							<thead>
								<tr>
									<th><?php echo KText::_('COMMERCE2_PARTNER_ORDER_NUMBER', 'Order no.');?></th>
									<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></th>
									<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
									<th class="num"><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></th>
									<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn');?></th>
									<th><?php echo KText::_('Date');?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($this->orders as $order) { ?>
									<tr class="commerce2-partner-order-row" data-order-id="<?php echo (int) $order->id;?>">
										<td>
											<a class="c2p-doc-number" href="<?php echo $this->orderUrls[$order->id];?>"><?php echo hsc($order->order_number);?></a>
											<?php if (isset($this->hostOrderRefs[$order->id])) { ?><div class="c2p-muted c2p-order-host-number"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?>: <?php echo hsc($this->hostOrderRefs[$order->id]);?></div><?php } ?>
											<?php if (!empty($order->customer_reference)) { ?><div class="c2p-muted"><?php echo hsc($order->customer_reference);?></div><?php } ?>
											<?php if (ConfigboxAgentAccess::getAgentLabel($order) !== '') { ?><div class="c2p-muted c2p-doc-author by-agent"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($order, $this->partyId));?></div><?php } ?>
										</td>
										<td data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer'));?>"><?php echo !empty($order->customer_undisclosed) ? '<span class="c2p-muted">'.KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed').'</span>' : hsc((string) $order->customer_name);?></td>
										<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
											<span class="c2p-badge c2p-badge-<?php echo hsc($order->status);?>"><?php echo hsc(isset($this->orderStatusLabels[$order->status]) ? $this->orderStatusLabels[$order->status] : $order->status);?></span>
											<?php if ((int) $order->paid === 1) { ?><span class="c2p-badge c2p-badge-ok"><?php echo KText::_('COMMERCE2_PARTNER_PAID', 'paid');?></span><?php } ?>
										</td>
										<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_TOTAL_NET'));?>"><?php echo cbdocprice($order->total_net, $order);?><?php if (isset($this->hostCharges[$order->id])) { ?><div class="c2p-muted c2p-order-host-total"><?php echo hsc(sprintf(KText::_('COMMERCE2_STORE_HOST_TOTAL', '%s with shipping and tax'), cbdocprice($this->hostCharges[$order->id]['grandTotal'], $order)));?></div><?php } ?></td>
										<td class="num c2p-order-earnings" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_YOU_EARN_SHORT', 'You earn'));?>"><?php echo ($order->commission_total !== null) ? cbdocprice((float) $order->commission_total + (float) $order->overage_total, $order) : '—';?></td>
										<td data-label="<?php echo hsc(KText::_('Date'));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($order->created_at, 'date'));?></td>
										<td class="c2p-actions"><a href="<?php echo $this->orderUrls[$order->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a></td>
									</tr>
								<?php } ?>
							</tbody>
						</table>
					</div>
				<?php } ?>
			</section>

		<?php } ?>

		<?php if ($this->tab === 'customers') {

			$customer = $this->editCustomer;
			$address = $this->editAddress;
			$modes = $this->customerFieldModes;
			// Without a street, no address: where the store does not ask for one, the address is
			// optional as a whole - what it marks as needed is needed once an address is entered.
			$showAddress = ($modes['line1'] !== 'hidden');
			$addressModes = $modes;
			if ($modes['line1'] !== 'required') {
				foreach ($addressModes as $field => $mode) {
					$addressModes[$field] = ($mode === 'required') ? 'optional' : $mode;
				}
			}
			// City and country are always there: no address is kept without them.
			foreach (array('city', 'country_code') as $field) {
				$addressModes[$field] = ($addressModes[$field] === 'hidden') ? 'optional' : $addressModes[$field];
			}
			$customerField = function($name, $label, $type, $value, $mode, $autocomplete) {
				if ($mode === 'hidden') { return; }
				$id = 'commerce2-customer-'.str_replace('_', '-', $name); ?>
				<div class="c2p-field c2p-col-4 c2p-field-customer_<?php echo hsc($name);?><?php echo ($mode === 'required') ? ' is-required' : '';?>">
					<label for="<?php echo hsc($id);?>"><?php echo hsc($label);?><?php if ($mode === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } ?></label>
					<input type="<?php echo hsc($type);?>" id="<?php echo hsc($id);?>" name="customer_<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" autocomplete="<?php echo hsc($autocomplete);?>"<?php echo ($mode === 'required') ? ' required="required"' : '';?> />
				</div>
			<?php }; ?>

			<section class="c2p-card commerce2-partner-customers">
				<div class="c2p-card-head">
					<h2><?php echo KText::_('COMMERCE2_PARTNER_YOUR_CUSTOMERS', 'Your customers');?></h2>
					<?php // Opens the form in a dialog (configbox/formmodal); without the script it leads to the form below. ?>
					<a class="btn btn-primary button-commerce2-partner-add-customer" href="<?php echo hsc($this->urlAddCustomer);?>" data-form-modal="commerce2-partner-customer-form" data-modal-cancel="<?php echo hsc(KText::_('Cancel'));?>" aria-haspopup="dialog"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_PARTNER_ADD_CUSTOMER', 'Add a customer');?></a>
				</div>

				<?php if ($this->customers) {
					$renderFilterForm('customers', function() use ($renderSearchFilter, $renderSelectFilter) {
						$renderSearchFilter('customers', $this->customerFilters['q'], KText::_('COMMERCE2_PARTNER_FILTER_CUSTOMER_HINT', 'Name, e-mail or phone'));
						$renderSelectFilter('customers', 'filter_type', KText::_('COMMERCE2_PARTNER_FIELD_CUSTOMER_TYPE', 'Customer type'), array(
							''             => KText::_('COMMERCE2_PARTNER_FILTER_ALL_TYPES', 'Every type'),
							'organization' => KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_COMPANY', 'Company'),
							'person'       => KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_PERSON', 'Personal account'),
						), $this->customerFilters['type']);
						$renderSelectFilter('customers', 'filter_activity', KText::_('COMMERCE2_PARTNER_FILTER_ACTIVITY', 'Quotes and orders'), array(
							''            => KText::_('COMMERCE2_PARTNER_FILTER_ALL_ACTIVITY', 'With or without'),
							'open_quotes' => KText::_('COMMERCE2_PARTNER_FILTER_OPEN_QUOTES', 'With open quotes'),
							'open_orders' => KText::_('COMMERCE2_PARTNER_FILTER_OPEN_ORDERS', 'With open orders'),
							'nothing_yet' => KText::_('COMMERCE2_PARTNER_FILTER_NOTHING_YET', 'No quote or order yet'),
						), $this->customerFilters['activity']);
						if ($this->customerCountries) {
							$renderSelectFilter('customers', 'filter_country', KText::_('Country'), array('' => KText::_('COMMERCE2_PARTNER_FILTER_ALL_COUNTRIES', 'Every country')) + $this->customerCountries, $this->customerFilters['country']);
						}
					});
				} ?>

				<?php if (!$this->customers) { ?>
					<p class="c2p-empty commerce2-partner-customers-empty"><?php echo KText::_('COMMERCE2_PARTNER_NO_CUSTOMERS', 'You have no customers yet. Add the first one below.');?></p>
				<?php } elseif (!$this->listedCustomers) { ?>
					<p class="c2p-empty commerce2-partner-customers-none-match"><?php echo KText::_('COMMERCE2_PARTNER_NO_CUSTOMERS_FILTERED', 'No customer matches these filters.');?></p>
				<?php } else { ?>
					<div class="c2p-table-wrap cb-line-cards-wrap">
						<table class="c2p-table cb-line-cards commerce2-partner-customers-table">
							<thead>
								<tr>
									<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer');?></th>
									<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_CONTACT', 'Contact');?></th>
									<th><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address');?></th>
									<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes');?></th>
									<th class="num"><?php echo KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders');?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($this->listedCustomers as $row) {
									$rowAddress = !empty($this->customerAddresses[$row->id]) ? $this->customerAddresses[$row->id][0] : null; ?>
									<tr class="commerce2-partner-customer-row" data-customer-id="<?php echo (int) $row->id;?>">
										<td class="commerce2-partner-customer-name"><?php echo hsc($row->display_name);?></td>
										<td data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_CONTACT', 'Contact'));?>">
											<?php foreach (array($row->email, $row->phone) as $line) { if (trim((string) $line) !== '') { ?><div><?php echo hsc($line);?></div><?php } } ?>
										</td>
										<td class="commerce2-partner-customer-address" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address'));?>">
											<?php if ($rowAddress) { echo hsc(trim($rowAddress['line1'].', '.trim($rowAddress['postalCode'].' '.$rowAddress['city']).', '.$rowAddress['countryCode'], ', ')); } ?>
										</td>
										<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'));?>"><a class="commerce2-partner-customer-quotes" href="<?php echo $this->customerQuoteUrls[$row->id];?>"><?php echo (int) $row->quote_count;?></a></td>
										<td class="num" data-label="<?php echo hsc(KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'));?>"><a class="commerce2-partner-customer-orders" href="<?php echo $this->customerOrderUrls[$row->id];?>"><?php echo (int) $row->order_count;?></a></td>
										<td class="c2p-actions"><a class="button-commerce2-partner-edit-customer" href="<?php echo $this->editUrls[$row->id];?>" data-form-modal="commerce2-partner-customer-form" data-modal-cancel="<?php echo hsc(KText::_('Cancel'));?>" aria-haspopup="dialog"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('Edit');?></a></td>
									</tr>
								<?php } ?>
							</tbody>
						</table>
					</div>
				<?php } ?>
			</section>

			<form method="post" action="<?php echo hsc($this->urlSaveCustomer);?>" class="c2p-card c2p-form commerce2-partner-customer-form<?php echo $this->showCustomerForm ? ' is-wanted' : '';?>"<?php echo ConfigboxXhrFormHelper::getFormAttributes('partner-customer');?> id="commerce2-partner-customer-form"<?php echo $customer ? '' : ' data-jump-in-place="1"';?>>

				<h2><?php echo $customer ? KText::_('COMMERCE2_PARTNER_EDIT_CUSTOMER', 'Change customer') : KText::_('COMMERCE2_PARTNER_ADD_CUSTOMER', 'Add a customer');?></h2>
				<p class="c2p-muted c2p-form-intro"><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_HINT', 'Your customer gets no login and no e-mail from us. The details are used on the quotes and orders you raise for them.');?></p>

				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="customer_party_id" value="<?php echo $customer ? (int) $customer->id : 0;?>" />
				<input type="hidden" name="address_id" value="<?php echo $address ? (int) $address['addressId'] : 0;?>" />

				<div class="c2p-grid">
					<div class="c2p-field c2p-col-4">
						<label for="commerce2-customer-kind"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CUSTOMER_TYPE', 'Customer type');?></label>
						<select id="commerce2-customer-kind" name="customer_kind">
							<option value="organization"<?php echo ($customer && $customer->kind === 'organization') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_COMPANY', 'Company');?></option>
							<option value="person"<?php echo ($customer && $customer->kind === 'person') ? ' selected="selected"' : '';?>><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_PERSON', 'Personal account');?></option>
						</select>
					</div>
					<div class="c2p-field c2p-col-8 is-required">
						<label for="commerce2-customer-name"><?php echo KText::_('Name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<input type="text" id="commerce2-customer-name" name="customer_display_name" required="required" value="<?php echo hsc($customer ? $customer->display_name : '');?>" />
					</div>
					<?php
					// Which of these show, and which are needed: the store's customer fields ("Account").
					$customerField('email', KText::_('Email'), 'email', $customer ? (string) $customer->email : '', $modes['email'], 'email');
					$customerField('phone', KText::_('Phone'), 'tel', $customer ? (string) $customer->phone : '', $modes['phone'], 'tel');
					$customerField('tax_id', KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID'), 'text', $customer ? (string) $customer->tax_id : '', $modes['tax_id'], 'off');
					?>
					<?php if (ConfigboxDocumentCurrency::storeHasChoice()) { ?>
						<div class="c2p-field c2p-col-4 commerce2-customer-currency">
							<label for="commerce2-customer-currency"><?php echo KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency');?></label>
							<?php echo ConfigboxDocumentCurrency::renderPreferenceSelect('customer_preferred_currency_id', 'commerce2-customer-currency', $customer && isset($customer->preferred_currency_id) ? $customer->preferred_currency_id : null);?>
						</div>
					<?php } ?>
				</div>

				<?php if ($showAddress) { ?>
					<fieldset class="c2p-section">
						<legend><?php echo KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address');?></legend>
						<div class="c2p-grid">
							<div class="c2p-field c2p-col-12<?php echo ($addressModes['line1'] === 'required') ? ' is-required' : '';?>">
								<label for="commerce2-address-line1"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE1');?><?php if ($addressModes['line1'] === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } ?></label>
								<input type="text" id="commerce2-address-line1" name="address_line1" value="<?php echo hsc($address ? $address['line1'] : '');?>"<?php echo ($addressModes['line1'] === 'required') ? ' required="required"' : '';?> />
							</div>
							<?php if ($addressModes['line2'] !== 'hidden') { ?>
								<div class="c2p-field c2p-col-12<?php echo ($addressModes['line2'] === 'required') ? ' is-required' : '';?>">
									<label for="commerce2-address-line2"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE2');?><?php if ($addressModes['line2'] === 'required') { ?> <span class="c2p-required" aria-hidden="true">*</span><?php } ?></label>
									<input type="text" id="commerce2-address-line2" name="address_line2" value="<?php echo hsc($address ? $address['line2'] : '');?>"<?php echo ($addressModes['line2'] === 'required') ? ' required="required"' : '';?> />
								</div>
							<?php } ?>
							<?php
							// Postal code, city, country, state, county and the city list: the shop's own
							// searchable, cascading selects, with the customer fields' say on which show.
							echo ConfigboxStorefrontCommerceHelper::renderAddressPlaceFields($this->customerAddress, $address ? $address['postalCode'] : '', $address ? $address['city'] : '', $addressModes);?>
						</div>
					</fieldset>
				<?php } ?>

				<div class="c2p-form-actions">
					<button type="submit" class="btn btn-primary button-commerce2-partner-save-customer">
						<span class="c2p-spinner" aria-hidden="true"></span>
						<?php echo KText::_('Save');?>
					</button>
					<?php if ($customer) { ?>
						<a class="btn btn-outline-secondary" href="<?php echo hsc($this->tabUrls['customers']);?>"><?php echo KText::_('Cancel');?></a>
					<?php } ?>
				</div>
			</form>

		<?php } ?>

		<?php if ($this->tab === 'security') {
			// The same content as the page of its own (view accountsecurity), inside this area's frame.
			$securityView = KenedoView::getView('ConfigboxViewAccountsecurity');
			$securityView->embedded = true;
			$securityView->prepareTemplateVars();
			$securityView->renderView('content');
		} ?>
		<?php if ($this->tab === 'agents') {
			// The same content as the page of its own (view agentaccess), inside this area's frame.
			$agentView = KenedoView::getView('ConfigboxViewAgentaccess');
			$agentView->embedded = true;
			$agentView->prepareTemplateVars();
			$agentView->renderView('content');
		} ?>
		<?php if ($this->tab === 'activity') { ?>
			<div class="c2p-card commerce2-partner-agent-activity">
				<?php echo ConfigboxViewAccountagentactivity::getPanelHtml(false);?>
			</div>
		<?php } ?>

		<?php if ($this->tab === 'company') { ?>

			<div class="c2p-columns">

				<div class="commerce2-partner-company-column">
				<section class="c2p-card c2p-company-facts commerce2-partner-company-profile">
					<div class="c2p-card-head">
						<h2><?php echo KText::_('COMMERCE2_PARTNER_GROUP_COMPANY', 'The company');?></h2>
						<?php $changePart = 'button'; require(dirname(__DIR__, 2).'/commerce2customer/tmpl/company_change.php'); ?>
					</div>
					<?php
					// The contact person's fields stand under a heading of their own, so "First name"
					// says enough; everything else is about the company and needs none.
					foreach ($this->sections as $sectionKey => $sectionTitle) {
						if (empty($this->fieldsBySection[$sectionKey])) { continue; }
						if ($sectionKey === 'contact') { ?>
							<h3 class="c2p-facts-heading"><?php echo KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person');?></h3>
						<?php } ?>
						<dl class="c2p-facts c2p-facts-<?php echo hsc($sectionKey);?>">
							<?php foreach ($this->fieldsBySection[$sectionKey] as $field) { ?>
								<dt><?php echo hsc(($sectionKey === 'contact') ? $field['formLabel'] : $field['label']);?></dt>
								<dd class="commerce2-partner-fact-<?php echo hsc($field['name']);?>"><?php echo hsc(isset($this->factValues[$field['name']]) ? $this->factValues[$field['name']] : $this->values[$field['name']]);?></dd>
							<?php } ?>
						</dl>
					<?php } ?>
					<p class="c2p-muted"><?php echo KText::_('COMPANY_CHANGE_HINT_DIALOG', 'Something changed? Edit the company details - we check your request and update them.');?></p>
				</section>

				<?php
				// The last change request: waiting (with Withdraw), or what became of it.
				$changePart = 'status';
				require(dirname(__DIR__, 2).'/commerce2customer/tmpl/company_change.php');
				?>
				</div>

				<div>
					<section class="c2p-card c2p-company-facts commerce2-partner-conditions">
						<h2><?php echo KText::_('COMMERCE2_PARTNER_YOUR_CONDITIONS', 'Your conditions');?></h2>
						<dl class="c2p-facts">
							<dt><?php echo KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission');?></dt>
							<dd class="commerce2-partner-commission-rate"><?php echo hsc($percent($this->rates['commissionPercent']));?></dd>
							<dt><?php echo KText::_('COMMERCE2_PARTNER_LABEL_OVERAGE', 'Share of the overage');?></dt>
							<dd class="commerce2-partner-overage-rate"><?php echo hsc($percent($this->rates['overagePercent']));?></dd>
							<?php foreach ($this->conditions as $label => $value) { ?>
								<dt><?php echo hsc($label);?></dt>
								<dd><?php echo hsc($value);?></dd>
							<?php } ?>
						</dl>
						<p class="c2p-muted"><?php echo KText::_('COMMERCE2_PARTNER_RATES_HINT', 'Single products can carry other percentages - each quote shows what applies to it.');?></p>
					</section>

					<?php if ($this->territoriesEnabled) { ?>
						<section class="c2p-card c2p-company-facts commerce2-partner-territories">
							<h2><?php echo KText::_('COMMERCE2_PARTNER_TERRITORIES_TITLE', 'Your sales territories');?></h2>
							<?php if ($this->territories) { ?>
								<ul class="c2p-territories commerce2-partner-territory-list">
									<?php foreach ($this->territories as $place) { ?>
										<li class="commerce2-partner-territory"><?php echo hsc($place);?></li>
									<?php } ?>
								</ul>
								<p class="c2p-muted"><?php echo KText::_('COMMERCE2_PARTNER_TERRITORIES_HINT', 'Assigned by us. Write to us if something should change.');?></p>
							<?php } else { ?>
								<p class="c2p-muted commerce2-partner-territories-empty"><?php echo hsc(sprintf(KText::_('COMMERCE2_PARTNER_TERRITORIES_NONE', 'No sales territories assigned yet - ask %s.'), $this->storeName));?></p>
							<?php } ?>
						</section>
					<?php } ?>
				</div>

			</div>

			<?php // Who works for the company, their roles - and a supervisor's tools (ConfigboxCommerce2PartnerTeam). ?>
			<?php require(__DIR__.'/colleagues.php'); ?>

			<?php require(dirname(__DIR__, 2).'/commerce2customer/tmpl/timezone_card.php'); ?>
			<?php require(dirname(__DIR__, 2).'/commerce2customer/tmpl/currency_card.php'); ?>

			<?php $changePart = 'dialog'; require(dirname(__DIR__, 2).'/commerce2customer/tmpl/company_change.php'); ?>

		<?php } ?>

	<?php } ?>

	<?php
	// "Add a customer" and "Edit" open the form in a dialog (configbox/formmodal); without the script
	// they lead to the form below, which configbox/storefrontarea brings into view.
	// Sending the forms - the busy button, no second click, the answer - is configbox/xhrforms'.
	?>

</div>
