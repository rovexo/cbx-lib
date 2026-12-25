<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What can be done with the thing pointed at. It stands right under it.
 *
 * @var $this ConfigboxViewAdminbuilder
 */
if (!$this->entity) {
	return;
}
?>
<div class="cb-builder-toolbar" role="toolbar" data-entity="<?php echo hsc($this->entity);?>" data-id="<?php echo (int) $this->recordId;?>"
	data-label="<?php echo hsc($this->getEntityLabel().': '.$this->recordTitle);?>"
	aria-label="<?php echo hsc($this->getEntityLabel().': '.$this->recordTitle);?>">
	<button type="button" class="cb-btn cb-btn-primary cb-builder-ask"><?php echo hsc(KText::_('BUILDER_ASK', 'Ask the assistant'));?></button>
	<?php if ($this->editUrl) { ?>
		<a class="cb-btn cb-btn-outline cb-builder-edit" href="<?php echo hsc($this->editUrl);?>" target="_blank" rel="noopener" title="<?php echo hsc(KText::_('BUILDER_EDIT_HINT', 'Opens the back office in a new tab'));?>"><?php echo hsc(KText::_('Edit'));?></a>
	<?php } ?>
	<?php if ($this->isMovable) { ?>
		<button type="button" class="cb-btn cb-btn-outline cb-builder-move"><?php echo hsc(KText::_('BUILDER_MOVE_UP', 'Move up'));?></button>
		<button type="button" class="cb-btn cb-btn-outline cb-builder-delete" data-text="<?php echo hsc($this->getDeletionText());?>"><?php echo hsc(KText::_('Delete'));?></button>
	<?php } ?>
</div>
