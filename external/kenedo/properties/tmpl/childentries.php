<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyChildentries
 */
// An INVISIBLE embedded list renders nothing at all. The field wrapper is CSS-hidden either way
// (invisible-field), but rendering the child listing into it would put a SECOND copy of the
// list's element ids into the document — and id-based lookups then answer with whichever
// instance happens to come first in form order. A list nobody can see or use earns no DOM.
// (The shape exists: a walk-safety duplicate like the customization set's qta_answers_walkcheck
// is declared invisible precisely because only the copy/delete/export walks are meant to see it.)
if ($this->isVisible() == false) {
	return;
}

// If the model is a parent, and the record isn't stored yet, don't show any child records.
if ($this->getPropertyDefinition('parentKeyField') && empty($this->data->{$this->getPropertyDefinition('parentKeyField')})) {
	echo KText::sprintf('Save the record to add %s.', $this->getPropertyDefinition('label', ''));
}
else {

	// Get the view
	$class = $this->getPropertyDefinition('viewClass');
	$path = $this->getPropertyDefinition('viewPath', NULL);
	$view = KenedoView::getView($class, $path);

	// Hint the view that it's a listing
	$view->listing = true;

	// Each embedded list keeps its OWN remembered state (user filters, pagination, sorting).
	// The stock key is the child view's name — which two intra-lists of the same child model
	// on one form would share, so sorting one would re-sort the other on its next render. The
	// embedding property's name makes the slot per-embedding.
	// (A namespaced view class says its short name itself; an old name loses its prefix, as it always did.)
	$view->listInstanceKey = ((strpos($class, '\\') !== false) ? \Rovexo\CbxCore\Framework\Mvc\ClassNames::slugOf($class, 'View') : strtolower(str_replace('ConfigboxView', '', $class))).'-'.$this->propertyName;

	// Add any view filters to listing URL and view - so that we show the right set of records
	foreach ($this->getPropertyDefinition('viewFilters', array()) as $viewFilter ) {

		// This is the name of the filter
		$filterName = $viewFilter['filterName'];

		// Get the value to filter for from the record's data
		$filterValue = $this->data->{$viewFilter['filterValueKey']};

		// Set the filter in the child entry view
		$view->filters[$filterName] = $filterValue;

	}

	// Set these infos for filtering - they will be used for pre-filling the parent id field in add-forms
	if ($this->getPropertyDefinition('foreignKeyField')) {
		$view->foreignKeyField = $this->getPropertyDefinition('foreignKeyField');
		$view->foreignKeyPresetValue = $this->data->{$this->getPropertyDefinition('parentKeyField')};
	}

	// The embedding travels with the list, so it can read this field's settings (tooltipAsText) on
	// the first render and on every refresh.
	// The model by its class under the namespace (the component's class, also where a store's class stands in):
	// the name goes into the page and comes back with a refresh. The view reads the old name as well.
	$view->ownerModel = \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($this->model);
	$view->ownerProperty = $this->propertyName;

	$view->prepareTemplateVars();
	?>
	<div class="intra-list">
		<?php $view->renderView(); ?>
	</div>
	<?php 
}
?>