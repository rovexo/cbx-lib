<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Hooks: form.cb-assistant-app-consent, .cb-assistant-app-connect, .cb-assistant-app-decline.
 *
 * @var ConfigboxViewAdminassistantapp $this
 */
?>
<form class="card cb-assistant-app-consent" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminassistantapp', false));?>">
	<div class="card-body">
		<div class="cb-assistant-app-consent-head">
			<span class="cb-assistant-app-icon"><?php echo ConfigboxViewAdminassistant::getIcon('terminal');?></span>
			<h2><?php echo hsc(KText::sprintf(KText::_('ASSISTANT_APP_ASKS', '%s wants to work in this back office for you'), $this->appName));?></h2>
		</div>
		<ul class="cb-assistant-app-points">
			<li>
				<?php echo ConfigboxViewAdminassistant::getIcon('user');?>
				<div><strong><?php echo hsc(KText::sprintf(KText::_('ASSISTANT_APP_WORKS_AS', 'It works as %s'), $this->userName));?></strong><p><?php echo hsc($this->mayEditSettings
					? KText::_('ASSISTANT_APP_RIGHTS_SETTINGS', 'It may do what this account may do and nothing more. That includes orders, customers and the store settings.')
					: KText::_('ASSISTANT_APP_RIGHTS_NO_SETTINGS', 'It may do what this account may do and nothing more. That includes orders and customers, but not the store settings.'));?></p></div>
			</li>
			<li>
				<?php echo ConfigboxViewAdminassistant::getIcon('eye');?>
				<div><strong><?php echo hsc(KText::_('ASSISTANT_APP_YOU_SEE', 'You see what it does'));?></strong><p><?php echo hsc(KText::_('ASSISTANT_APP_YOU_SEE_TEXT', 'It opens screens and points at things in this browser. Changes take effect at once and are listed in the assistant.'));?></p></div>
			</li>
			<li>
				<?php echo ConfigboxViewAdminassistant::getIcon('shield');?>
				<div><strong><?php echo hsc(KText::_('ASSISTANT_APP_DATA', 'What it reads goes to the maker of the app'));?></strong><p><?php echo hsc(KText::_('ASSISTANT_APP_DATA_TEXT', 'For Claude that is Anthropic, under the terms of your own Claude account.'));?></p></div>
			</li>
			<li>
				<?php echo ConfigboxViewAdminassistant::getIcon('pause');?>
				<div><strong><?php echo hsc(KText::_('ASSISTANT_APP_STOP', 'You can stop it any time'));?></strong><p><?php echo hsc(KText::_('ASSISTANT_APP_STOP_TEXT', 'Pause or disconnect it in the assistant.'));?></p></div>
			</li>
		</ul>
		<p class="cb-assistant-app-warning"><?php echo hsc($this->returnHost === ''
			? KText::_('ASSISTANT_APP_RETURN_COMPUTER', 'The app is on this computer. Connect only if you have just started this yourself.')
			: KText::sprintf(KText::_('ASSISTANT_APP_RETURN_HOST', 'You return to %s. Connect only if you have just started this yourself.'), $this->returnHost));?></p>
		<input type="hidden" name="request" value="<?php echo hsc($this->request);?>">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<button type="submit" class="btn btn-primary cb-assistant-app-connect" name="task" value="connect"><?php echo hsc(KText::_('ASSISTANT_APP_CONNECT', 'Connect'));?></button>
		<button type="submit" class="btn btn-outline-secondary cb-assistant-app-decline" name="task" value="decline"><?php echo hsc(KText::_('Cancel'));?></button>
	</div>
</form>
