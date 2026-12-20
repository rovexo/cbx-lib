<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The last line of an answer's tile: why it cannot be chosen, while a rule keeps it from that. The line always has its
 * place in a tile a rule can grey out (ConfigboxAnswerPresentation::$canBecomeUnavailable) and configurator.css shows
 * its text, so nothing moves when the answer comes or goes. It is one line: configbox/tilelayout puts .is-short on the
 * lines of a question where the sentence does not fit, and narrow tiles (ConfigboxViewQuestion::hasNarrowTiles()) have
 * the short form from the start.
 *
 * Screen readers get the whole sentence as the input's description (getAnswerInputDescription()), not as part of its
 * name, hence aria-hidden and the second element. Reads $this->currentAnswer.
 *
 * @var $this ConfigboxViewQuestion
 */
$sentence = KText::_('ANSWERS_NOT_AVAILABLE_WITH_SELECTION', 'Not available with your selection');
?>
<?php if ($this->currentAnswer->canBecomeUnavailable) { ?>
	<span class="cb-hint cb-answers-note<?php echo ($this->hasNarrowTiles()) ? ' is-short' : '';?>" aria-hidden="true">
		<?php if (!$this->hasNarrowTiles()) { ?><span class="cb-answers-note-full"><?php echo hsc($sentence);?></span><?php } ?>
		<span class="cb-answers-note-short"><?php echo hsc(KText::_('ANSWERS_NOT_AVAILABLE_SHORT', 'Not available'));?></span>
	</span>
	<span id="<?php echo hsc($this->getAnswerNoteId());?>" hidden><?php echo hsc($sentence);?></span>
<?php } ?>
