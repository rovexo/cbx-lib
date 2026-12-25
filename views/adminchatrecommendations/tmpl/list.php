<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The recommendations in their groups (part `group` each), or why there are none.
 */
$isDefault = !$this->chips && $this->filters['status'] === 'active' && $this->filters['assignee'] === '' && !$this->filters['overdue'];
?>
<div class="cbr-list" data-cbr-list data-cbr-count="<?php echo count($this->items);?>">

	<?php foreach ($this->groups as $group) {
		$this->group = $group;
		$this->renderView('group');
	} ?>

	<?php if (!$this->items) { ?>
		<div class="cbr-empty" data-cbr-empty>
			<?php if ($this->section === 'vendor' && !$this->chips) { ?>
				<p class="cbr-empty-title"><?php echo ($this->filters['vendor'] === ConfigboxRecommendationWorkflow::VENDOR_PENDING) ? KText::_('RECOMMENDATIONS_EMPTY_VENDOR', 'Nothing waits to be sent') : KText::_('RECOMMENDATIONS_EMPTY_VENDOR_STATE', 'Nothing here yet');?></p>
				<p><?php echo KText::_('RECOMMENDATIONS_EMPTY_VENDOR_TEXT', 'Wishes for CBX itself appear here when a visitor asks for something it cannot do.');?></p>
			<?php } elseif (!$isDefault || $this->section === 'vendor') { ?>
				<p class="cbr-empty-title"><?php echo KText::_('RECOMMENDATIONS_EMPTY_NO_MATCH', 'Nothing matches these filters');?></p>
				<p><?php echo KText::_('RECOMMENDATIONS_EMPTY_NO_MATCH_TEXT', 'Take one away, or show everything that needs action.');?></p>
				<a class="btn btn-outline-secondary cbr-button" href="<?php echo hsc($this->getScreenUrl(array('section' => ($this->section === 'todo') ? '' : $this->section), ''));?>"><?php echo KText::_('RECOMMENDATIONS_EMPTY_RESET', 'Reset the filters');?></a>
			<?php } elseif ($this->hasAny()) { ?>
				<p class="cbr-empty-title"><?php echo KText::_('RECOMMENDATIONS_EMPTY_DONE', 'Nothing needs action right now');?></p>
				<p><?php echo KText::_('RECOMMENDATIONS_EMPTY_DONE_TEXT', 'New recommendations appear here after the next analysis.');?></p>
			<?php } else { ?>
				<p class="cbr-empty-title"><?php echo KText::_('RECOMMENDATIONS_EMPTY_FIRST', 'No recommendations yet');?></p>
				<p><?php echo KText::_('RECOMMENDATIONS_EMPTY_FIRST_TEXT', 'They come from the conversations visitors have with the assistant. You can also add one yourself.');?></p>
				<?php if ($this->mayCreate) { ?>
					<button type="button" class="btn btn-outline-secondary cbr-button" data-cbr-create-open data-cbr-dialog="#cbr-create"><?php echo KText::_('RECOMMENDATIONS_CREATE', 'Add a recommendation');?></button>
				<?php } ?>
			<?php } ?>
		</div>
	<?php } ?>

</div>
