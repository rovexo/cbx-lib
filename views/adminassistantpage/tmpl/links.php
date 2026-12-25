<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<?php foreach ($this->links as $link) { $class = 'btn btn-sm '.(!empty($link['isPrimary']) ? 'btn-primary' : 'btn-outline-secondary').(!empty($link['hook']) ? ' '.$link['hook'] : ''); ?>
	<?php if ($link['url'] === '') { ?>
		<button type="button" class="<?php echo hsc($class);?>"><?php echo hsc($link['label']);?></button>
	<?php } else { ?>
		<a class="<?php echo hsc($class);?>" href="<?php echo hsc($link['url']);?>"<?php echo !empty($link['isNewTab']) ? ' target="_blank" rel="noopener"' : '';?>><?php echo hsc($link['label']);?></a>
	<?php } ?>
<?php } ?>
