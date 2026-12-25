<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Settings › AI: every administrator's connected app.
 *
 * Hooks: .cb-assistant-app-overview, .cb-assistant-app-item[data-app-id][data-state], .cb-assistant-app-none.
 *
 * @var ConfigboxViewAdminassistantapp $this
 */
$this->controls = 'state';
?>
<div class="cb-assistant-app-overview">
	<?php foreach ($this->connections as $connection) { ?>
	<div class="cb-assistant-app-item cb-assistant-app-row" data-app-id="<?php echo (int) $connection->id;?>" data-state="<?php echo hsc($connection->state);?>">
		<span class="cb-assistant-app-icon"><?php echo ConfigboxViewAdminassistant::getIcon('terminal');?></span>
		<div class="cb-assistant-app-text">
			<strong class="cb-assistant-app-title"><?php echo hsc($connection->client_name);?></strong>
			<span class="cb-assistant-app-note"><?php echo hsc($connection->info);?></span>
		</div>
		<?php $this->controls = 'state'; $this->renderView('controls'); ?>
		<?php $this->controls = 'buttons'; $this->renderView('controls'); ?>
	</div>
	<?php } ?>
	<p class="cb-assistant-app-none"<?php echo $this->connections ? ' hidden' : '';?>><?php echo hsc(KText::_('ASSISTANT_APP_NONE', 'Nobody has connected an app yet. Everybody connects their own in the assistant at the side.'));?></p>
</div>
