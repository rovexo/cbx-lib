<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The notice on a configuration an AI agent prepared and handed off with a link (ConfigboxAgentHandoff).
 * A sub-template so that custom page templates show it with $this->getViewOutput('agenthandoff').
 *
 * @var ConfigboxViewConfiguratorpage $this
 */
?>
<?php if ($this->agentHandoff) { ?>
	<div class="alert alert-info configurator-agent-handoff" role="status">
		<strong class="configurator-agent-handoff-title"><?php echo hsc(sprintf(KText::_('AGENT_HANDOFF_PREPARED_BY', 'Prepared by your agent %s'), $this->agentHandoff['name']));?></strong>
		<span class="configurator-agent-handoff-text"><?php echo ($this->agentHandoff['mode'] === 'edit')
			? KText::_('AGENT_HANDOFF_TEXT_EDIT', 'This is a line of your cart. Change what you like and save it - that updates the line in your cart.')
			: KText::_('AGENT_HANDOFF_TEXT_CONFIGURE', 'Look at it, change what you like and add it to your cart when it suits you.');?></span>
	</div>
<?php } ?>
