<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * How the learning from conversations stands, when there is something to say about it: some are waiting, the scheduled
 * run is missing, the assistant is off, or some could not be read.
 */
$learning = $this->learning;
$kind = ($learning['kind'] !== '') ? $learning['kind'] : 'danger';
$icons = array('info' => 'fa-magic', 'warning' => 'fa-ban', 'danger' => 'fa-exclamation-triangle');
?>
<div class="cbc-note cbc-note--<?php echo hsc($kind);?>" data-cadv-schedule data-state="<?php echo hsc($learning['state']);?>">
	<span class="cbc-note-icon fa <?php echo hsc($icons[$kind]);?>" aria-hidden="true"></span>
	<div class="cbc-note-text">
		<?php if ($learning['title'] !== '') { ?><strong><?php echo hsc($learning['title']);?></strong><?php } ?>
		<?php echo hsc($learning['text']);?>
		<?php echo $learning['help'];?>
		<?php if ($learning['givenUp']) { ?>
			<span data-cadv-given-up="<?php echo (int) $learning['givenUp'];?>"><?php echo hsc(($learning['givenUp'] === 1)
				? KText::_('CHAT_LEARNING_GIVEN_UP_ONE', '1 could not be read by the AI.')
				: sprintf(KText::_('CHAT_LEARNING_GIVEN_UP', '%s could not be read by the AI.'), (int) $learning['givenUp']));?>
				<a href="<?php echo hsc($learning['givenUpUrl']);?>" data-cbc-load><?php echo KText::_('CHAT_REVIEW_GIVEN_UP_SHOW', 'Show them');?></a></span>
		<?php } ?>
		<p class="cadv-schedule-result" role="status" hidden></p>
	</div>
	<?php if ($learning['settings'] !== '') { ?>
		<a class="btn btn-outline-secondary cbc-button" href="<?php echo hsc($learning['settings']);?>"><?php echo KText::_('CHAT_LEARNING_SETTINGS', 'Open the settings');?></a>
	<?php } ?>
	<?php if ($learning['button'] !== '') { ?>
		<button type="button" class="btn btn-outline-secondary cbc-button" data-cadv-run-analysis>
			<span class="cbc-idle"><?php echo hsc($learning['button']);?></span>
			<span class="cbc-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('CHAT_LEARNING_READING', 'Reading…');?></span>
		</button>
	<?php } ?>
</div>
