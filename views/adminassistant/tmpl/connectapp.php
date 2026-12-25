<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The window that connects the administrator's own Claude app. It waits for the app and closes by itself. The ways to
 * connect are the part guide of the pages under "AI Assistant" (views/adminassistantpage).
 *
 * Hooks: dialog.cb-assistant-connect-app, .cb-assistant-connect-app-close, .cb-assistant-connect-app-more.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<dialog class="cb-assistant-preview cb-assistant-connect-app" aria-labelledby="cb-assistant-connect-app-title">

	<div class="cb-assistant-preview-head">
		<span class="cb-assistant-app-icon"><?php echo ConfigboxViewAdminassistant::getIcon('terminal');?></span>
		<div class="cb-assistant-connect-app-heading">
			<h2 class="cb-assistant-preview-title" id="cb-assistant-connect-app-title"><?php echo hsc(KText::_('ASSISTANT_APP_CONNECT_TITLE', 'Connect your Claude app'));?></h2>
			<p class="cb-assistant-app-note"><?php echo hsc(KText::_('ASSISTANT_APP_CONNECT_ONCE', 'Once per computer. It works with your rights and nothing more.'));?></p>
		</div>
		<button type="button" class="cb-assistant-icon-button cb-assistant-connect-app-close" title="<?php echo hsc(KText::_('Close'));?>" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo ConfigboxViewAdminassistant::getIcon('close');?></button>
	</div>

	<div class="cb-assistant-connect-app-body">
		<?php KenedoView::getView('ConfigboxViewAdminassistantpage')->renderGuideForPanel(); ?>
		<?php if (!$this->isInBuilder) { ?>
		<p class="cb-assistant-app-note"><a class="cb-assistant-connect-app-more" href="<?php echo hsc(KLink::getRoute(ConfigboxAssistantPages::getLink(ConfigboxAssistantPages::BACKEND), false));?>"><?php echo hsc(KText::_('ASSISTANT_APP_MORE', 'More about it, and whether your store is ready'));?></a></p>
		<?php } ?>
	</div>

	<p class="cb-assistant-app-waiting" role="status"><span class="cb-assistant-spinner" aria-hidden="true"></span> <?php echo hsc(KText::_('ASSISTANT_APP_WAITING', 'Waiting for your app. This window closes by itself when it is connected.'));?></p>

</dialog>
