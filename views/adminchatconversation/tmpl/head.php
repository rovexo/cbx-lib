<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<header class="cbc-talk-head">
	<div class="cbc-talk-heading">
		<h1 class="cbc-talk-title"><?php echo hsc($this->heading);?></h1>
		<p class="cbc-muted"><?php echo hsc(implode(' · ', $this->subline));?></p>
	</div>
	<?php // To hand a conversation on: with every step, which a picture of the screen would not have ?>
	<a class="btn btn-outline-secondary cbc-button" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&task=export&id='.(int) $this->conversation->id, false));?>" data-cbc-export><span class="fa fa-download" aria-hidden="true"></span> <?php echo KText::_('CHAT_TALK_EXPORT', 'Save as a text file');?></a>
</header>
