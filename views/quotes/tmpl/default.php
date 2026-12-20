<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuotes */

// Only on the full listing - a filtered or paged reload of the list replaces the list, not this.
if ($this->urlSettings) {
	$this->renderView('settings');
}

// The list's filter panel (part `filters`) is in the list, behind its Filters button: see
// ConfigboxViewQuotes::prepareTemplateVarsList(), $this->listFiltersHtml.

require(KPATH_LISTING_TMPL);
