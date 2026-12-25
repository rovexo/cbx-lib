<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The administrator's own Claude app at the top of the panel: whether it works, Pause and Disconnect, whether the
 * screen follows, and what it did. Hidden without one. The script (configbox/assistantapppanel) fills it from every
 * report of configbox/assistantapp.
 *
 * Hooks: .cb-assistant-app[data-apps], .cb-assistant-app-list, template .cb-assistant-tpl-app with [data-app-id],
 * .cb-assistant-app-title, .cb-assistant-app-unsaved with -title, -open and -stay, .cb-assistant-app-follow,
 * .cb-assistant-app-did, .cb-assistant-app-did-toggle, .cb-assistant-app-steps, .cb-assistant-app-hint.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<section class="cb-assistant-app" data-apps="<?php echo hsc(json_encode($this->ownApps));?>" hidden
	data-label-hint="<?php echo hsc(KText::_('ASSISTANT_APP_HINT', 'You type in %s. Here you watch, accept and stop.'));?>"
	data-label-name="<?php echo hsc(KText::_('ASSISTANT_APP_YOUR', 'Your %s'));?>"
	data-label-proposed="<?php echo hsc(KText::_('ASSISTANT_APP_PROPOSED', 'Proposed by your %s'));?>"
	data-label-not-connected="<?php echo hsc($this->isConnected ? '' : KText::_('ASSISTANT_NOT_CONNECTED', 'Not connected yet'));?>"
	aria-label="<?php echo hsc(KText::_('ASSISTANT_CHOOSE_APP', 'With your own Claude app'));?>">

	<div class="cb-assistant-app-list"></div>

	<template class="cb-assistant-tpl-app">
		<div class="cb-assistant-app-item cb-assistant-app-card" data-app-id="" data-state="connected">
			<span class="cb-assistant-app-icon"><?php echo ConfigboxViewAdminassistant::getIcon('terminal');?></span>
			<div class="cb-assistant-app-text">
				<strong class="cb-assistant-app-title"></strong>
				<?php $this->getAppControls('state')->renderView('controls'); ?>
			</div>
			<p class="cb-assistant-app-paused-text"><?php echo hsc(KText::_('ASSISTANT_APP_PAUSED_TEXT', 'It cannot read or change anything until you let it go on. What it did so far stays.'));?></p>
			<?php $this->getAppControls('buttons')->renderView('controls'); ?>
		</div>
	</template>

	<div class="cb-assistant-card cb-assistant-card-warning cb-assistant-app-unsaved" role="alert" hidden>
		<p class="cb-assistant-card-title"><?php echo ConfigboxViewAdminassistant::getIcon('alert');?> <span class="cb-assistant-app-unsaved-title"
			data-label="<?php echo hsc(KText::_('ASSISTANT_APP_WANTS_OPEN', 'It wants to open “%s”'));?>"
			data-label-refresh="<?php echo hsc(KText::_('ASSISTANT_APP_WANTS_REFRESH', 'It wants to load this screen again'));?>"></span></p>
		<p><?php echo hsc(KText::_('ASSISTANT_APP_UNSAVED', 'You have changes here that are not saved, so it stayed.'));?></p>
		<div class="cb-assistant-card-actions">
			<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-app-unsaved-open"><?php echo hsc(KText::_('ASSISTANT_APP_OPEN_ANYWAY', 'Open anyway'));?></button>
			<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-app-unsaved-stay"><?php echo hsc(KText::_('ASSISTANT_APP_STAY', 'Stay here'));?></button>
		</div>
	</div>

	<?php if (!$this->isInBuilder) { ?>
	<label class="cb-assistant-app-follow-label">
		<input type="checkbox" class="cb-assistant-app-follow"<?php echo $this->followAlong ? ' checked' : '';?>>
		<span>
			<span class="cb-assistant-app-follow-name"><?php echo hsc(KText::_('ASSISTANT_FOLLOW', 'Follow along'));?></span>
			<span class="cb-assistant-app-note"><?php echo hsc(KText::_('ASSISTANT_APP_FOLLOW_TEXT', 'Opens the screens it works on. Turn it off to stay where you are.'));?></span>
		</span>
	</label>
	<?php } ?>

	<div class="cb-assistant-app-did" hidden>
		<button type="button" class="cb-assistant-app-did-toggle" aria-expanded="true">
			<?php echo ConfigboxViewAdminassistant::getIcon('chevron');?>
			<span><?php echo hsc(KText::_('ASSISTANT_APP_DID', 'What it did'));?></span>
		</button>
		<ol class="cb-assistant-app-steps"></ol>
	</div>

	<p class="cb-assistant-app-note cb-assistant-app-hint"></p>

	<p class="cb-assistant-app-note"><button type="button" class="cb-assistant-link cb-assistant-connect-app-open"><?php echo hsc(KText::_('ASSISTANT_APP_ANOTHER', 'Connect another app or computer'));?></button></p>

	<?php if (!$this->isConnected && $this->mayConnect) { ?>
	<p class="cb-assistant-app-note"><button type="button" class="cb-assistant-link cb-assistant-choose-provider"><?php echo hsc(KText::_('ASSISTANT_APP_ALSO_HERE', 'Also ask here in the panel: connect an AI provider'));?></button></p>
	<?php } ?>

</section>
