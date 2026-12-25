<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Search and period; behind "More filters" the rest. Every field is te[name], a name
 * ConfigboxModelTrackingevents::cleanListFilters() knows. Override alone: templates/admintrackingevents/filters.php.
 *
 * @var $this ConfigboxViewAdmintrackingevents
 */
$f = $this->eventFilters;
$select = function($name, $label, $anyLabel) use ($f) { ?>
	<div class="cb-tracking-filter">
		<label class="form-label mb-1" for="cb-tracking-filter-<?php echo hsc($name);?>"><?php echo hsc($label);?></label>
		<select class="form-select" id="cb-tracking-filter-<?php echo hsc($name);?>" name="te[<?php echo hsc($name);?>]" data-cb-tracking-filter="<?php echo hsc($name);?>">
			<option value=""><?php echo hsc($anyLabel);?></option>
			<?php foreach ($this->filterChoices[$name] as $value => $text) { ?>
				<option value="<?php echo hsc((string) $value);?>"<?php echo ((string) $f[$name] === (string) $value) ? ' selected' : '';?>><?php echo hsc($text);?></option>
			<?php } ?>
		</select>
	</div>
<?php };
$input = function($name, $label, $type, $placeholder = '') use ($f) { ?>
	<div class="cb-tracking-filter cb-tracking-filter-<?php echo hsc($name);?>">
		<label class="form-label mb-1" for="cb-tracking-filter-<?php echo hsc($name);?>"><?php echo hsc($label);?></label>
		<input type="<?php echo hsc($type);?>" class="form-control" id="cb-tracking-filter-<?php echo hsc($name);?>" name="te[<?php echo hsc($name);?>]" value="<?php echo hsc($f[$name]);?>" placeholder="<?php echo hsc($placeholder);?>" />
	</div>
<?php };
$periods = ConfigboxModelTrackingevents::getPeriodLabels();
?>
<form method="get" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=admintrackingevents', false));?>" class="cb-tracking-filter-form" role="search">
	<input type="hidden" name="option" value="com_configbox" />
	<input type="hidden" name="controller" value="admintrackingevents" />
	<input type="hidden" name="te_apply" value="1" />
	<div class="cb-tracking-bar">
		<div class="cb-tracking-search">
			<label class="form-label mb-1" for="cb-tracking-filter-q"><?php echo hsc(KText::_('TRACKING_FILTER_SEARCH', 'Search'));?></label>
			<div class="input-group">
				<input type="search" class="form-control" id="cb-tracking-filter-q" name="te[q]" value="<?php echo hsc($f['q']);?>" placeholder="<?php echo hsc(KText::_('TRACKING_FILTER_SEARCH_HINT', 'Order, quote, product, event ID'));?>" />
				<button type="submit" class="btn btn-outline-secondary" aria-label="<?php echo hsc(KText::_('TRACKING_FILTER_SEARCH', 'Search'));?>"><i class="fa fa-search" aria-hidden="true"></i></button>
			</div>
		</div>
		<div class="cb-tracking-period">
			<label class="form-label mb-1" for="cb-tracking-filter-period"><?php echo hsc(KText::_('TRACKING_FILTER_PERIOD', 'Period'));?></label>
			<select class="form-select" id="cb-tracking-filter-period" name="te[period]">
				<?php foreach ($periods as $value => $text) { ?>
					<option value="<?php echo hsc((string) $value);?>"<?php echo ($f['period'] === (string) $value) ? ' selected' : '';?>><?php echo hsc($text);?></option>
				<?php } ?>
			</select>
		</div>
		<button type="button" class="btn btn-outline-secondary trigger-tracking-more" aria-expanded="false" aria-controls="cb-tracking-more"><i class="fa fa-filter" aria-hidden="true"></i> <?php echo hsc(KText::_('TRACKING_FILTER_MORE', 'More filters'));?> <i class="fa fa-chevron-down cb-tracking-chevron" aria-hidden="true"></i></button>
	</div>
	<div class="card cb-tracking-more" id="cb-tracking-more" hidden="hidden"><div class="card-body">
		<div class="cb-filter-grid cb-tracking-filter-grid">
			<?php
			$select('event', KText::_('TRACKING_LABEL_EVENT', 'Event'), KText::_('TRACKING_FILTER_ANY_EVENT', 'All events'));
			$select('product', KText::_('Product'), KText::_('TRACKING_FILTER_ANY_PRODUCT', 'All products'));
			$select('who', KText::_('TRACKING_LABEL_WHO', 'Who'), KText::_('TRACKING_FILTER_ANY_WHO', 'Everyone'));
			$select('group', KText::_('GOOGLE_SETUP_DIM_CUSTOMER_GROUP', 'Customer group'), KText::_('TRACKING_FILTER_ANY_GROUP', 'All groups'));
			$select('channel', KText::_('GOOGLE_SETUP_DIM_SALES_CHANNEL', 'Sold by'), KText::_('TRACKING_FILTER_ANY_CHANNEL', 'Partner or direct'));
			if ($this->serverSends) {
				$select('status', KText::_('TRACKING_COLUMN_SENT', 'Google'), KText::_('TRACKING_FILTER_ANY_STATUS', 'Any state'));
			}
			$input('from', KText::_('TRACKING_FILTER_FROM', 'From'), 'date');
			$input('to', KText::_('TRACKING_FILTER_TO', 'To'), 'date');
			?>
		</div>
		<button type="submit" class="btn btn-primary cb-tracking-filter-apply">
			<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
			<?php echo hsc(KText::_('TRACKING_FILTER_APPLY', 'Apply'));?>
		</button>
	</div></div>
</form>
