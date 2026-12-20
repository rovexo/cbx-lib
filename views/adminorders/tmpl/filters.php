<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The filters of the classic orders list. One cb-filter with one Filter button: all its fields wait for it
 * (kenedo.js, hasListFilterButton). Each field has the class cb-list-filter and the name of a filter in $this->filters.
 *
 * Uses $this->filters, statusDropdown, hasActiveFilter.
 *
 * @var $this ConfigboxViewAdminorders
 */
?>
<div class="cb-filters cb-filters--collapsible<?php echo $this->hasActiveFilter ? ' cb-filters--active' : '';?>">
	<div class="cb-filter cb-filter--fields cb-filter-grid">
		<div class="cb-filter-field">
			<label class="form-label" for="filter_nameorder"><?php echo KText::_('Customer');?></label>
			<input class="cb-list-filter form-control" type="text" value="<?php echo hsc($this->filters['filter_nameorder']);?>" name="filter_nameorder" id="filter_nameorder" />
		</div>
		<div class="cb-filter-field">
			<label class="form-label" for="filter_startdate"><?php echo KText::_('Date from');?></label>
			<input class="cb-list-filter form-control" type="date" value="<?php echo hsc($this->filters['filter_startdate']);?>" name="filter_startdate" id="filter_startdate" />
		</div>
		<div class="cb-filter-field">
			<label class="form-label" for="filter_enddate"><?php echo KText::_('Date until');?></label>
			<input class="cb-list-filter form-control" type="date" value="<?php echo hsc($this->filters['filter_enddate']);?>" name="filter_enddate" id="filter_enddate" />
		</div>
		<div class="cb-filter-field">
			<label class="form-label" for="filter_status"><?php echo KText::_('Status');?></label>
			<?php echo $this->statusDropdown;?>
		</div>
		<?php if (!empty($this->filters['filter_user_id'])) { ?>
			<input type="hidden" class="cb-list-filter" name="filter_user_id" value="<?php echo (int) $this->filters['filter_user_id'];?>" />
		<?php } ?>
		<div class="cb-filter-buttons">
			<?php if ($this->hasActiveFilter) { ?>
				<button type="button" class="btn btn-outline-secondary trigger-reset-list-filters"><?php echo KText::_('QUOTE_FILTER_RESET', 'Reset');?></button>
			<?php } ?>
			<button type="button" class="cb-list-filter-btn btn btn-primary"><?php echo KText::_('Filter');?></button>
		</div>
	</div>
</div>
