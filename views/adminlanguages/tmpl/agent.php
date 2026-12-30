<?php
defined('CB_VALID_ENTRY') or die();
/**
 * An agent of the store translates over MCP: connecting it, the message, and how far it is. Parts: progressstatus, billed.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$isConnected = (count($this->agents) > 0);
?>
<div class="cb-toolbar">
	<h1 class="cb-title"><?php echo hsc($this->language['name']);?></h1>
	<div class="cb-task-buttons">
		<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('add', $this->plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SETTINGS', 'Settings'));?></a>
	</div>
</div>

<ol class="cb-languages-steps">
	<?php if ($this->state !== 'finished') { ?>
	<li class="cb-languages-step<?php echo $isConnected ? ' is-done' : '';?>">
		<h2><?php echo hsc(KText::_('CBX_TRANSLATE_CONNECT_AGENT', 'Connect your agent'));?></h2>
		<?php if ($isConnected) { ?>
			<p><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_AGENT_CONNECTED', 'Connected to your store: %s.'), implode(', ', $this->agents)));?>
			<a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminbackendassistant', false));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CONNECT_ANOTHER', 'Connect another one'));?></a></p>
		<?php } elseif ($this->mayConnect) { ?>
			<p><?php echo hsc(KText::_('CBX_TRANSLATE_CONNECT_HINT', 'You connect it once. Send this to Claude, or to another agent that can use MCP:'));?></p>
			<p class="cb-languages-message" id="cb-languages-connect"><?php echo hsc($this->connectPrompt);?></p>
			<div class="d-flex flex-wrap gap-2">
				<button type="button" class="btn btn-primary" data-languages-copy="#cb-languages-connect"><?php echo hsc(KText::_('CBX_TRANSLATE_COPY_MESSAGE', 'Copy the message'));?></button>
				<a class="btn btn-outline-secondary" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminbackendassistant', false));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_OTHER_WAYS', 'Other ways to connect'));?></a>
			</div>
		<?php } else { ?>
			<p><?php echo hsc(KText::_('CBX_TRANSLATE_MAY_NOT_CONNECT', 'Your account cannot connect an agent. Somebody who may change the settings has to do it: send them the address of this page.'));?></p>
		<?php } ?>
	</li>
	<li class="cb-languages-step">
		<h2><?php echo hsc(KText::_('CBX_TRANSLATE_SEND_MESSAGE', 'Send it this message'));?></h2>
		<p class="cb-languages-message" id="cb-languages-message"><?php echo hsc($this->agentMessage);?></p>
		<div><button type="button" class="btn btn-primary" data-languages-copy="#cb-languages-message"><?php echo hsc(KText::_('CBX_TRANSLATE_COPY_MESSAGE', 'Copy the message'));?></button></div>
		<p class="text-muted"><?php echo hsc(KText::_('CBX_TRANSLATE_AGENT_PAYS', 'It works on your subscription, and your store pays nothing for it. What you chose in the settings is known to it already.'));?></p>
	</li>
	<?php } ?>

	<li class="cb-languages-step">
		<h2><?php echo hsc(KText::_('CBX_TRANSLATE_IT_TRANSLATES', 'It translates'));?></h2>
		<?php $this->renderView('progressstatus');?>
		<?php if ($this->state !== 'finished') { ?>
			<div class="cb-languages-instead">
				<button type="button" class="btn btn-outline-secondary" data-languages-task="setTranslator" data-translator="cbx"><?php echo hsc(KText::_('CBX_TRANSLATE_LET_CBX', 'Let CBX translate the rest'));?></button>
				<?php $this->renderView('billed');?>
			</div>
		<?php } ?>
	</li>
</ol>
