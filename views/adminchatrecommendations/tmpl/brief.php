<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The brief the analysis wrote for a developer or an AI coding agent, to copy.
 */
$refs = array();
foreach ($this->detail->evidence as $evidence) {
	$refs[] = $evidence->conversation_ref;
}
$text = $this->detail->title."\n\n".$this->detail->dev_brief.($refs ? "\n\nJournal references: ".implode(', ', $refs) : '');
?>
<details class="cbr-fold cbr-brief" data-cbr-brief>
	<summary><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span> <?php echo KText::_('Ready-made brief for a developer or AI coding agent');?></summary>
	<div class="cbr-fold-body">
		<div class="cbr-brief-text"><?php echo nl2br(hsc($this->detail->dev_brief));?></div>
		<button type="button" class="btn btn-outline-secondary cbr-button cb-api-usage-copy" data-copy="<?php echo hsc($text);?>" data-copied="<?php echo hsc(KText::_('API_USAGE_COPIED', 'Copied'));?>"><?php echo KText::_('API_USAGE_COPY', 'Copy');?></button>
	</div>
</details>
