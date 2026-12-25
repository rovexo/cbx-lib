<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversation $this */
?>
<details class="cbc-fold">
	<summary><span class="fa fa-chevron-right cbc-chevron" aria-hidden="true"></span> <?php echo KText::_('CHAT_TALK_DETAILS', 'Technical details');?></summary>
	<dl class="cbc-facts cbc-fold-body">
		<?php foreach ($this->details as $detail) { ?>
			<?php if ((string) $detail[1] !== '') { ?>
				<dt><?php echo hsc($detail[0]);?></dt>
				<dd><?php echo hsc($detail[1]);?></dd>
			<?php } ?>
		<?php } ?>
	</dl>
</details>
