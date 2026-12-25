<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<div class="cb-assistant-page-ways">
	<?php foreach ($this->page['ways'] as $way) { ?>
	<section class="cb-assistant-page-card cb-assistant-page-way"<?php echo !empty($way['isOwnApp']) ? ' data-own-app' : '';?>>
		<div class="cb-assistant-page-way-head">
			<span class="cb-assistant-app-icon<?php echo !empty($way['isOwnApp']) ? '' : ' cb-assistant-app-icon-plain';?>"><?php echo ConfigboxViewAdminassistant::getIcon($way['icon']);?></span>
			<h2><?php echo hsc($way['title']);?></h2>
		</div>
		<p><?php echo hsc($way['text']);?></p>
		<p class="cb-assistant-page-note"><?php echo hsc($way['note']);?></p>
		<div class="cb-assistant-page-links"><?php echo $this->getLinksHtml($way['links']);?></div>
	</section>
	<?php } ?>
</div>
