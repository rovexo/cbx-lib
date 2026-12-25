<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<section class="cbc-box">
	<h2 class="cbc-box-title"><?php echo KText::_('CHAT_TALK_WHO', 'Who');?></h2>
	<?php if ($this->isAgentSession) { ?>
		<span><?php echo hsc($this->who['name']);?></span>
		<span class="cbc-muted"><?php echo hsc($this->who['startedOn']);?></span>
		<?php if ($this->who['url'] !== '') { ?><a href="<?php echo hsc($this->who['url']);?>"><?php echo KText::_('CHAT_SESSION_CUSTOMER', 'Open the customer');?></a><?php } ?>
		<a href="<?php echo hsc($this->activityUrl);?>"><?php echo KText::_('AGENTJOURNAL_OPEN_ACTIVITY', 'Everything this assistant did that day');?></a>
	<?php } else { ?>
		<?php if ($this->who['url'] !== '') { ?>
			<a href="<?php echo hsc($this->who['url']);?>"><?php echo hsc($this->who['name']);?></a>
		<?php } else { ?>
			<span><?php echo hsc($this->who['name']);?></span>
		<?php } ?>
		<?php if ($this->who['startedOn'] !== '') { ?>
			<a class="cbc-muted" href="<?php echo hsc($this->who['startedOn']);?>" target="_blank" rel="noopener"><?php echo KText::_('CHAT_TALK_STARTED_ON', 'The page it started on');?></a>
		<?php } ?>
	<?php } ?>
</section>
