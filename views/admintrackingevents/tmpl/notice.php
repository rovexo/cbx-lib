<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Above the list: events that did not reach Google while it still takes them.
 *
 * @var $this ConfigboxViewAdmintrackingevents
 */
if (!$this->failedCount) {
	return;
}
$title = ($this->failedCount === 1) ? KText::_('TRACKING_NOTICE_ONE', 'One event did not reach Google.') : sprintf(KText::_('TRACKING_NOTICE_MANY', 'Events that did not reach Google: %s.'), $this->failedCount);
?>
<div class="alert alert-danger cb-tracking-notice" role="status">
	<span><strong><?php echo hsc($title);?></strong> <?php echo hsc(sprintf(KText::_('TRACKING_NOTICE_UNTIL', 'You can send again until %s.'), $this->failedUntil));?></span>
	<a class="btn btn-sm btn-outline-secondary" href="<?php echo hsc($this->urlFailed);?>"><?php echo hsc(KText::_('TRACKING_NOTICE_SHOW', 'Show'));?></a>
</div>
