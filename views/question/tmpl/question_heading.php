<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The question's title - a heading, or the label of its field, per title_display - with the button
 * for a description shown in a popover or a dialog, and a description shown inline under it.
 *
 * @var $this ConfigboxViewQuestion
 */
$titleId = 'question-title-'.intval($this->question->id);
?>
<?php if ($this->showHeading || $this->showLabel) { ?>
	<div class="question-heading">
		<?php if ($this->showHeading) { ?>
			<h2 class="question-title" id="<?php echo $titleId;?>"><?php echo hsc($this->question->title);?></h2>
		<?php } elseif ($this->labelFor) { ?>
			<label class="cb-label question-title" id="<?php echo $titleId;?>" for="<?php echo hsc($this->labelFor);?>"><?php echo hsc($this->question->title);?></label>
		<?php } else { ?>
			<span class="cb-label question-title" id="<?php echo $titleId;?>"><?php echo hsc($this->question->title);?></span>
		<?php } ?>
		<?php if ($this->describe('question')) { ?>
			<?php echo $this->getViewOutput('description_button');?>
			<?php echo $this->getViewOutput('description_dialog');?>
		<?php } ?>
	</div>
<?php } ?>
<?php if (!empty($this->description) && $this->question->desc_display_method == 1) { ?>
	<div class="question-description"><?php echo $this->description;?></div>
<?php } ?>
