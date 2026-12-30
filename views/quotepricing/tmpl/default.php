<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuotepricing */
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

$statuses = ConfigboxCommerceEnums::quoteStatus();
$pricingLabels = array(
	'auto'       => KText::_('QUOTE_PRICING_AUTOMATIC', 'Automatic pricing'),
	'on_request' => KText::_('QUOTE_PRICING_MANUAL', 'Manual pricing'),
);
$f = $this->filters;
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->staffBar) { $this->staffBar->renderView('bar'); } ?>

	<?php if ($this->urlBackToApprovals !== '') { ?>
		<p class="cb-quote-pricing-back"><a class="cb-link cb-back-to-approvals" href="<?php echo hsc($this->urlBackToApprovals);?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo KText::_('APPROVALS_BACK_TO', 'Back to approvals');?></a></p>
	<?php } ?>

	<div class="c2p-portal-head cb-quote-pricing-head">
		<h1><?php echo KText::_('QUOTE_PRICING_PAGE_TITLE', 'Quotes');?></h1>
		<?php if ($this->allowed) { ?>
			<a class="cb-badge c2p-badge <?php echo $this->waiting ? '' : 'cb-badge-quiet';?> cb-quote-pricing-waiting text-decoration-none" href="<?php echo hsc($this->getListUrl(array('awaiting' => 1, 'status' => '')));?>"><?php echo hsc(sprintf(KText::_('QUOTE_PRICING_WAITING_COUNT', '%s waiting for prices'), (int) $this->waiting));?></a>
		<?php } ?>
	</div>

	<?php if (!$this->allowed) { ?>
		<section class="cb-card c2p-card cb-quote-pricing-not-allowed">
			<p class="c2p-empty"><?php echo KText::_('QUOTE_PRICING_NOT_ALLOWED', 'This page is for the people who price quotes. Your account may not price quotes.');?></p>
		</section>
	</div>
	<?php return; } ?>

	<p class="c2p-lede"><?php echo KText::_('QUOTE_PRICING_LIST_INTRO', 'All quotes you may see - priced automatically and priced by hand. Open one that waits for prices to release them, or to decline or return the request.');?></p>

	<?php
	// A GET form drops the query of its action: on a site without search-engine-friendly addresses
	// the page's parameters go along as fields.
	$action = KLink::getRoute(ConfigboxQuotePricing::getPageLink(), false);
	parse_str((string) parse_url($action, PHP_URL_QUERY), $pageQuery);
	?>
	<form method="get" action="<?php echo hsc(strtok($action, '?'));?>" class="cb-card c2p-card cb-quote-pricing-filters">
		<?php // Still opened from the approvals page after filtering: the way back stays. ?>
		<?php if ($this->urlBackToApprovals !== '') { ?>
			<input type="hidden" name="<?php echo hsc(ConfigboxApprovals::BACK_PARAM);?>" value="<?php echo hsc(KRequest::getString(ConfigboxApprovals::BACK_PARAM, 'approvals'));?>" />
		<?php } ?>
		<?php foreach ($pageQuery as $name => $value) { if (is_scalar($value)) { ?>
			<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
		<?php } } ?>

		<div class="cb-quote-pricing-filter-grid">
			<div class="c2p-field">
				<label for="cb-qp-q"><?php echo KText::_('QUOTE_PRICING_FILTER_SEARCH', 'Quote number or partner code');?></label>
				<input type="search" class="cb-field" id="cb-qp-q" name="f[q]" value="<?php echo hsc($f['q']);?>" />
			</div>
			<div class="c2p-field">
				<label for="cb-qp-pricing"><?php echo KText::_('QUOTE_PRICING_FILTER_PRICING', 'Pricing');?></label>
				<select class="cb-field" id="cb-qp-pricing" name="f[pricing]">
					<option value=""><?php echo KText::_('QUOTE_PRICING_FILTER_BOTH', 'Automatic and manual');?></option>
					<?php foreach ($pricingLabels as $key => $label) { ?>
						<option value="<?php echo hsc($key);?>"<?php echo ($f['pricing'] === $key) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
					<?php } ?>
				</select>
			</div>
			<div class="c2p-field">
				<label for="cb-qp-from"><?php echo KText::_('QUOTE_PRICING_FILTER_FROM', 'From');?></label>
				<select class="cb-field" id="cb-qp-from" name="f[from]">
					<option value=""><?php echo KText::_('QUOTE_PRICING_FILTER_FROM_ALL', 'Sales partners and direct customers');?></option>
					<option value="partners"<?php echo ($f['from'] === 'partners') ? ' selected="selected"' : '';?>><?php echo KText::_('QUOTE_PRICING_FILTER_FROM_PARTNERS', 'Sales partners');?></option>
					<option value="direct"<?php echo ($f['from'] === 'direct') ? ' selected="selected"' : '';?>><?php echo KText::_('QUOTE_PRICING_FILTER_FROM_DIRECT', 'Direct customers');?></option>
				</select>
			</div>
			<div class="c2p-field">
				<label for="cb-qp-status"><?php echo KText::_('QUOTE_PRICING_FILTER_STATUS', 'Status');?></label>
				<select class="cb-field" id="cb-qp-status" name="f[status]">
					<option value=""><?php echo KText::_('COMMERCE2_PARTNER_FILTER_ALL_STATUSES', 'Every status');?></option>
					<?php foreach ($statuses as $key => $label) { ?>
						<option value="<?php echo hsc($key);?>"<?php echo ($f['status'] === $key) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
					<?php } ?>
				</select>
			</div>
			<div class="c2p-field">
				<label for="cb-qp-customer"><?php echo KText::_('QUOTE_PRICING_FILTER_CUSTOMER', 'Customer or company');?></label>
				<input type="search" class="cb-field" id="cb-qp-customer" name="f[customer]" value="<?php echo hsc($f['customer']);?>" />
			</div>
			<?php if ($this->choices['partners']) { ?>
				<div class="c2p-field">
					<label for="cb-qp-partner"><?php echo KText::_('QUOTE_PRICING_FILTER_PARTNER', 'Sales partner');?></label>
					<select class="cb-field" data-always-search="1" id="cb-qp-partner" name="f[partner]">
						<option value="0"><?php echo KText::_('QUOTE_PRICING_FILTER_ANY', 'Any');?></option>
						<?php foreach ($this->choices['partners'] as $id => $label) { ?>
							<option value="<?php echo (int) $id;?>"<?php echo ($f['partner'] === (int) $id) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
			<?php } ?>
			<?php if ($this->choices['managers']) { ?>
				<div class="c2p-field">
					<label for="cb-qp-manager"><?php echo KText::_('QUOTE_PRICING_FILTER_MANAGER', 'Regional sales manager');?></label>
					<select class="cb-field" data-always-search="1" id="cb-qp-manager" name="f[manager]">
						<option value="0"><?php echo KText::_('QUOTE_PRICING_FILTER_ANY', 'Any');?></option>
						<?php foreach ($this->choices['managers'] as $id => $label) { ?>
							<option value="<?php echo (int) $id;?>"<?php echo ($f['manager'] === (int) $id) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
			<?php } ?>
			<?php if ($this->choices['releasedBy']) { ?>
				<div class="c2p-field">
					<label for="cb-qp-released-by"><?php echo KText::_('QUOTE_PRICING_FILTER_RELEASED_BY', 'Released by');?></label>
					<select class="cb-field" data-always-search="1" id="cb-qp-released-by" name="f[released_by]">
						<option value="0"><?php echo KText::_('QUOTE_PRICING_FILTER_ANY', 'Any');?></option>
						<?php foreach ($this->choices['releasedBy'] as $id => $label) { ?>
							<option value="<?php echo (int) $id;?>"<?php echo ($f['released_by'] === (int) $id) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
			<?php } ?>
			<?php if ($this->choices['countries']) { ?>
				<div class="c2p-field">
					<label for="cb-qp-country"><?php echo KText::_('QUOTE_PRICING_FILTER_COUNTRY', 'Partner country');?></label>
					<select class="cb-field" data-always-search="1" id="cb-qp-country" name="f[country]">
						<option value=""><?php echo KText::_('QUOTE_PRICING_FILTER_ANY', 'Any');?></option>
						<?php foreach ($this->choices['countries'] as $code => $label) { ?>
							<option value="<?php echo hsc($code);?>"<?php echo ($f['country'] === $code) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
			<?php } ?>
			<div class="c2p-field cb-quote-pricing-field-range">
				<label for="cb-qp-requested-from"><?php echo KText::_('QUOTE_PRICING_FILTER_REQUESTED', 'Requested between');?></label>
				<div class="cb-quote-pricing-range">
					<input type="date" class="cb-field" id="cb-qp-requested-from" name="f[requested_from]" value="<?php echo hsc($f['requested_from']);?>" />
					<input type="date" class="cb-field" id="cb-qp-requested-to" name="f[requested_to]" value="<?php echo hsc($f['requested_to']);?>" aria-label="<?php echo hsc(KText::_('QUOTE_PRICING_FILTER_AND', 'and'));?>" />
				</div>
			</div>
			<div class="c2p-field cb-quote-pricing-field-range">
				<label for="cb-qp-released-from"><?php echo KText::_('QUOTE_PRICING_FILTER_RELEASED', 'Released between');?></label>
				<div class="cb-quote-pricing-range">
					<input type="date" class="cb-field" id="cb-qp-released-from" name="f[released_from]" value="<?php echo hsc($f['released_from']);?>" />
					<input type="date" class="cb-field" id="cb-qp-released-to" name="f[released_to]" value="<?php echo hsc($f['released_to']);?>" aria-label="<?php echo hsc(KText::_('QUOTE_PRICING_FILTER_AND', 'and'));?>" />
				</div>
			</div>
			<div class="c2p-field cb-quote-pricing-field-range">
				<label for="cb-qp-amount-min"><?php echo KText::_('QUOTE_PRICING_FILTER_AMOUNT', 'Net amount from - to');?></label>
				<div class="cb-quote-pricing-range">
					<input type="text" inputmode="decimal" class="cb-field" id="cb-qp-amount-min" name="f[amount_min]" value="<?php echo hsc($f['amount_min']);?>" />
					<input type="text" inputmode="decimal" class="cb-field" id="cb-qp-amount-max" name="f[amount_max]" value="<?php echo hsc($f['amount_max']);?>" aria-label="<?php echo hsc(KText::_('QUOTE_PRICING_FILTER_AMOUNT_TO', 'Net amount to'));?>" />
				</div>
			</div>
			<?php // The filters a store added (src/Sales/Quotes/Filters/ of its customization folder); the ticks follow below ?>
			<?php foreach ($this->addedFilters as $key => $filter) { if ($filter->getInput() !== QuoteListFilter::INPUT_CHECKBOX) { ?>
				<?php $fieldId = 'cb-qp-'.str_replace('_', '-', $key); ?>
				<div class="c2p-field cb-quote-pricing-field-added">
					<label for="<?php echo hsc($fieldId);?>"><?php echo hsc($filter->getLabel());?></label>
					<?php if ($filter->getInput() === QuoteListFilter::INPUT_SELECT) { ?>
						<?php $filterChoices = $filter->getChoices(); ?>
						<select class="cb-field" id="<?php echo hsc($fieldId);?>" name="f[<?php echo hsc($key);?>]"<?php echo (count($filterChoices) > 10) ? ' data-always-search="1"' : '';?>>
							<option value="<?php echo hsc((string) $filter->getDefault());?>"><?php echo KText::_('QUOTE_PRICING_FILTER_ANY', 'Any');?></option>
							<?php foreach ($filterChoices as $value => $label) { ?>
								<option value="<?php echo hsc((string) $value);?>"<?php echo ((string) $f[$key] === (string) $value) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
					<?php } elseif ($filter->getInput() === QuoteListFilter::INPUT_AMOUNT) { ?>
						<input type="text" inputmode="decimal" class="cb-field" id="<?php echo hsc($fieldId);?>" name="f[<?php echo hsc($key);?>]" value="<?php echo hsc((string) $f[$key]);?>" />
					<?php } else { ?>
						<input type="<?php echo in_array($filter->getInput(), array(QuoteListFilter::INPUT_DATE, QuoteListFilter::INPUT_SEARCH), true) ? $filter->getInput() : 'text';?>" class="cb-field" id="<?php echo hsc($fieldId);?>" name="f[<?php echo hsc($key);?>]" value="<?php echo hsc((string) $f[$key]);?>" />
					<?php } ?>
				</div>
			<?php } } ?>
		</div>

		<div class="cb-quote-pricing-filter-actions">
			<label class="form-check">
				<input type="checkbox" class="form-check-input" name="f[awaiting]" value="1" id="cb-qp-awaiting"<?php echo $f['awaiting'] ? ' checked="checked"' : '';?> />
				<span class="form-check-label"><?php echo KText::_('QUOTE_PRICING_FILTER_AWAITING', 'Price requested only');?></span>
			</label>
			<label class="form-check">
				<input type="checkbox" class="form-check-input" name="f[overdue]" value="1" id="cb-qp-overdue"<?php echo $f['overdue'] ? ' checked="checked"' : '';?> />
				<span class="form-check-label"><?php echo KText::_('QUOTE_PRICING_FILTER_OVERDUE', 'Past their validity only');?></span>
			</label>
			<?php foreach ($this->addedFilters as $key => $filter) { if ($filter->getInput() === QuoteListFilter::INPUT_CHECKBOX) { ?>
				<label class="form-check">
					<input type="checkbox" class="form-check-input" name="f[<?php echo hsc($key);?>]" value="1" id="cb-qp-<?php echo hsc(str_replace('_', '-', $key));?>"<?php echo $f[$key] ? ' checked="checked"' : '';?> />
					<span class="form-check-label"><?php echo hsc($filter->getLabel());?></span>
				</label>
			<?php } } ?>
			<button type="submit" class="cb-btn cb-btn-primary cb-quote-pricing-filter-apply"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_APPLY', 'Show');?></button>
			<?php if ($this->activeFilters) { ?>
				<a class="cb-btn cb-btn-outline cb-quote-pricing-filter-reset" href="<?php echo hsc($this->urlList);?>"><?php echo hsc(sprintf(KText::_('QUOTE_PRICING_FILTER_RESET', 'Reset %s filters'), (int) $this->activeFilters));?></a>
			<?php } ?>
		</div>
	</form>

	<section class="cb-card c2p-card cb-quote-pricing-list">
		<div class="c2p-card-head">
			<h2><?php echo hsc(sprintf(KText::_('QUOTE_PRICING_FOUND', '%s quotes'), (int) $this->total));?></h2>
		</div>

		<?php if (!$this->rows) { ?>
			<p class="c2p-empty cb-quote-pricing-none"><?php echo KText::_('QUOTE_PRICING_NONE', 'No quote matches.');?></p>
		<?php } else { ?>
			<div class="c2p-table-wrap cb-line-cards-wrap">
				<table class="c2p-table cb-quote-pricing-table cb-line-cards">
					<thead>
						<tr>
							<th><?php echo KText::_('QUOTE_PRICING_COL_QUOTE', 'Quote');?></th>
							<th><?php echo KText::_('QUOTE_PRICING_COL_STATUS', 'Status');?></th>
							<th><?php echo KText::_('QUOTE_PRICING_COL_PRICING', 'Pricing');?></th>
							<th><?php echo KText::_('QUOTE_PRICING_COL_CUSTOMER', 'Customer');?></th>
							<th><?php echo KText::_('QUOTE_PRICING_COL_PARTNER', 'Sales partner');?></th>
							<th><?php echo KText::_('QUOTE_PRICING_COL_MANAGER', 'Regional sales manager');?></th>
							<th><?php echo KText::_('APPROVALS_REQUESTED_ON', 'Requested on');?></th>
							<th><?php echo KText::_('QUOTE_PRICING_COL_RELEASED', 'Released');?></th>
							<th class="num"><?php echo KText::_('QUOTE_PRICING_COL_AMOUNT', 'Net');?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->rows as $row) { ?>
							<tr class="cb-quote-pricing-row" data-quote-id="<?php echo (int) $row->id;?>" data-status="<?php echo hsc($row->status);?>">
								<td class="text-nowrap"><a class="c2p-doc-number cb-quote-pricing-open" href="<?php echo hsc(KLink::getRoute(ConfigboxQuotePricing::getPageLink((int) $row->id), false));?>"><?php echo hsc($row->quote_number);?></a><?php echo ((int) $row->revision > 1) ? ' <span class="c2p-muted">'.hsc(sprintf(KText::_('QUOTE_PRICING_REVISION_SHORT', 'rev. %s'), (int) $row->revision)).'</span>' : '';?></td>
								<td data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_STATUS', 'Status'));?>"><span class="cb-badge c2p-badge"><?php echo hsc(isset($statuses[$row->status]) ? $statuses[$row->status] : $row->status);?></span></td>
								<td class="cb-quote-pricing-mode" data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_PRICING', 'Pricing'));?>"><?php echo hsc(isset($pricingLabels[$row->pricing_mode]) ? $pricingLabels[$row->pricing_mode] : $row->pricing_mode);?></td>
								<td data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_CUSTOMER', 'Customer'));?>"><?php echo hsc((string) $row->customer_name);?></td>
								<td data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_PARTNER', 'Sales partner'));?>"><?php echo $row->partner_id ? hsc($row->partner_name).($row->partner_code ? ' <span class="c2p-muted">'.hsc($row->partner_code).'</span>' : '') : '<span class="c2p-muted">'.KText::_('QUOTE_PRICING_DIRECT', 'Direct customer').'</span>';?></td>
								<td data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_MANAGER', 'Regional sales manager'));?>"><?php echo hsc((string) $row->manager_name);?></td>
								<td data-label="<?php echo hsc(KText::_('APPROVALS_REQUESTED_ON', 'Requested on'));?>"><?php echo hsc($this->when($row->requested_at));?></td>
								<td class="cb-quote-pricing-released" data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_RELEASED', 'Released'));?>"><?php echo hsc($this->when($row->released_at));?><?php echo ($row->released_by !== '') ? '<div class="c2p-muted cb-quote-pricing-released-by">'.hsc($row->released_by).'</div>' : '';?></td>
								<td class="num" data-label="<?php echo hsc(KText::_('QUOTE_PRICING_COL_AMOUNT', 'Net'));?>"><?php // Manual pricing: no amount until the store released its prices (the calculated one is not the offer).
									echo ($row->total_net === null || ($row->pricing_mode === 'on_request' && empty($row->released_at))) ? '' : hsc(ConfigboxApprovals::formatAmount($row->total_net, $row->currency));?></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>

			<?php if ($this->total > ConfigboxViewQuotepricing::PAGE_SIZE) {
				$pages = (int) ceil($this->total / ConfigboxViewQuotepricing::PAGE_SIZE); ?>
				<nav class="c2p-pager cb-quote-pricing-pager" aria-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_PAGER_LABEL', 'Pages'));?>">
					<span class="c2p-pager-range"><?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_PAGER_RANGE', '%1$s to %2$s of %3$s'), ($this->page - 1) * ConfigboxViewQuotepricing::PAGE_SIZE + 1, min($this->total, $this->page * ConfigboxViewQuotepricing::PAGE_SIZE), $this->total));?></span>
					<?php if ($this->page > 1) { ?>
						<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->getListUrl(array(), $this->page - 1));?>" rel="prev"><?php echo KText::_('COMMERCE2_CUSTOMER_PAGER_NEWER', 'Newer');?></a>
					<?php } ?>
					<?php if ($this->page < $pages) { ?>
						<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->getListUrl(array(), $this->page + 1));?>" rel="next"><?php echo KText::_('COMMERCE2_CUSTOMER_PAGER_OLDER', 'Older');?></a>
					<?php } ?>
				</nav>
			<?php } ?>
		<?php } ?>
	</section>
</div>
