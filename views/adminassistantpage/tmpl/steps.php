<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<section class="cb-assistant-page-card cb-assistant-page-steps">
	<div>
		<h2><?php echo hsc($this->page['steps']['title']);?></h2>
		<?php if ($this->page['steps']['lead'] !== '') { ?><p class="cb-assistant-page-note"><?php echo hsc($this->page['steps']['lead']);?></p><?php } ?>
	</div>
	<ol class="cb-assistant-app-guide">
		<?php foreach ($this->page['steps']['items'] as $step) { ?>
		<li>
			<strong><?php echo hsc($step['title']);?></strong>
			<p><?php echo hsc($step['text']);?></p>
			<?php if (!empty($step['example'])) { ?>
			<div class="cb-assistant-app-copy">
				<code><?php echo hsc($step['example']);?></code>
				<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
			</div>
			<?php } ?>
			<?php if (!empty($step['links'])) { ?><div class="cb-assistant-page-links"><?php echo $this->getLinksHtml($step['links']);?></div><?php } ?>
		</li>
		<?php } ?>
	</ol>
</section>
