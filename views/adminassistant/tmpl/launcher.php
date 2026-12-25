<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The closed panel: a launcher at the bottom right, "Ask the assistant" with its shortcut (Ctrl /, ⌘ / on a Mac), and a
 * badge counting the long jobs that finished while the panel was closed.
 *
 * Hooks: .cb-assistant-toggle (opens the panel; disabled until the script has bound it, then enabled in every state -
 * "not set up" included, where the panel is the way to the provider picker), .cb-assistant-badge.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<?php // Disabled until adminassistant.js binds its handlers - a click before that silently does
      // nothing, which reads as a broken button to a fast human and to a test runner alike. ?>
<button type="button" class="cb-assistant-toggle" disabled
	aria-expanded="false" aria-controls="cb-assistant-window" aria-keyshortcuts="Control+Slash">
	<span class="cb-assistant-avatar"><?php echo ConfigboxViewAdminassistant::getIcon('sparkle');?></span>
	<span class="cb-assistant-toggle-label"><?php echo hsc(KText::_('ASSISTANT_ASK', 'Ask the assistant'));?></span>
	<kbd class="cb-assistant-kbd"><?php echo hsc(KText::_('ASSISTANT_SHORTCUT', 'Ctrl /'));?></kbd>
	<span class="cb-assistant-badge" hidden aria-label="<?php echo hsc(KText::_('ASSISTANT_BADGE', 'Finished while the panel was closed'));?>"></span>
</button>
