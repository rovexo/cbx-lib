<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

$headings = $this->isAgents()
	? array(KText::_('CHAT_AGENTS_FOR', 'For which customer'), KText::_('CHAT_AGENTS_AGENT', 'AI agent'), KText::_('CHAT_AGENTS_ENDED', 'How it ended'), KText::_('CHAT_AGENTS_TIME', 'Time'))
	: array(KText::_('CHAT_JOURNAL_COLUMN_TALK', 'Conversation, by its first message'), KText::_('Product'), KText::_('CHAT_JOURNAL_COLUMN_REACHED', 'How far they got'), KText::_('CHAT_JOURNAL_COLUMN_WHEN', 'When'));
?>
<div class="cbc-list<?php echo $this->isAgents() ? ' cbc-list--agents' : '';?>">

	<div class="cbc-columns" aria-hidden="true">
		<?php foreach ($headings as $heading) { ?>
			<span><?php echo hsc($heading);?></span>
		<?php } ?>
		<span></span>
	</div>

	<?php foreach ($this->days as $day) { ?>
		<section class="cbc-day">
			<h2 class="cbc-day-title"><?php echo hsc($day['title']);?></h2>
			<ol class="cbc-rows">
				<?php foreach ($day['items'] as $item) { ?>
					<?php
					$this->rowItem = $item;
					$this->renderView($this->isAgents() ? 'agentrow' : 'row');
					?>
				<?php } ?>
			</ol>
		</section>
	<?php } ?>

	<div class="cbc-more">
		<?php if ($this->total > count($this->conversations) && $this->limit < ConfigboxChatJournalHelper::MOST) { ?>
			<a class="btn btn-outline-secondary cbc-button" href="<?php echo hsc($this->getListUrl(array(), $this->limit + ConfigboxChatJournalHelper::STEP));?>" data-cbc-load data-cbc-more><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_MORE', 'Show %s more'), min(ConfigboxChatJournalHelper::STEP, $this->total - count($this->conversations))));?></a>
		<?php } ?>
		<span class="cbc-muted"><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_SHOWN', '%1$s of %2$s shown'), count($this->conversations), (int) $this->total));?></span>
	</div>

</div>
