<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<?php if ($this->appCount > 0) { ?>
<section class="cb-assistant-page-card cb-assistant-page-apps">
	<h2><?php echo hsc(KText::_('ASSISTANT_PAGE_APPS', 'Your connected apps'));?></h2>
	<?php KenedoView::getView('ConfigboxViewAdminassistantapp')->prepareList(ConfigboxBackOfficeAccounts::getCurrentUserId())->renderView('list'); ?>
</section>
<?php } ?>
