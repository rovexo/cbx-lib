<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<nav class="cbc-crumbs" aria-label="<?php echo hsc(KText::_('CHAT_TALK_NAVIGATION', 'Between the conversations'));?>">
	<a class="btn btn-link cbc-button cbc-back cadv-close" href="<?php echo hsc($this->closeUrl);?>"><span class="fa fa-chevron-left" aria-hidden="true"></span> <?php echo $this->isAgentSession ? KText::_('CHAT_JOURNAL_TAB_AGENTS', 'Customers\' AI agents') : KText::_('CHAT_JOURNAL_TITLE', 'Conversations');?></a>
	<?php if ($this->position['number']) { ?>
		<span class="cbc-muted cbc-position"><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_OF', '%1$s of %2$s'), $this->position['number'], $this->position['total']));?></span>
		<?php foreach (array('previous' => array('fa-chevron-left', KText::_('CHAT_TALK_PREVIOUS', 'Previous conversation')), 'next' => array('fa-chevron-right', KText::_('CHAT_TALK_NEXT', 'Next conversation'))) as $way => $button) { ?>
			<?php if ($this->position[$way] !== '') { ?>
				<a class="btn btn-outline-secondary cbc-button cbc-button--icon" href="<?php echo hsc($this->position[$way]);?>" rel="<?php echo ($way === 'next') ? 'next' : 'prev';?>" title="<?php echo hsc($button[1]);?>" aria-label="<?php echo hsc($button[1]);?>"><span class="fa <?php echo $button[0];?>" aria-hidden="true"></span></a>
			<?php } else { ?>
				<button type="button" class="btn btn-outline-secondary cbc-button cbc-button--icon" disabled aria-label="<?php echo hsc($button[1]);?>"><span class="fa <?php echo $button[0];?>" aria-hidden="true"></span></button>
			<?php } ?>
		<?php } ?>
	<?php } ?>
</nav>
