<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */
?>
<div class="cbc-chips">
	<strong class="cbc-chips-count" role="status"><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_OF', '%1$s of %2$s'), (int) $this->total, (int) $this->totalUnfiltered));?></strong>
	<?php foreach ($this->chips as $chip) { ?>
		<span class="cbc-chip"><?php echo hsc($chip['label']);?>
			<a class="cbc-chip-remove" href="<?php echo hsc($chip['url']);?>" data-cbc-load aria-label="<?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_CHIP_REMOVE', 'Remove: %s'), $chip['label']));?>"><span class="fa fa-times" aria-hidden="true"></span></a>
		</span>
	<?php } ?>
	<a class="btn btn-link cbc-button" href="<?php echo hsc(ConfigboxChatJournalHelper::getListUrl(array_intersect_key($this->filters, array_flip(array('source', 'period', 'product_id', 'customer_id')))));?>" data-cbc-load data-cbc-show-all><?php echo KText::_('CHAT_JOURNAL_SHOW_ALL', 'Show all');?></a>
</div>
