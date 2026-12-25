<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Connecting an administrator's own app, a tab for each way: the connector in the Claude app, asking Claude Code, two
 * commands in a terminal, the address for another app. On the page and in the window of the assistant's panel.
 *
 * Hooks: [data-way] on the tabs and [data-way-panel] on their panels. Another way of your own is a tab and a panel with a
 * new name.
 *
 * @var ConfigboxViewAdminassistantpage $this
 */
$this->connector = $this->getBackOfficeConnector();
$id = 'cb-assistant-'.$this->guideId;
$ways = array(
	'claude'   => KText::_('ASSISTANT_APP_WAY_CLAUDE', 'Claude app'),
	'ask'      => KText::_('ASSISTANT_APP_WAY_CODE', 'Claude Code'),
	'terminal' => KText::_('ASSISTANT_APP_WAY_TERMINAL', 'Terminal'),
	'address'  => KText::_('ASSISTANT_APP_WAY_OTHER', 'Another AI app'),
);
?>
<div class="cb-assistant-app-guides">

	<div class="cb-assistant-app-ways" role="tablist">
		<?php foreach ($ways as $way => $label) { ?>
		<button type="button" role="tab" id="<?php echo hsc($id.'-'.$way);?>" data-way="<?php echo hsc($way);?>" aria-controls="<?php echo hsc($id.'-panel-'.$way);?>" aria-selected="<?php echo ($way === $this->firstWay) ? 'true' : 'false';?>"<?php echo ($way === $this->firstWay) ? '' : ' tabindex="-1"';?>><?php echo hsc($label);?></button>
		<?php } ?>
	</div>

	<ol class="cb-assistant-app-guide" role="tabpanel" id="<?php echo hsc($id);?>-panel-claude" data-way-panel="claude" aria-labelledby="<?php echo hsc($id);?>-claude"<?php echo ($this->firstWay === 'claude') ? '' : ' hidden';?>>
		<?php $this->renderView('connector'); ?>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE', 'Agree in the browser'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE_TEXT', 'Your browser opens this back office and asks whether you agree.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_STEP_CHAT', 'Start a new chat and say what you want'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_CHAT_TEXT', 'Keep this back office open next to Claude to watch. Claude asks before it uses a tool for the first time: allow it.'));?></p>
		</li>
	</ol>

	<ol class="cb-assistant-app-guide" role="tabpanel" id="<?php echo hsc($id);?>-panel-ask" data-way-panel="ask" aria-labelledby="<?php echo hsc($id);?>-ask"<?php echo ($this->firstWay === 'ask') ? '' : ' hidden';?>>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_ASK_OPEN', 'Open the Claude app and go to “Code”'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_ASK_OPEN_TEXT', 'Claude Code in a terminal or an editor works too.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_ASK_PASTE', 'Send Claude this message'));?></strong>
			<div class="cb-assistant-app-copy">
				<code><?php echo hsc(ConfigboxAssistantApp::getConnectPrompt());?></code>
				<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
			</div>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_ASK_PASTE_TEXT', 'Claude sets itself up and tells you if there is something left for you to do.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE', 'Agree in the browser'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE_TEXT', 'Your browser opens this back office and asks whether you agree.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_STEP_SAY', 'Say what you want'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_SAY_TEXT', 'For example: “Add a garden bench in three kinds of wood to my store.” Keep this back office open to watch.'));?></p>
		</li>
	</ol>

	<ol class="cb-assistant-app-guide" role="tabpanel" id="<?php echo hsc($id);?>-panel-terminal" data-way-panel="terminal" aria-labelledby="<?php echo hsc($id);?>-terminal" hidden>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_TERMINAL_PASTE', 'Paste this in your terminal'));?></strong>
			<div class="cb-assistant-app-copy">
				<code><?php echo hsc(ConfigboxAssistantApp::getConnectCommand());?></code>
				<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
			</div>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_TERMINAL_SIGN_IN', 'Then sign in'));?></strong>
			<div class="cb-assistant-app-copy">
				<code><?php echo hsc(ConfigboxAssistantApp::getSignInCommand());?></code>
				<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
			</div>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE_TEXT', 'Your browser opens this back office and asks whether you agree.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_STEP_SAY', 'Say what you want'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_SAY_TEXT', 'For example: “Add a garden bench in three kinds of wood to my store.” Keep this back office open to watch.'));?></p>
		</li>
	</ol>

	<ol class="cb-assistant-app-guide" role="tabpanel" id="<?php echo hsc($id);?>-panel-address" data-way-panel="address" aria-labelledby="<?php echo hsc($id);?>-address" hidden>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_ADDRESS_COPY', 'Copy the address'));?></strong>
			<div class="cb-assistant-app-copy">
				<code><?php echo hsc($this->connector['url']);?></code>
				<button type="button" class="<?php echo hsc($this->buttonClass);?> cb-assistant-app-copy-button"><?php echo ConfigboxViewAdminassistant::getIcon('copy');?> <span><?php echo hsc(KText::_('ASSISTANT_COPY', 'Copy'));?></span></button>
			</div>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_ADDRESS_ADD', 'Add it to your app'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_ADDRESS_MCP', 'Add it as an MCP server of the type HTTP, with OAuth as the sign-in. The app has to run on this computer.'));?></p>
		</li>
		<li>
			<strong><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE', 'Agree in the browser'));?></strong>
			<p><?php echo hsc(KText::_('ASSISTANT_APP_STEP_AGREE_TEXT', 'Your browser opens this back office and asks whether you agree.'));?></p>
		</li>
	</ol>

</div>
