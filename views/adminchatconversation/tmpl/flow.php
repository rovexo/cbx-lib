<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<div class="cbc-flow">
	<?php if (!$this->flow) { ?>
		<p class="cbc-muted"><?php echo KText::_('AGENTJOURNAL_STEPS_EMPTY', 'Nothing was recorded of this session: the assistant only looked around, and your settings do not record that.');?></p>
	<?php } ?>
	<?php foreach ($this->flow as $item) { ?>
		<?php
		$this->flowItem = $item;
		$this->renderView('flowitem');
		?>
	<?php } ?>
</div>
