<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminassistantpage $this */
?>
<?php if ($this->mayConnect) { ?>
<section class="cb-assistant-page-card cb-assistant-page-connect" tabindex="-1">
	<div>
		<h2><?php echo hsc(KText::_('ASSISTANT_PAGE_CONNECT', 'Connect your own Claude app'));?></h2>
		<p class="cb-assistant-page-note"><?php echo hsc(($this->appCount > 0)
			? KText::_('ASSISTANT_PAGE_CONNECT_DONE', 'You have connected an app already. It works in the back office and in the product builder. These steps are for another app or computer.')
			: KText::_('ASSISTANT_PAGE_CONNECT_TEXT', 'You do this once, and it works in the back office and in the product builder. The app gets the rights of your account and nothing more.'));?></p>
	</div>
	<?php $this->guideId = 'page'; $this->renderView('guide'); ?>
	<p class="cb-assistant-app-waiting" role="status"><span class="cb-assistant-page-spinner" aria-hidden="true"></span> <?php echo hsc(KText::_('ASSISTANT_PAGE_WAITING', 'Waiting for your app. It shows here as soon as it is connected.'));?></p>
</section>
<?php } ?>
