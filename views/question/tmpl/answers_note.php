<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Not used by the stock templates any more: each greyed-out tile says so itself (answer_note.php). It stays for a
 * store's own question template that still renders it under its tiles.
 *
 * The line under the tiles that says why a greyed-out answer cannot be chosen. Rendered only when
 * a rule can disable an answer that stays in view (ConfigboxViewQuestion::$hasRuleBoundAnswers),
 * always taking its place; configurator.css shows its text while such an answer is disabled, so
 * a rule switching answers on and off never moves what is below.
 *
 * @var $this ConfigboxViewQuestion
 */
?>
<?php if ($this->hasRuleBoundAnswers) { ?>
	<p class="cb-hint cb-answers-note"><?php echo hsc(KText::_('ANSWERS_NOT_AVAILABLE_WITH_SELECTION', 'Not available with your selection'));?></p>
<?php } ?>
