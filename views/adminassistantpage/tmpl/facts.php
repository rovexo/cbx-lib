<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<?php if ($this->page['facts']) { ?>
<section class="cb-assistant-page-card cb-assistant-page-facts">
	<h2><?php echo hsc(KText::_('ASSISTANT_PAGE_FACTS', 'Good to know'));?></h2>
	<ul>
		<?php foreach ($this->page['facts'] as $fact) { ?>
		<li>
			<?php echo ConfigboxViewAdminassistant::getIcon($fact['icon']);?>
			<div>
				<strong><?php echo hsc($fact['title']);?></strong>
				<p class="cb-assistant-page-note"><?php echo hsc($fact['text']);?></p>
			</div>
		</li>
		<?php } ?>
	</ul>
</section>
<?php } ?>
