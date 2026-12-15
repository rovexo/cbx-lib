<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuotes */

// How quotes are priced and how long they are valid, where quotes are worked - as a line to read.
// Both are changed in Settings > Quotes. Only on the full listing - a filtered or paged reload of
// the list replaces the list, not this.
if ($this->urlSettings) { ?>
	<div class="d-flex flex-wrap align-items-center gap-2 mb-2 cb-quote-settings-summary">
		<span class="small text-body-secondary flex-grow-1">
			<?php echo KText::_('COMMERCE2_QUOTE_SETTING_PRICING', 'Pricing of new quotes');?>: <span class="cb-quote-pricing-mode"><?php echo hsc(mb_strtolower($this->quotePricingModeLabel));?></span>
			· <?php echo KText::_('COMMERCE2_QUOTE_SETTING_VALIDITY_LABEL', 'A quote is valid for');?> <span class="cb-quote-validity-days"><?php echo (int) $this->quoteValidityDays;?></span> <?php echo KText::_('COMMERCE2_UNIT_DAYS', 'days');?>
			<?php if ($this->waitingCount) { ?>
				· <strong class="cb-quotes-waiting text-warning-emphasis"><?php echo hsc(sprintf(KText::_('COMMERCE2_QUOTES_PRICE_REQUESTED_COUNT', 'Price requested: %s'), (int) $this->waitingCount));?></strong>
			<?php } ?>
		</span>
		<?php if ($this->mayOpenSettings) { ?>
		<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-quote-settings-link" href="<?php echo $this->urlSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a>
		<?php } ?>
	</div>
<?php }

// The quote filters beyond the listing's own - pricing, from whom, the regional sales manager, released
// by ... (ConfigboxQuotePricing). They stay set (session) until reset; Kenedo's own filters, paging and
// sorting work on top of them.
if ($this->urlList) {
	$f = $this->quoteFilters;
	$choices = $this->filterChoices;
	$select = function($name, $label, array $options, $anyLabel) use ($f) { ?>
		<div class="col-sm-6 col-lg-3">
			<label class="form-label small mb-1" for="cb-quote-filter-<?php echo $name;?>"><?php echo hsc($label);?></label>
			<select class="form-select form-select-sm cb-quote-filter-<?php echo $name;?>" id="cb-quote-filter-<?php echo $name;?>" name="qp[<?php echo $name;?>]">
				<option value=""><?php echo hsc($anyLabel);?></option>
				<?php foreach ($options as $value => $text) { ?>
					<option value="<?php echo hsc((string) $value);?>"<?php echo ((string) $f[$name] === (string) $value && (string) $value !== '') ? ' selected' : '';?>><?php echo hsc($text);?></option>
				<?php } ?>
			</select>
		</div>
	<?php };
	$input = function($name, $label, $type = 'text', $extra = '') use ($f) { ?>
		<div class="col-sm-6 col-lg-3">
			<label class="form-label small mb-1" for="cb-quote-filter-<?php echo $name;?>"><?php echo hsc($label);?></label>
			<input type="<?php echo $type;?>" class="form-control form-control-sm cb-quote-filter-<?php echo $name;?>" id="cb-quote-filter-<?php echo $name;?>" name="qp[<?php echo $name;?>]" value="<?php echo hsc((string) $f[$name]);?>"<?php echo $extra;?> />
		</div>
	<?php };
	$check = function($name, $label) use ($f) { ?>
		<div class="form-check form-check-inline">
			<input type="checkbox" class="form-check-input cb-quote-filter-<?php echo $name;?>" id="cb-quote-filter-<?php echo $name;?>" name="qp[<?php echo $name;?>]" value="1"<?php echo $f[$name] ? ' checked' : '';?> />
			<label class="form-check-label small" for="cb-quote-filter-<?php echo $name;?>"><?php echo hsc($label);?></label>
		</div>
	<?php };
	$any = KText::_('QUOTE_FILTER_ANY', 'All');
	?>
	<details class="card mb-3 cb-quote-filters"<?php echo $this->activeFilterCount ? ' open' : '';?>>
		<summary class="card-header small fw-semibold">
			<?php echo KText::_('QUOTE_FILTERS', 'Filter quotes');?>
			<?php if ($this->activeFilterCount) { ?>
				<span class="badge text-bg-primary ms-1 cb-quote-filters-active"><?php echo hsc(sprintf(KText::_('QUOTE_FILTERS_ACTIVE', '%s active'), (int) $this->activeFilterCount));?></span>
			<?php } ?>
		</summary>
		<form method="get" action="<?php echo hsc($this->urlList);?>" class="card-body cb-quote-filter-form">
			<input type="hidden" name="option" value="com_configbox" />
			<input type="hidden" name="controller" value="quotes" />
			<input type="hidden" name="qp_apply" value="1" />
			<div class="row g-2 mb-2">
				<?php
				$select('pricing', KText::_('QUOTE_FILTER_PRICING', 'Pricing'), array('auto' => KText::_('QUOTE_PRICING_AUTOMATIC', 'Automatic pricing'), 'on_request' => KText::_('QUOTE_PRICING_MANUAL', 'Manual pricing')), KText::_('QUOTE_FILTER_PRICING_BOTH', 'Automatic and manual'));
				$select('from', KText::_('QUOTE_FILTER_FROM', 'From'), array('partners' => KText::_('QUOTE_FILTER_FROM_PARTNERS', 'Sales partners'), 'direct' => KText::_('QUOTE_FILTER_FROM_DIRECT', 'Direct customers')), KText::_('QUOTE_FILTER_FROM_BOTH', 'Sales partners and direct customers'));
				$select('status', KText::_('Status'), ConfigboxCommerceEnums::quoteStatus(), $any);
				if ($choices['managers']) {
					$select('manager', KText::_('QUOTE_FACT_MANAGER', 'Regional sales manager'), $choices['managers'], $any);
				}
				$select('partner', KText::_('QUOTE_FACT_PARTNER', 'Sales partner'), $choices['partners'], $any);
				$input('customer', KText::_('QUOTE_FILTER_CUSTOMER', 'Customer or company'));
				$input('q', KText::_('QUOTE_FILTER_SEARCH', 'Quote number or partner code'), 'search');
				$select('released_by', KText::_('COMMERCE2_QUOTE_LABEL_RELEASED_BY', 'Prices released by'), $choices['releasedBy'], $any);
				$input('requested_from', KText::_('QUOTE_FILTER_REQUESTED_FROM', 'Requested from'), 'date');
				$input('requested_to', KText::_('QUOTE_FILTER_REQUESTED_TO', 'Requested until'), 'date');
				$input('released_from', KText::_('QUOTE_FILTER_RELEASED_FROM', 'Released from'), 'date');
				$input('released_to', KText::_('QUOTE_FILTER_RELEASED_TO', 'Released until'), 'date');
				$input('amount_min', KText::_('QUOTE_FILTER_AMOUNT_MIN', 'Net amount from'), 'text', ' inputmode="decimal"');
				$input('amount_max', KText::_('QUOTE_FILTER_AMOUNT_MAX', 'Net amount up to'), 'text', ' inputmode="decimal"');
				if ($choices['countries']) {
					$select('country', KText::_('QUOTE_FILTER_COUNTRY', 'Sales partner\'s country'), $choices['countries'], $any);
				}
				?>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-2">
				<?php
				$check('awaiting', KText::_('QUOTE_FILTER_AWAITING', 'Price requested only'));
				$check('overdue', KText::_('QUOTE_FILTER_OVERDUE', 'Past their validity only'));
				?>
				<div class="ms-auto d-flex gap-2">
					<a class="btn btn-sm btn-outline-secondary cb-quote-filter-reset" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=quotes&qp_reset=1', false));?>"><?php echo KText::_('QUOTE_FILTER_RESET', 'Reset');?></a>
					<button type="submit" class="btn btn-sm btn-primary cb-quote-filter-apply">
						<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
						<?php echo KText::_('QUOTE_FILTER_APPLY', 'Show quotes');?>
					</button>
				</div>
			</div>
		</form>
	</details>
	<script>
	(function () {
		const form = document.querySelector('.cb-quote-filter-form');
		if (!form) { return; }
		form.addEventListener('submit', function () {
			const button = form.querySelector('.cb-quote-filter-apply');
			button.querySelector('.spinner-border').classList.remove('d-none');
			window.setTimeout(function () { button.disabled = true; }, 0);
		});
	})();
	</script>
<?php }

require(KPATH_LISTING_TMPL);
