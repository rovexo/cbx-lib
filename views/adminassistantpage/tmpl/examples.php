<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<?php if ($this->page['examples']) { ?>
<section class="cb-assistant-page-card cb-assistant-page-examples">
	<div>
		<h2><?php echo hsc(KText::_('ASSISTANT_PAGE_EXAMPLES', 'What you can say'));?></h2>
		<p class="cb-assistant-page-note"><?php echo hsc(KText::_('ASSISTANT_PAGE_EXAMPLES_TEXT', 'The same in Claude and in the chat panel.'));?></p>
	</div>
	<ul>
		<?php foreach ($this->page['examples'] as $example) { ?>
		<li>
			<span>“<?php echo hsc($example);?>”</span>
			<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button" data-copy="<?php echo hsc($example);?>"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
		</li>
		<?php } ?>
	</ul>
</section>
<?php } ?>
