<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The panel's header: the avatar, "Assistant", what it sees (the screen under the panel, read by the script), and the
 * buttons - back (narrow windows), Open the builder (back office), conversations, new conversation, close.
 *
 * Hooks: .cb-assistant-sees, .cb-assistant-sees-history, .cb-assistant-header-tools, .cb-assistant-peek-now, .cb-assistant-back, .cb-assistant-open-builder, .cb-assistant-history,
 * .cb-assistant-restart, .cb-assistant-close.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<header class="cb-assistant-header">

	<button type="button" class="cb-assistant-icon-button cb-assistant-back" title="<?php echo hsc(KText::_('Close'));?>" aria-label="<?php echo hsc(KText::_('Close'));?>">
		<?php echo ConfigboxViewAdminassistant::getIcon('back');?>
	</button>

	<span class="cb-assistant-avatar"><?php echo ConfigboxViewAdminassistant::getIcon('sparkle');?></span>

	<span class="cb-assistant-heading">
		<span class="cb-assistant-heading-text"><?php echo hsc(KText::_('ASSISTANT_NAME', 'Assistant'));?></span>
		<?php // With the conversations open, the line under the title says so ?>
		<span class="cb-assistant-sees-history"><?php echo hsc(KText::_('Your conversations'));?></span>
		<span class="cb-assistant-sees"><?php echo $this->isConnected ? '' : hsc(KText::_('ASSISTANT_NOT_CONNECTED', 'Not connected yet'));?></span>
		<?php // Folded down (builder sheet): what it does right now, in place of what it sees ?>
		<span class="cb-assistant-peek-now"></span>
	</span>

	<div class="cb-assistant-header-actions">

		<?php if ($this->isConnected) { ?>
		<button type="button" class="cb-assistant-icon-button cb-assistant-history" aria-expanded="false"
			title="<?php echo hsc(KText::_('Your conversations'));?>"
			aria-label="<?php echo hsc(KText::_('Your conversations'));?>">
			<?php echo ConfigboxViewAdminassistant::getIcon('history');?>
		</button>

		<button type="button" class="cb-assistant-icon-button cb-assistant-restart" title="<?php echo hsc(KText::_('Start a new conversation'));?>"
			aria-label="<?php echo hsc(KText::_('Start a new conversation'));?>">
			<?php echo ConfigboxViewAdminassistant::getIcon('new');?>
		</button>
		<?php } ?>

		<button type="button" class="cb-assistant-icon-button cb-assistant-close" title="<?php echo hsc(KText::_('Close'));?>"
			aria-label="<?php echo hsc(KText::_('Close'));?>">
			<?php echo ConfigboxViewAdminassistant::getIcon('close');?>
		</button>

	</div>

	<?php // Its own row under the title: the title, the path and the buttons keep their room at the narrowest width.
	      // Opens the storefront in a new tab, where the administrator sees what is not released yet ?>
	<?php if (!$this->isInBuilder && ($this->isConnected || $this->mayConnectApp) && ConfigboxBuilderSession::isOffered()) { ?>
	<div class="cb-assistant-header-tools">
		<button type="button" class="cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-xs cb-assistant-open-builder"
			title="<?php echo hsc(KText::_('BUILDER_OPEN_HINT', 'Opens the shop in a new tab. You see products that are not released yet, your visitors do not.'));?>">
			<span><?php echo hsc(KText::_('BUILDER_OPEN', 'Open the builder'));?></span>
			<?php echo ConfigboxViewAdminassistant::getIcon('external');?>
		</button>
	</div>
	<?php } ?>

</header>
