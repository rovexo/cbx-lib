<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<section class="cbc-box">
	<h2 class="cbc-box-title"><?php echo KText::_('CHAT_AGENTS_ENDED', 'How it ended');?></h2>
	<strong class="<?php echo ($this->outcome['kind'] !== '') ? 'cbc-flag cbc-flag--'.hsc($this->outcome['kind']) : '';?>"><?php echo hsc($this->outcome['label']);?></strong>
	<?php foreach ($this->documents as $document) { ?>
		<?php if ($document['url'] !== '') { ?><a href="<?php echo hsc($document['url']);?>" target="_blank" rel="noopener" data-cbc-document="<?php echo hsc($document['type']);?>"><?php echo hsc($document['label']);?><span class="visually-hidden"> <?php echo KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)');?></span></a><?php } ?>
	<?php } ?>
</section>
