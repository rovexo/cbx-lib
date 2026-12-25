<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoView
 */
?>
<?php
// In a list embedded in a form (an intra-list), the filter on the parent record's key is fixed: it is
// what makes the list show this record's children. It stays in the markup - a refresh posts it back -
// but hidden (.cb-filter--fixed). The foreign key travels with every refresh (listingData), so the
// same filter is recognised on the first render and on each re-render after sorting or filtering.
$fixedFilterField = !empty($this->foreignKeyField) ? $this->foreignKeyField : KRequest::getKeyword('foreignKeyField', '');
$visibleFilterCount = 0;
$hasActiveFilter = false;
$filterIsFixed = array();
if (isset($this->filterInputs)) {
	foreach ($this->filterInputs as $key=>$filterInput) {
		$column = substr(strrchr('.'.$key, '.'), 1);
		$filterIsFixed[$key] = ($fixedFilterField !== '' && $column === $fixedFilterField);
		if (!$filterIsFixed[$key]) {
			$visibleFilterCount++;
			if (isset($this->filters[$key]) && KenedoViewHelper::isFilterValueInUse($this->filters[$key])) {
				$hasActiveFilter = true;
			}
		}
	}
}
?>
<?php
// A list's filters are folded away behind a toolbar Filters button, shown only when there is a filter to
// show (see KenedoViewHelper::addFilterToggle). A filter in use is never hidden. A list's own filter
// panel ($this->listFiltersHtml) folds behind the same button.
$hasOwnFilters = (isset($this->listFiltersHtml) && $this->listFiltersHtml !== '');
$ownFiltersInUse = ($hasOwnFilters && !empty($this->listFiltersInUse));
$hasFilterToggle = ($visibleFilterCount > 0 || $hasOwnFilters);
$taskButtonsHtml = (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks, 'list') : '';
if ($hasFilterToggle) {
	$taskButtonsHtml = KenedoViewHelper::addFilterToggle($taskButtonsHtml, ($hasActiveFilter || $ownFiltersInUse));
}

// A rule column shows its "show all rules" eye only if a row on this page has a rule.
$rulePropertiesWithoutRules = array();
foreach ($this->properties as $property) {
	if ($property->getType() == 'rule') {
		$anyRule = false;
		foreach ((array) $this->records as $record) {
			if (!empty($record->{$property->propertyName})) {
				$anyRule = true;
				break;
			}
		}
		if (!$anyRule) {
			$rulePropertiesWithoutRules[$property->propertyName] = true;
		}
	}
}
?>

<?php
$toolbarText = $this->getToolbarText();
$listToolbarTitle = $this->getListToolbarTitle();
?>
<div class="cb-toolbar">
    <?php if ($listToolbarTitle !== '') { ?>
        <h2 class="cb-title cb-title--list-heading"><?php echo hsc($listToolbarTitle);?></h2>
    <?php } elseif (!empty($this->pageTitle)) { ?>
        <h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1>
    <?php } ?>

    <?php if ($toolbarText !== '') { ?>
        <div class="cb-toolbar-text"><?php echo $toolbarText;?></div>
    <?php } ?>

    <?php echo $taskButtonsHtml; ?>

</div>

<?php if ($this->contentAfterTitle) { ?>
	<div class="cb-after-title"><?php echo $this->contentAfterTitle;?></div>
<?php } ?>

<?php if ($hasOwnFilters) { ?>
    <div class="cb-list-own-filters cb-filters--collapsible<?php echo $ownFiltersInUse ? ' cb-filters--active' : '';?>"><?php echo $this->listFiltersHtml;?></div>
<?php } ?>

<?php if (isset($this->filterInputs) && count($this->filterInputs)) { ?>
    <div class="cb-filters<?php echo ($visibleFilterCount == 0) ? ' cb-filters--all-fixed' : '';?><?php echo $hasFilterToggle ? ' cb-filters--collapsible' : '';?><?php echo $hasActiveFilter ? ' cb-filters--active' : '';?>">
        <?php foreach ($this->filterInputs as $key=>$filterInput) { ?>
            <div class="cb-filter input-group <?php echo hsc(str_replace('.', '_', $key));?><?php echo $filterIsFixed[$key] ? ' cb-filter--fixed' : '';?>"><?php echo $filterInput;?></div>
        <?php } ?>
    </div>
<?php } ?>

<div class="cb-messages">

	<div class="cb-messages-error alert alert-danger">
		<?php if (KenedoViewHelper::getMessages('error')) { ?>
			<ul>
				<?php foreach ( KenedoViewHelper::getMessages('error') as $message ) { ?>
					<li><?php echo $message; ?></li>
				<?php } ?>
			</ul>
		<?php } ?>
	</div>

	<div class="cb-messages-notice alert alert-success">
		<?php if (KenedoViewHelper::getMessages('notice')) { ?>
			<ul>
				<?php foreach ( KenedoViewHelper::getMessages('notice') as $message ) { ?>
					<li><?php echo $message; ?></li>
				<?php } ?>
			</ul>
		<?php } ?>
	</div>

</div>

<?php
// A listing with many columns is wider than the admin's content column on a laptop. Without this
// box the table simply overflowed and the right-hand columns were cut off with no way to reach
// them. Only the TABLE scrolls - .cb-list also holds the filter row, and a scroll container there
// would clip the filter dropdowns as they open.
?>
<?php
// Without records a view may put its own empty state in place of the table (KenedoView::hideListTableWhenEmpty())
$listIsFiltered = ($hasActiveFilter || $this->listFilterResetUrl !== '');
$listTableHidden = (!$this->records && $this->hideListTableWhenEmpty($listIsFiltered));
?>
<div class="cb-list-table-scroll"<?php echo $listTableHidden ? ' hidden' : '';?>>

<table class="table cb-list-table <?php echo (KenedoViewHelper::canSortItems($this->records, $this->properties, $this->orderingInfo)) ? 'cb-list--sortable' : 'cb-list--static';?>">

	<?php
	// Columns a narrow list can do without: 'listHideBelow' => 'sm'|'md'|'lg'|'xl' hides the column
	// while the LIST is narrower than that breakpoint (a container query on .cb-list-table-scroll in
	// admin.css). The list's own width, not the window's, because an embedded list in a form column
	// is narrow on a desktop too.
	$hideClasses = array();
	foreach ($this->properties as $property) {
		$hideBelow = $property->getPropertyDefinition('listHideBelow');
		$hideClasses[$property->propertyName] = in_array($hideBelow, array('sm', 'md', 'lg', 'xl'), true) ? ' cb-list-hide-below-'.$hideBelow : '';
	}
	?>

	<thead>
		<tr>
			<?php foreach ($this->properties as $property) { ?>
				<th class="cb-cell-<?php echo hsc($property->propertyName).$hideClasses[$property->propertyName].(isset($rulePropertiesWithoutRules[$property->propertyName]) ? ' cb-list-rules-none' : '');?>"<?php echo ($property->getPropertyDefinition('listCellWidth')) ? ' style="width:'.hsc($property->getPropertyDefinition('listCellWidth')).'"' : '';?>>
					<?php echo $property->getHeaderCellContentInListingTable($this->orderingInfo);?>
				</th>
			<?php } ?>
		</tr>
	</thead>

	<tbody>
		<?php
		// This takes care of sortable list items. Groups are records that have the same parent id, they are wrapped in <tbody> tags, sorting is limited within these.
		$groupKey = KenedoViewHelper::getGroupingKey($this->properties);
		$lastGroupId = NULL;
		?>

		<?php foreach ($this->records as $record) { ?>

			<?php if ($groupKey && $record->$groupKey != $lastGroupId && $lastGroupId !== NULL) { ?>
				</tbody>
				<tbody>
			<?php } ?>

			<tr class="cb-list-row" data-item-id="<?php echo intval($record->id);?>">
				<?php foreach ($this->properties as $property) { ?>
					<td class="cb-cell-<?php echo hsc($property->propertyName).$hideClasses[$property->propertyName];?>"><?php echo $property->getCellContentInListingTable($record);?></td>
				<?php } ?>
			</tr>

			<?php
			if ($groupKey) {
				$lastGroupId = $record->$groupKey;
			}
			?>

		<?php } ?>
	</tbody>

</table>

</div>

<?php
if (!$this->records) {
	echo $this->getListEmptyHtml($listIsFiltered, $this->listFilterResetUrl);
}
// A line under the table, above the pagination (KenedoView::getListFooterHtml(), part 'listfooter')
echo $this->getListFooterHtml();
?>

<?php if (trim($this->pagination)) { ?>
	<div class="cb-pagination"><?php echo $this->pagination;?></div>
<?php } ?>

<div class="cb-hidden-fields">

	<?php foreach ($this->listingData as $key=>$data) { ?>
		<div class="cb-list-data cb-list-data-<?php echo $key;?>" data-key="<?php echo $key;?>" data-value="<?php echo $data;?>"></div>
	<?php } ?>
	<!-- uncoded return url: "<?php echo KLink::base64UrlDecode($this->listingData['return']);?>" -->
	<!-- uncoded add-link url: "<?php echo KLink::base64UrlDecode($this->listingData['add-link']);?>" -->

</div>
