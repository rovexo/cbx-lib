<?php
defined('CB_VALID_ENTRY') or die();
/**
 * CBX translates: the page asks for one portion after the other while it is open. Parts: billed, progressstatus.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
?>
<div class="cb-toolbar">
	<h1 class="cb-title"><?php echo hsc($this->language['name']);?></h1>
	<div class="cb-task-buttons">
		<button type="button" class="btn btn-outline-secondary" data-languages-task="pause" data-languages-when="working"<?php echo ($this->state === 'working') ? '' : ' hidden="hidden"';?>><?php echo hsc(KText::_('CBX_TRANSLATE_PAUSE', 'Pause'));?></button>
		<button type="button" class="btn btn-link" data-languages-task="setTranslator" data-translator="agent" data-languages-when="working waiting paused"<?php echo ($this->state === 'finished') ? ' hidden="hidden"' : '';?>><?php echo hsc(KText::_('CBX_TRANSLATE_LET_AGENT', 'Let my own agent translate instead'));?></button>
		<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('add', $this->plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SETTINGS', 'Settings'));?></a>
	</div>
</div>
<?php $this->renderView('billed');?>
<?php $this->renderView('progressstatus');?>
