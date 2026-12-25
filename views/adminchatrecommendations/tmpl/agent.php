<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * Having the recommendations worked on by AI: the back office's assistant (the button puts the message in the
 * box of its panel) and an agent of one's own, with the MCP server's address (how to connect it: part `connect`).
 *
 * Hooks: [data-cbr-agent], [data-cbr-agent-way], [data-cb-assistant-prompt] (configbox/adminassistant),
 * [data-cbr-agent-own], [data-cbr-agent-address], .cb-api-usage-copy (configbox/apiUsage).
 */
?>
<div class="cbr-agents" data-cbr-agent>
	<?php if ($this->assistantAvailable) { ?>
		<section class="cbr-agent" aria-labelledby="cbr-agent-title">
			<span class="cbr-agent-icon fa fa-magic" aria-hidden="true"></span>
			<div class="cbr-agent-text">
				<h2 class="cbr-agent-title" id="cbr-agent-title"><?php echo KText::_('RECOMMENDATIONS_AGENT_STRIP', 'The assistant can work through these with you.');?></h2>
				<p><?php echo KText::_('RECOMMENDATIONS_AGENT_STRIP_TEXT', 'It says what it would change, does it when you agree, and completes the recommendation.');?></p>
			</div>
			<span data-cbr-agent-way="assistant">
				<button type="button" class="btn btn-primary cbr-button" data-cb-assistant-prompt="<?php echo hsc($this->getAgentPrompt());?>"><?php echo KText::_('RECOMMENDATIONS_AGENT_PANEL_BUTTON', 'Work through them');?></button>
			</span>
		</section>
	<?php } ?>
	<?php if ($this->mcpUrl !== '') { ?>
		<section class="cbr-agent" data-cbr-agent-own aria-labelledby="cbr-agent-own-title">
			<span class="cbr-agent-icon fa fa-plug" aria-hidden="true"></span>
			<div class="cbr-agent-text">
				<h2 class="cbr-agent-title" id="cbr-agent-own-title"><?php echo KText::_('RECOMMENDATIONS_AGENT_OWN_STRIP', 'Your own AI agent can deal with all the recommendations for you.');?></h2>
				<p><?php echo KText::_('RECOMMENDATIONS_AGENT_OWN_STRIP_TEXT', 'Connect Claude Code, for example, to this MCP address:');?> <code class="cbr-agent-address" data-cbr-agent-address><?php echo hsc($this->mcpUrl);?></code></p>
			</div>
			<button type="button" class="btn btn-link cbr-button cb-api-usage-copy" data-copy="<?php echo hsc($this->mcpUrl);?>" data-copied="<?php echo hsc(KText::_('API_USAGE_COPIED', 'Copied'));?>"><?php echo KText::_('RECOMMENDATIONS_CONNECT_COPY_ADDRESS', 'Copy the address');?></button>
			<button type="button" class="btn btn-outline-secondary cbr-button" data-cbr-agent-open data-cbr-dialog="#cbr-connect"><?php echo KText::_('RECOMMENDATIONS_AGENT_OWN_OPEN', 'Use your own agent');?></button>
		</section>
	<?php } ?>
</div>
