<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In place of the table without events: what to expect, or where to switch recording on.
 *
 * @var $this ConfigboxViewAdmintrackingevents
 */
if ($this->listEmptyFiltered) {
	echo KenedoViewHelper::getEmptyListHtml(true, $this->listEmptyResetUrl);
	return;
}
if ($this->hasEvents) { ?>
	<p class="cb-tracking-empty"><?php echo hsc(KText::_('TRACKING_EMPTY_PERIOD', 'No events in this period.'));?> <a href="<?php echo hsc($this->urlAll);?>"><?php echo hsc(KText::_('TRACKING_EMPTY_SHOW_ALL', 'Show all events'));?></a></p>
	<?php return;
}
?>
<div class="card cb-tracking-empty">
	<div class="card-body">
		<?php if ($this->isRecording) { ?>
			<p class="fw-semibold mb-1"><?php echo hsc(KText::_('TRACKING_EMPTY_TITLE', 'No events yet'));?></p>
			<p class="text-body-secondary mb-0"><?php echo hsc(KText::_('TRACKING_EMPTY_TEXT', 'Open a product in your store: the first event appears here a moment later.'));?></p>
		<?php } else { ?>
			<p class="fw-semibold mb-1"><?php echo hsc(KText::_('TRACKING_OFF_TITLE', 'Events are not recorded'));?></p>
			<p class="mb-0"><a href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('TRACKING_OFF_LINK', 'Switch it on in the settings'));?></a></p>
		<?php } ?>
	</div>
</div>
