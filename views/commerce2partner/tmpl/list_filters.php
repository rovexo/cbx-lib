<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The filter bar of the quotes, orders and customers tabs, from $this->filterBar (getDocumentFilterBar(),
 * getCustomerFilterBar()): tab, search (value, hint) and selects (name, label, options value => text, selected) - the
 * first option of a select is the one that filters nothing. Each filter is a label and its field side by side, not a
 * field inside its label: the selects become Tom Selects (configbox/storefrontarea), and a click inside a label is
 * passed on to the hidden select.
 * On a phone the filters fold behind one "Filter" button with the number of filters in use (configbox/storefrontarea::
 * initFilterFoldEach opens and closes it); without the script they stay open.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
$bar = $this->filterBar;
$tab = (string) $bar['tab'];
// In use: the search, and each select that is not at its first option (the one that filters nothing)
$activeFilters = (int) ((string) $bar['search']['value'] !== '');
foreach ($bar['selects'] as $select) {
	$activeFilters += (int) ((string) $select['selected'] !== (string) key($select['options']));
}
$fieldsId = 'commerce2-partner-'.$tab.'-filter-fields';
?>
<form method="get" action="<?php echo hsc(strtok($this->tabUrls[$tab], '?'));?>" class="c2p-filters commerce2-partner-filters commerce2-partner-<?php echo hsc($tab);?>-filters">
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
	parse_str((string) parse_url($this->tabUrls[$tab], PHP_URL_QUERY), $tabQuery);
	foreach ($tabQuery as $name => $value) {
		if (is_scalar($value)) { ?>
			<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
		<?php }
	} ?>
	<div class="c2p-filters-fields" id="<?php echo hsc($fieldsId);?>">
	<div class="c2p-filter c2p-filter-search">
		<label for="commerce2-partner-<?php echo hsc($tab);?>-filter-q"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_SEARCH', 'Search');?></label>
		<input type="search" class="cb-field" id="commerce2-partner-<?php echo hsc($tab);?>-filter-q" name="filter_q" value="<?php echo hsc($bar['search']['value']);?>" placeholder="<?php echo hsc($bar['search']['hint']);?>" />
	</div>
	<?php foreach ($bar['selects'] as $select) {
		$fieldId = 'commerce2-partner-'.$tab.'-'.str_replace('_', '-', $select['name']); ?>
		<div class="c2p-filter c2p-filter-<?php echo hsc(str_replace('filter_', '', $select['name']));?>">
			<label for="<?php echo hsc($fieldId);?>"><?php echo hsc($select['label']);?></label>
			<select class="cb-field" id="<?php echo hsc($fieldId);?>" name="<?php echo hsc($select['name']);?>">
				<?php foreach ($select['options'] as $value => $text) { ?>
					<option value="<?php echo hsc($value);?>"<?php echo ((string) $value === (string) $select['selected']) ? ' selected="selected"' : '';?>><?php echo hsc($text);?></option>
				<?php } ?>
			</select>
		</div>
	<?php } ?>
	<button type="submit" class="cb-btn cb-btn-outline c2p-filter-button"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_APPLY', 'Show');?></button>
	</div>
</form>
