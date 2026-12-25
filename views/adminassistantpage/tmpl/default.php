<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Hooks: .cb-assistant-page[data-page][data-app-count], .cb-assistant-page-check-again, .cb-assistant-page-open-panel,
 * .cb-assistant-page-show-connect, .cb-assistant-app-copy-button (copies the <code> beside it, or its data-copy).
 *
 * @var ConfigboxViewAdminassistantpage $this
 */
?>
<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-assistant-page" data-page="<?php echo hsc($this->pageId);?>" data-app-count="<?php echo (int) $this->appCount;?>" data-label-copied="<?php echo hsc(KText::_('SETUP_ASSISTANT_COPIED', 'Copied'));?>">

		<header class="cb-assistant-page-header">
			<h1><?php echo hsc($this->page['title']);?></h1>
			<p><?php echo hsc($this->page['lead']);?></p>
		</header>

		<?php foreach ($this->page['sections'] as $section) { $this->renderView($section); } ?>

	</div>
</div>
