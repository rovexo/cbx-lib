<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order's record form below the summary. The summary above already shows what was placed, so the form's fields
 * are folded under "Edit the order" (KenedoView::$fieldsFoldLabel, configbox/disclosure); its title, buttons and
 * messages stay in view. The fields open by themselves when one is invalid or a save was refused. A store that wants
 * them open overrides this part and leaves fieldsFoldLabel empty.
 *
 * Uses $this->order (no summary - a new record - no fold) and the record form (KPATH_DETAILS_TMPL).
 *
 * @var $this ConfigboxViewSalesOrder
 */
if ($this->order) {
	$this->fieldsFoldLabel = KText::_('ORDER_EDIT_FOLD', 'Edit the order');
}
require(KPATH_DETAILS_TMPL);
