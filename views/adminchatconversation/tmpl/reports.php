<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */

/*
 * What an agent told the store of its own accord.
 */
?>
<section class="cbc-learned">
	<h2 class="cbc-learned-title"><?php echo KText::_('CHAT_SESSION_TOLD', 'What the agent told you');?></h2>
	<?php foreach ($this->reports as $report) { ?>
		<p><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $report->words));?></p>
		<?php if ($report->about !== '') { ?>
			<p class="cbc-muted"><?php echo hsc(sprintf(KText::_('CHAT_SESSION_TRYING', 'It was trying to: %s'), $report->about));?></p>
		<?php } ?>
	<?php } ?>
</section>
