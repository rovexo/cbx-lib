<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The filter panel of the staff activity list, folded behind the list's Filters button like any list's filters
 * (KenedoView::$listFiltersHtml, set in ConfigboxViewAdminstaffaudit::prepareTemplateVarsList()). Every field is
 * sa[name], a name ConfigboxModelStaffaudit::cleanListFilters() knows; Apply sends sa_apply=1, Clear filters the
 * address with sa_reset=1. "Who" is a searchable picker (configbox/staffAuditList, data-always-search).
 * Override alone: templates/adminstaffaudit/filters.php.
 *
 * Uses $this->auditFilters, filterChoices, urlList, urlReset.
 *
 * @var $this ConfigboxViewAdminstaffaudit
 */
$f = $this->auditFilters;
$choices = $this->filterChoices;
$select = function($name, $label, array $options, $anyLabel, $attributes = '') use ($f) { ?>
	<div class="cb-staff-audit-filter cb-staff-audit-filter-<?php echo hsc($name);?>">
		<label class="form-label mb-1" for="cb-staff-audit-filter-<?php echo hsc($name);?>"><?php echo hsc($label);?></label>
		<select class="form-select" id="cb-staff-audit-filter-<?php echo hsc($name);?>" name="sa[<?php echo hsc($name);?>]" data-cb-staff-audit-filter="<?php echo hsc($name);?>"<?php echo $attributes;?>>
			<option value=""><?php echo hsc($anyLabel);?></option>
			<?php foreach ($options as $value => $text) { ?>
				<option value="<?php echo hsc((string) $value);?>"<?php echo ((string) $f[$name] === (string) $value && (string) $value !== '') ? ' selected' : '';?>><?php echo hsc($text);?></option>
			<?php } ?>
		</select>
	</div>
<?php };
$input = function($name, $label, $type, $attributes = '') use ($f) { ?>
	<div class="cb-staff-audit-filter cb-staff-audit-filter-<?php echo hsc($name);?>">
		<label class="form-label mb-1" for="cb-staff-audit-filter-<?php echo hsc($name);?>"><?php echo hsc($label);?></label>
		<input type="<?php echo hsc($type);?>" class="form-control" id="cb-staff-audit-filter-<?php echo hsc($name);?>" name="sa[<?php echo hsc($name);?>]" value="<?php echo hsc((string) $f[$name]);?>" data-cb-staff-audit-filter="<?php echo hsc($name);?>"<?php echo $attributes;?> />
	</div>
<?php };
?>
<div class="card mb-3 cb-staff-audit-filters" data-text-search="<?php echo hsc(KText::_('STAFF_AUDIT_FILTER_SEARCH_STAFF', 'Search staff…'));?>">
	<form method="get" action="<?php echo hsc($this->urlList);?>" class="card-body cb-staff-audit-filter-form">
		<input type="hidden" name="option" value="com_configbox" />
		<input type="hidden" name="controller" value="adminstaffaudit" />
		<input type="hidden" name="sa_apply" value="1" />
		<div class="cb-filter-grid cb-staff-audit-filter-grid">
			<?php
			$select('who', KText::_('STAFF_AUDIT_LABEL_WHO', 'Who'), $choices['who'], KText::_('STAFF_AUDIT_FILTER_ANY_WHO', 'Everyone'), ' data-always-search="1"');
			$select('action', KText::_('STAFF_AUDIT_LABEL_ACTION', 'What'), $choices['action'], KText::_('STAFF_AUDIT_FILTER_ANY_ACTION', 'Everything'));
			$select('subject', KText::_('STAFF_AUDIT_LABEL_SUBJECT', 'Record'), $choices['subject'], KText::_('STAFF_AUDIT_FILTER_ANY_SUBJECT', 'All records'));
			$input('subject_id', KText::_('STAFF_AUDIT_LABEL_SUBJECT_ID', 'Record ID'), 'text', ' inputmode="numeric" pattern="[0-9]*"');
			$input('from', KText::_('STAFF_AUDIT_FILTER_FROM', 'From'), 'date');
			$input('to', KText::_('STAFF_AUDIT_FILTER_TO', 'To'), 'date');
			?>
		</div>
		<div class="d-flex flex-wrap gap-2 cb-filter-buttons">
			<button type="submit" class="btn btn-primary cb-staff-audit-filter-apply">
				<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
				<?php echo hsc(KText::_('STAFF_AUDIT_FILTER_APPLY', 'Apply'));?>
			</button>
			<a class="btn btn-outline-secondary cb-staff-audit-filter-clear" href="<?php echo hsc($this->urlReset);?>"><?php echo hsc(KText::_('STAFF_AUDIT_FILTER_CLEAR', 'Clear filters'));?></a>
		</div>
	</form>
</div>
