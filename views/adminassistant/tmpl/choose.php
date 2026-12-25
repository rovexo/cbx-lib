<?php
defined('CB_VALID_ENTRY') or die();
/**
 * No key yet: the two ways to work with the assistant. The first opens the part connectapp, the second shows the part
 * connect in place of this one.
 *
 * Hooks: .cb-assistant-choose, .cb-assistant-connect-app-open, .cb-assistant-choose-provider.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<div class="cb-assistant-choose">

	<h2 class="cb-assistant-choose-title"><?php echo hsc(KText::_('ASSISTANT_CHOOSE_TITLE', 'How do you want to work with the assistant?'));?></h2>

	<section class="cb-assistant-card cb-assistant-choose-way">
		<span class="cb-assistant-app-icon"><?php echo ConfigboxViewAdminassistant::getIcon('terminal');?></span>
		<div>
			<h3 class="cb-assistant-choose-name"><?php echo hsc(KText::_('ASSISTANT_CHOOSE_APP', 'With your own Claude app'));?></h3>
			<p><?php echo hsc(KText::_('ASSISTANT_CHOOSE_APP_TEXT', 'You type in Claude and watch it work here. It runs on your Claude subscription, so the store needs no key.'));?></p>
		</div>
		<button type="button" class="cb-assistant-btn cb-assistant-btn-primary cb-assistant-connect-app-open"><?php echo hsc(KText::_('ASSISTANT_APP_CONNECT_TITLE', 'Connect your Claude app'));?></button>
	</section>

	<section class="cb-assistant-card cb-assistant-choose-way">
		<span class="cb-assistant-app-icon cb-assistant-app-icon-plain"><?php echo ConfigboxViewAdminassistant::getIcon('key');?></span>
		<div>
			<h3 class="cb-assistant-choose-name"><?php echo hsc(KText::_('ASSISTANT_CHOOSE_PANEL', 'Right here in this panel'));?></h3>
			<p><?php echo hsc(KText::_('ASSISTANT_CHOOSE_PANEL_TEXT', 'For everyone in the back office. It needs a key from an AI provider, billed by use.'));?></p>
		</div>
		<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-choose-provider"><?php echo hsc(KText::_('ASSISTANT_CONNECT_TITLE', 'Connect an AI provider'));?></button>
	</section>

	<p class="cb-assistant-app-note"><?php echo hsc(KText::_('ASSISTANT_CHOOSE_BOTH', 'You can use both. The panel stays the same.'));?></p>

</div>
<div class="cb-assistant-choose-form" hidden><?php $this->renderView('connect'); ?></div>
