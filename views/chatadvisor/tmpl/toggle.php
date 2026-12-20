<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The advisor's floating button. Out of sight until the script has given it its place and bound its handlers
 * (chatadvisor-ready), and for good where the page has a button of its own with this class. Its label shows where
 * it fits beside the page's content; the round button carries it as its accessible name.
 *
 * Can be overridden alone: `data/customization/templates/chatadvisor/toggle.php`. Keep the class
 * `chatadvisor-toggle` and `disabled`; the script enables the button once it is bound. The button reads nothing
 * from $this; `$this->getSurface()` says which page it is on.
 *
 * @var ConfigboxViewChatadvisor $this
 */
?>
<button type="button" class="cb-btn cb-btn-primary chatadvisor-toggle" disabled
	aria-expanded="false" aria-controls="chatadvisor-window"
	title="<?php echo hsc(KText::_('Product advisor'));?>"
	aria-label="<?php echo hsc(KText::_('Chat with our product advisor'));?>">
	<?php echo ConfigboxStorefrontIconHelper::get('chat');?>
	<span class="chatadvisor-toggle-label"><?php echo hsc(KText::_('Product advisor'));?></span>
</button>
