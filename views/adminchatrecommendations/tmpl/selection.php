<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * What can be done with ticked recommendations (getSelectionActions()). It lies over what the strip says
 * otherwise, in the same box - so ticking one moves nothing. The script shows it as soon as one is ticked.
 */
if (!$this->selectionActions) {
	return;
}
?>
<div class="cbr-selection" role="region" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_SELECTION_LABEL', 'Selected'));?>" data-cbr-selection data-text-one="<?php echo hsc(KText::_('RECOMMENDATIONS_SELECTED_ONE', '1 selected'));?>" data-text-many="<?php echo hsc(KText::_('RECOMMENDATIONS_SELECTED_MANY', '%s selected'));?>">
	<div class="cbr-selection-info">
		<strong class="cbr-selection-count" data-cbr-selection-count aria-live="polite"></strong>
		<button type="button" class="btn btn-link cbr-button" data-cbr-selection-all><?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_SELECT_ALL', 'Select all %s'), count($this->selectableIds)));?></button>
		<button type="button" class="btn btn-link cbr-button" data-cbr-selection-clear><?php echo KText::_('RECOMMENDATIONS_SELECTION_CLEAR', 'Clear');?></button>
	</div>
	<?php foreach ($this->selectionActions as $key => $action) { ?>
		<button type="button" class="btn cbr-button <?php echo hsc($action['class']);?>" data-cbr-selection-action="<?php echo hsc($key);?>"<?php if (isset($action['prompt'])) { ?> data-cbr-selection-assistant data-cbr-prompt="<?php echo hsc($action['prompt']);?>" data-cb-assistant-prompt=""<?php } else { ?> data-cbr-dialog="#cbr-selected-<?php echo hsc($key);?>"<?php } ?>><?php if ($action['icon'] !== '') { ?><span class="fa <?php echo hsc($action['icon']);?>" aria-hidden="true"></span> <?php } ?><?php echo hsc($action['label']);?></button>
	<?php } ?>
</div>
