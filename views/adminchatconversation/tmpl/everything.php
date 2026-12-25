<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<details class="cbc-fold cbc-everything" data-cbc-everything>
	<summary><span class="fa fa-chevron-right cbc-chevron" aria-hidden="true"></span> <?php echo $this->isAgentSession ? KText::_('CHAT_SESSION_EVERYTHING', 'Every request, word for word') : KText::_('CHAT_TALK_EVERYTHING', 'Every step, word for word');?></summary>
	<div class="cbc-fold-body">
		<?php $this->renderView($this->isAgentSession ? 'agentwordforword' : 'wordforword');?>
	</div>
</details>
