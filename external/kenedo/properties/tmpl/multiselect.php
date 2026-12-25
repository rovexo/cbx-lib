<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyMultiselect
 */

$options = $this->getSelectableValues();
$keyBase = $this->getPropertyDefinition('keyOwn');
$selectedValues = $this->getAssignments($this->data->{$keyBase});

// Long checkbox lists (countries: ~245 rows, ~2000px) get a PANEL: a count summary that is also
// the expand/collapse control, a filter box, and the list itself collapsed by default and laid out
// in columns. Short lists (a handful of customer groups) stay the plain list they always were.
$asCheckboxes = (bool) $this->getPropertyDefinition('asCheckboxes');
$isBigList = $asCheckboxes && count($options) > 12;

// Nothing ticked posts nothing; the marker makes that "none" rather than "unchanged" (KenedoProperty::getRequestMarkerName()).
?>
<input type="hidden" name="<?php echo hsc($this->getRequestMarkerName());?>" value="1" />
<?php

if ($isBigList) {
	// Count only selections that still exist as options - an assignment pointing at a deleted
	// record must not inflate the summary.
	$selectedCount = count(array_intersect((array) $selectedValues, array_keys($options)));
	$countText = KText::sprintf('MULTISELECT_COUNT_SELECTED', $selectedCount, count($options));
	?>
	<div class="cbx-multiselect-panel" data-count-format="<?php echo hsc(KText::_('MULTISELECT_COUNT_SELECTED'));?>">
		<div class="cbx-multiselect-header">
			<button type="button" class="btn btn-sm btn-outline-secondary cbx-multiselect-expand" aria-expanded="false">
				<span class="cbx-multiselect-count<?php echo ($selectedCount === 0) ? ' text-warning' : '';?>"><?php echo hsc($countText);?></span>
				<span class="cbx-multiselect-chevron" aria-hidden="true"></span>
			</button>
			<span class="cb-multiselect-toggles">
				<a class="trigger-select-all-multi"><?php echo KText::_('Select All');?></a>
				<a class="trigger-deselect-all-multi"><?php echo KText::_('Deselect All');?></a>
			</span>
			<input type="search" class="form-control form-control-sm cbx-multiselect-search"
			       placeholder="<?php echo hsc(KText::_('MULTISELECT_FILTER_PLACEHOLDER'));?>">
		</div>
		<div class="cbx-multiselect-body">
			<?php echo KenedoHtml::getCheckboxField($this->propertyName, $options, $selectedValues, NULL, true, '');?>
		</div>
	</div>
	<?php
	return;
}

// Output either checkboxes or a select with multi selection
if ($asCheckboxes) {
	echo KenedoHtml::getCheckboxField($this->propertyName, $options, $selectedValues, NULL, true, '');
}
else {
	echo KenedoHtml::getSelectField($this->propertyName, $options, $selectedValues, NULL, true, 'cb-multiselect-extended form-select');
}
?>

<span class="cb-multiselect-toggles">
	<a class="trigger-select-all-multi"><?php echo KText::_('Select All');?></a>
	<a class="trigger-deselect-all-multi"><?php echo KText::_('Deselect All');?></a>
</span>