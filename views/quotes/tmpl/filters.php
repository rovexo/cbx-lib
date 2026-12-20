<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The filter panel of the quotes list, folded behind the list's Filters button like any list's filters
 * (KenedoView::$listFiltersHtml, set in ConfigboxViewQuotes::prepareTemplateVarsList()). Every field is
 * qp[name], a name ConfigboxQuotePricing::cleanFilters() knows. Filters of a store's own fields are not here
 * but in a row of their own below (ConfigboxViewQuotes::getFilterInputs()); the same button folds both.
 *
 * Uses $this->quoteFilters, filterChoices, urlList, urlReset.
 *
 * @var $this ConfigboxViewQuotes
 */
$f = $this->quoteFilters;
$choices = $this->filterChoices;
$select = function($name, $label, array $options, $anyLabel) use ($f) { ?>
	<div class="col-sm-6 col-lg-3">
		<label class="form-label mb-1" for="cb-quote-filter-<?php echo $name;?>"><?php echo hsc($label);?></label>
		<select class="form-select cb-quote-filter-<?php echo $name;?>" id="cb-quote-filter-<?php echo $name;?>" name="qp[<?php echo $name;?>]">
			<option value=""><?php echo hsc($anyLabel);?></option>
			<?php foreach ($options as $value => $text) { ?>
				<option value="<?php echo hsc((string) $value);?>"<?php echo ((string) $f[$name] === (string) $value && (string) $value !== '') ? ' selected' : '';?>><?php echo hsc($text);?></option>
			<?php } ?>
		</select>
	</div>
<?php };
$input = function($name, $label, $type = 'text', $extra = '') use ($f) { ?>
	<div class="col-sm-6 col-lg-3">
		<label class="form-label mb-1" for="cb-quote-filter-<?php echo $name;?>"><?php echo hsc($label);?></label>
		<input type="<?php echo $type;?>" class="form-control cb-quote-filter-<?php echo $name;?>" id="cb-quote-filter-<?php echo $name;?>" name="qp[<?php echo $name;?>]" value="<?php echo hsc((string) $f[$name]);?>"<?php echo $extra;?> />
	</div>
<?php };
$check = function($name, $label) use ($f) { ?>
	<div class="form-check form-check-inline">
		<input type="checkbox" class="form-check-input cb-quote-filter-<?php echo $name;?>" id="cb-quote-filter-<?php echo $name;?>" name="qp[<?php echo $name;?>]" value="1"<?php echo $f[$name] ? ' checked' : '';?> />
		<label class="form-check-label" for="cb-quote-filter-<?php echo $name;?>"><?php echo hsc($label);?></label>
	</div>
<?php };
$any = KText::_('QUOTE_FILTER_ANY', 'All');
?>
<div class="card mb-3 cb-quote-filters">
	<form method="get" action="<?php echo hsc($this->urlList);?>" class="card-body cb-quote-filter-form">
		<input type="hidden" name="option" value="com_configbox" />
		<input type="hidden" name="controller" value="quotes" />
		<input type="hidden" name="qp_apply" value="1" />
		<div class="row g-3 mb-3 align-items-end cb-filter-grid">
			<?php
			$select('pricing', KText::_('QUOTE_FILTER_PRICING', 'Pricing'), array('auto' => KText::_('QUOTE_PRICING_AUTOMATIC', 'Automatic pricing'), 'on_request' => KText::_('QUOTE_PRICING_MANUAL', 'Manual pricing')), $any);
			$select('from', KText::_('QUOTE_FILTER_FROM', 'From'), array('partners' => KText::_('QUOTE_FILTER_FROM_PARTNERS', 'Sales partners'), 'direct' => KText::_('QUOTE_FILTER_FROM_DIRECT', 'Direct customers')), $any);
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
			$input('reference', KText::_('COMMERCE2_LABEL_CUSTOMER_REFERENCE', 'Customer reference'));
			$input('cost_center', KText::_('COMMERCE2_LABEL_COST_CENTER', 'Cost centre'));
			?>
		</div>
		<div class="d-flex flex-wrap align-items-center gap-2">
			<?php
			$check('awaiting', KText::_('QUOTE_FILTER_AWAITING', 'Price requested only'));
			$check('overdue', KText::_('QUOTE_FILTER_OVERDUE', 'Past their validity only'));
			?>
			<div class="ms-auto d-flex gap-2">
				<a class="btn btn-outline-secondary cb-quote-filter-reset" href="<?php echo hsc($this->urlReset);?>"><?php echo KText::_('QUOTE_FILTER_RESET', 'Reset');?></a>
				<button type="submit" class="btn btn-primary cb-quote-filter-apply">
					<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
					<?php echo KText::_('QUOTE_FILTER_APPLY', 'Show quotes');?>
				</button>
			</div>
		</div>
	</form>
</div>
