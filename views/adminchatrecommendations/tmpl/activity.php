<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * What happened so far - changes and notes in one line of time, oldest first; of a long one the last entries,
 * the earlier ones to open above them - and one's own note.
 */
$earlierCount = (count($this->activity) <= $this->activityPreview + 1) ? 0 : count($this->activity) - $this->activityPreview;
$icons = array('created' => 'fa-comment', 'vendor_sent' => 'fa-paper-plane', 'status' => 'fa-undo');
$renderEntry = function($entry) use ($icons) {
	?>
	<li class="cbr-entry cbr-entry--<?php echo hsc($entry['kind']);?>" data-cbr-entry="<?php echo hsc($entry['kind']);?>">
		<?php if ($entry['who'] !== '') { ?>
			<span class="cbr-avatar" aria-hidden="true"><?php echo hsc($this->getInitials($entry['who']));?></span>
		<?php } else { ?>
			<span class="cbr-avatar cbr-avatar--icon" aria-hidden="true"><span class="fa <?php echo isset($icons[$entry['kind']]) ? $icons[$entry['kind']] : 'fa-comment';?>"></span></span>
		<?php } ?>
		<div class="cbr-entry-body">
			<p class="cbr-entry-title"><?php echo $entry['title'];?> · <time datetime="<?php echo hsc($entry['when']);?>"><?php echo hsc($this->formatTime($entry['when']));?></time></p>
			<?php if ($entry['text'] !== '') { ?>
				<div class="cbr-entry-text cbr-thread-text"><?php echo nl2br(hsc($entry['text']));?></div>
			<?php } ?>
		</div>
	</li>
	<?php
};
?>
<section class="cbr-block" data-cbr-notes>
	<h2 class="cbr-block-title"><?php echo KText::_('RECOMMENDATION_ACTIVITY', 'What happened so far');?></h2>

	<?php if ($earlierCount) { ?>
		<button type="button" class="btn btn-link cbr-button cbr-more" data-cbr-reveal="cbr-more-entries" aria-expanded="false" aria-controls="cbr-more-entries"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_ACTIVITY_EARLIER', 'Show %s earlier entries'), $earlierCount));?> <span class="fa fa-chevron-down" aria-hidden="true"></span></button>
		<ol class="cbr-entries" id="cbr-more-entries" hidden>
			<?php foreach (array_slice($this->activity, 0, $earlierCount) as $entry) {
				$renderEntry($entry);
			} ?>
		</ol>
	<?php } ?>

	<ol class="cbr-entries">
		<?php foreach (array_slice($this->activity, $earlierCount) as $entry) {
			$renderEntry($entry);
		} ?>
	</ol>

	<?php if ($this->mayWork) { ?>
		<form class="cbr-form cbr-note-form" data-cbr-form="noteAjax" data-form-issues data-msg-required="<?php echo hsc(KText::_('RECOMMENDATION_NOTE_EMPTY', 'Write the note first.'));?>" novalidate>
			<p class="cbr-note cbr-note--danger" role="alert" data-form-issues-summary hidden></p>
			<div>
				<textarea class="form-control" name="note" rows="2" required aria-label="<?php echo hsc(KText::_('RECOMMENDATION_NOTE_ADD_LABEL', 'Your note'));?>" placeholder="<?php echo hsc(KText::_('RECOMMENDATION_NOTE_WHAT', 'What you did, found or need'));?>"></textarea>
			</div>
			<?php echo $this->getBusyButton(KText::_('RECOMMENDATION_NOTE_ADD', 'Add the note'), array('type' => 'submit', 'class' => 'btn btn-outline-secondary cbr-button', 'data-cbr-note-submit' => ''));?>
		</form>
	<?php } ?>
</section>
