<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The search and status bar of the quotes and orders tabs. Reads $this->listTab (quotes | orders), $this->listStatuses
 * (status => label), $this->filters and $this->tabUrls.
 * On a phone the filters fold behind one "Filter" button with the number of filters in use (configbox/storefrontarea::
 * initFilterFoldEach opens and closes it); without the script they stay open.
 *
 * @var $this ConfigboxViewCommerce2customer
 */
?>
	<?php
	$activeFilters = (int) ($this->filters['q'] !== '') + (int) ($this->filters['status'] !== '');
	$fieldsId = 'commerce2-customer-'.$this->listTab.'-filter-fields';
	?>
	<form method="get" action="<?php echo hsc(strtok($this->tabUrls[$this->listTab], '?'));?>" class="c2p-filters commerce2-customer-filters">
		<button type="button" class="cb-btn cb-btn-outline c2p-filter-toggle" aria-expanded="false" aria-controls="<?php echo hsc($fieldsId);?>">
			<span class="c2p-filter-toggle-label"><?php echo KText::_('COMMERCE2_FILTER_TOGGLE', 'Filter');?></span>
			<?php if ($activeFilters) { ?>
				<span class="cb-badge c2p-filter-count" aria-hidden="true"><?php echo $activeFilters;?></span>
				<span class="visually-hidden"><?php echo hsc(sprintf(KText::_('COMMERCE2_FILTER_ACTIVE_COUNT', '%s in use'), $activeFilters));?></span>
			<?php } ?>
			<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
		</button>
		<?php
		// A GET form drops the query of its action: where the tab's address has one (a site
		// without search-engine-friendly addresses), its parameters go along as fields.
		parse_str((string) parse_url($this->tabUrls[$this->listTab], PHP_URL_QUERY), $tabQuery);
		foreach ($tabQuery as $name => $value) {
			if (is_scalar($value)) { ?>
				<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
			<?php }
		} ?>
		<?php
		// A label next to its field, not around it: the status select becomes a Tom Select
		// (configbox/storefrontarea), and a click inside a label is passed on to the hidden select. ?>
		<div class="c2p-filters-fields" id="<?php echo hsc($fieldsId);?>">
		<div class="c2p-filter c2p-filter-search">
			<label for="commerce2-customer-<?php echo hsc($this->listTab);?>-filter-q"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_SEARCH', 'Search');?></label>
			<input type="search" class="cb-field" id="commerce2-customer-<?php echo hsc($this->listTab);?>-filter-q" name="filter_q" value="<?php echo hsc($this->filters['q']);?>" placeholder="<?php echo hsc($this->membership ? KText::_('COMMERCE2_CUSTOMER_FILTER_SEARCH_HINT_COMPANY', 'Number, reference or colleague') : KText::_('COMMERCE2_CUSTOMER_FILTER_SEARCH_HINT', 'Number or reference'));?>" />
		</div>
		<div class="c2p-filter c2p-filter-status">
			<label for="commerce2-customer-<?php echo hsc($this->listTab);?>-filter-status"><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></label>
			<select class="cb-field" id="commerce2-customer-<?php echo hsc($this->listTab);?>-filter-status" name="filter_status">
				<option value=""><?php echo KText::_('COMMERCE2_PARTNER_FILTER_ALL_STATUSES', 'Every status');?></option>
				<?php foreach ($this->listStatuses as $key => $label) { ?>
					<option value="<?php echo hsc($key);?>"<?php echo ($key === $this->filters['status']) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
		</div>
		<button type="submit" class="cb-btn cb-btn-outline c2p-filter-button"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_APPLY', 'Show');?></button>
		</div>
	</form>
