<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What sits beside an answer's tile rather than in it (a button inside a <label> would toggle the
 * answer): the description button with its dialog, and the quick-edit buttons. Reads
 * $this->currentAnswer.
 *
 * @var $this ConfigboxViewQuestion
 */
?>
<?php if ($this->describe('answer')) { ?>
	<?php echo $this->getViewOutput('description_button');?>
	<?php echo $this->getViewOutput('description_dialog');?>
<?php } ?>
<?php if ($this->canQuickEdit) echo ConfigboxQuickeditHelper::getAnswerEditButtons($this->currentAnswer->answer);?>
