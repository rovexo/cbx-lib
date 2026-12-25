<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The dialog "Use your own AI agent": a key, the address, and what to tell it.
 *
 * Hooks: [data-cbr-agent-way="mcp"], [data-cbr-agent-key], .cb-api-usage-copy (configbox/apiUsage).
 */
$copyButton = function($text, $label) {
	return '<button type="button" class="btn btn-outline-secondary cbr-button cb-api-usage-copy" data-copy="'.hsc($text).'" data-copied="'.hsc(KText::_('API_USAGE_COPIED', 'Copied')).'">'.hsc($label).'</button>';
};
?>
<div class="modal fade cbr-modal" id="cbr-connect" tabindex="-1" aria-labelledby="cbr-connect-title" aria-hidden="true" data-cbr-agent-way="mcp">
	<div class="modal-dialog modal-dialog-scrollable cbr-modal-wide">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title" id="cbr-connect-title"><?php echo KText::_('RECOMMENDATIONS_CONNECT_TITLE', 'Use your own AI agent');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<p><?php echo KText::_('RECOMMENDATIONS_CONNECT_INTRO', 'Claude Code or any other tool that speaks MCP can work through the recommendations, too.');?></p>
				<ol class="cbr-ways">
					<li>
						<h3><?php echo KText::_('RECOMMENDATIONS_CONNECT_KEY', 'Create a key');?></h3>
						<p class="cbr-muted"><?php echo KText::_('RECOMMENDATIONS_CONNECT_KEY_TEXT', 'It may change your catalogue, your store settings and the recommendations.');?></p>
						<?php if ($this->canEditSettings) { ?>
						<a class="btn btn-primary cbr-button" data-cbr-agent-key href="<?php echo hsc($this->getAgentKeyUrl());?>"><?php echo KText::_('RECOMMENDATIONS_AGENT_KEY', 'Create a key for this');?></a>
						<?php } else { ?>
						<p><?php echo hsc(KText::_('RECOMMENDATIONS_CONNECT_KEY_ASK', 'Somebody who may change the settings has to create it for you.'));?></p>
						<?php } ?>
					</li>
					<li>
						<h3><?php echo KText::_('RECOMMENDATIONS_CONNECT_ADDRESS', 'Connect the agent');?></h3>
						<code class="cbr-code"><?php echo hsc($this->mcpUrl);?></code>
						<div class="cbr-buttons">
							<?php echo $copyButton($this->mcpUrl, KText::_('RECOMMENDATIONS_CONNECT_COPY_ADDRESS', 'Copy the address'));?>
							<?php echo $copyButton($this->getAgentConnectCommand(), KText::_('RECOMMENDATIONS_AGENT_COPY_COMMAND', 'Copy the Claude Code command'));?>
						</div>
					</li>
					<li>
						<h3><?php echo KText::_('RECOMMENDATIONS_CONNECT_MESSAGE', 'Tell it what to do');?></h3>
						<p class="cbr-muted"><?php echo KText::_('RECOMMENDATIONS_CONNECT_MESSAGE_TEXT', 'The message asks it to go through the open recommendations and to say what it would change first.');?></p>
						<?php echo $copyButton($this->getAgentPrompt(), KText::_('RECOMMENDATIONS_CONNECT_COPY_MESSAGE', 'Copy the message'));?>
					</li>
				</ol>
			</div>
			<div class="modal-footer">
				<span class="cbr-modal-guide"><?php echo ConfigboxHelpHelper::getArticleLinkHtml('ai-assistant/connect-your-own-ai-assistant.md', KText::_('RECOMMENDATIONS_AGENT_GUIDE', 'How to connect an agent'), 'work-through-the-recommendations');?></span>
				<button type="button" class="btn btn-outline-secondary cbr-button" data-bs-dismiss="modal"><?php echo KText::_('RECOMMENDATIONS_CLOSE', 'Close');?></button>
			</div>
		</div>
	</div>
</div>
