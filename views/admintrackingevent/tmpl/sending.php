<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Why the server's message did not get through, or was not sent.
 *
 * @var $this ConfigboxViewAdmintrackingevent
 */
if ($this->reason === '') {
	return;
}
$failed = ($this->event->send_status === ConfigboxTracking::SEND_FAILED);
?>
<div class="alert <?php echo $failed ? 'alert-danger' : 'alert-secondary';?> cb-tracking-reason" role="note">
	<strong><?php echo hsc($failed ? KText::_('TRACKING_FAILED_TITLE', 'The event did not get through.') : KText::_('TRACKING_SKIPPED_TITLE', 'The server did not send this event.'));?></strong>
	<?php echo hsc($this->reason);?>
	<?php if ($this->canSendAgain) { ?>
		<br /><?php echo hsc(sprintf(KText::_('TRACKING_SENDABLE_UNTIL', 'Google accepts events up to 72 hours old: this one until %s.'), $this->sendableUntil));?>
	<?php } ?>
</div>
<div class="alert alert-danger cb-tracking-send-error" role="alert" hidden="hidden"></div>
