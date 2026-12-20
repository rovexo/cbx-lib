<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The question's error message. The question type's validation handlers fill and clear it
 * (configurator.showQuestionError / clearQuestionError); the question's fields point at it with
 * aria-describedby.
 *
 * @var $this ConfigboxViewQuestion
 */
?>
<p class="cb-error-text validation-message-target" id="question-error-<?php echo intval($this->question->id);?>" aria-live="polite"><?php echo ($this->hasValidationMessage) ? hsc($this->validationMessage) : '';?></p>
