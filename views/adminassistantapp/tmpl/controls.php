<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a connected app does and the buttons for it, in the assistant's panel and in the settings. The item around it says
 * the state: .cb-assistant-app-item[data-app-id][data-state=working|connected|paused]; the stylesheet shows what fits.
 *
 * $this->controls is 'state' or 'buttons', $this->buttonClass and $this->dangerClass the buttons' looks.
 *
 * @var ConfigboxViewAdminassistantapp $this
 */
?>
<?php if ($this->controls === 'state') { ?>
<span class="cb-assistant-app-state">
	<span class="cb-assistant-app-is-working"><?php echo hsc(KText::_('ASSISTANT_APP_WORKING', 'Working now'));?></span>
	<span class="cb-assistant-app-is-connected"><?php echo hsc(KText::_('ASSISTANT_APP_CONNECTED', 'Connected'));?></span>
	<span class="cb-assistant-app-is-paused"><?php echo hsc(KText::_('ASSISTANT_APP_PAUSED', 'Paused'));?></span>
</span>
<?php } else { ?>
<span class="cb-assistant-app-buttons">
	<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-pause"><?php echo hsc(KText::_('ASSISTANT_APP_PAUSE', 'Pause'));?></button>
	<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-go-on"><?php echo hsc(KText::_('ASSISTANT_APP_GO_ON', 'Let it go on'));?></button>
	<button type="button" class="<?php echo hsc($this->dangerClass);?> cb-assistant-app-disconnect" data-label-confirm="<?php echo hsc(KText::_('ASSISTANT_APP_DISCONNECT_SURE', 'Disconnect for good?'));?>"><?php echo hsc(KText::_('ASSISTANT_APP_DISCONNECT', 'Disconnect'));?></button>
</span>
<?php } ?>
