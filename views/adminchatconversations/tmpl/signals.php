<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * "What happened": what a conversation can be picked by, with how many there are of each. Any of the ticked ones is enough.
 */
?>
<section class="cbc-signals" id="cbc-signals" aria-label="<?php echo hsc(KText::_('CHAT_JOURNAL_WHAT_HAPPENED', 'What happened'));?>" data-cbc-signals hidden>
	<div class="cbc-signals-groups">
		<?php foreach ($this->signalGroups as $group) { ?>
			<fieldset class="cbc-signals-group">
				<legend class="cbc-signals-title"><?php echo hsc($group['title']);?></legend>
				<?php foreach ($group['options'] as $option) { ?>
					<?php $isOff = ($option['count'] === 0 && !$option['checked']); ?>
					<label class="cbc-signal<?php echo $isOff ? ' cbc-signal--none' : '';?>">
						<input type="checkbox" class="form-check-input" name="filter_<?php echo hsc($option['key']);?>" value="1" data-cadv-autosubmit<?php echo $option['checked'] ? ' checked' : '';?><?php echo $isOff ? ' disabled' : '';?>>
						<span class="cbc-signal-label"><?php echo hsc($option['label']);?></span>
						<span class="cbc-muted"><?php echo (int) $option['count'];?></span>
					</label>
				<?php } ?>
			</fieldset>
		<?php } ?>
	</div>
	<div class="cbc-signals-foot">
		<span class="cbc-signals-hint"><?php echo KText::_('CHAT_JOURNAL_SIGNALS_HINT', 'Any of the ticked ones. The list follows as you tick.');?></span>
		<?php if ($this->signalsActive) { ?>
			<a class="btn btn-link cbc-button" href="<?php echo hsc($this->getListUrl(array_fill_keys(array_keys($this->getDefaultModel()->getJournalSignals()), '')));?>" data-cbc-load data-cbc-clear-signals><?php echo KText::_('CHAT_JOURNAL_SIGNALS_CLEAR', 'Clear');?></a>
		<?php } ?>
		<button type="button" class="btn btn-primary cbc-button" data-cbc-signals-done><?php echo KText::_('CHAT_JOURNAL_SIGNALS_DONE', 'Done');?></button>
	</div>
</section>
