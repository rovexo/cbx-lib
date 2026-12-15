<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// Only the button, for a page whose selections are table rows: the page folds the rows itself
// (ConfigboxSelectionList::collapsedClass() on the table, ::extraClass() on each folded row).
?>
<div <?php echo $this->getViewAttributes();?>>
	<?php $this->renderView('toggle_button');?>
</div>
