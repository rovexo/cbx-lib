<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */
$elsewhere = (int) $this->empty['elsewhere'];
?>
<div class="cbc-nomatch">
	<strong class="cbc-empty-title"><?php echo hsc($this->empty['heading']);?></strong>
	<?php if ($elsewhere) { ?>
		<p class="cbc-muted"><?php echo hsc(($elsewhere === 1) ? KText::_('CHAT_JOURNAL_ELSEWHERE_ONE', 'There is 1 outside the chosen days.') : sprintf(KText::_('CHAT_JOURNAL_ELSEWHERE', 'There are %s outside the chosen days.'), $elsewhere));?></p>
	<?php } ?>
	<div class="cbc-nomatch-actions">
		<?php if ($elsewhere) { ?>
			<a class="btn btn-primary cbc-button" href="<?php echo hsc($this->empty['url']);?>" data-cbc-load><?php echo KText::_('CHAT_JOURNAL_SEARCH_EVER', 'Show them from any time');?></a>
		<?php } ?>
		<a class="btn btn-outline-secondary cbc-button cadv-filters-clear" href="<?php echo hsc(ConfigboxChatJournalHelper::getListUrl(array('source' => $this->source)));?>" data-cbc-load><?php echo KText::_('CHAT_JOURNAL_CLEAR', 'Clear the filters');?></a>
	</div>
</div>
