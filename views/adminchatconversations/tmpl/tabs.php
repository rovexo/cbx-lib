<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */
?>
<nav class="cbc-tabs" aria-label="<?php echo hsc(KText::_('CHAT_JOURNAL_TABS', 'Whose conversations'));?>">
	<?php foreach ($this->tabs as $tab) { ?>
		<a class="cbc-tab<?php echo $tab['active'] ? ' cbc-tab--active' : '';?>" href="<?php echo hsc($tab['url']);?>" data-cb-source="<?php echo hsc($tab['key']);?>"<?php echo $tab['active'] ? ' aria-current="page"' : '';?>><?php echo hsc($tab['label']);?> <span class="cbc-tab-count"><?php echo (int) $tab['count'];?></span></a>
	<?php } ?>
</nav>
