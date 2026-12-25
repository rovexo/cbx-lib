<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Under the table: which events of how many, and how long they are kept.
 *
 * @var $this ConfigboxViewAdmintrackingevents
 */
if (!$this->records) {
	return;
}
$from = (int) $this->paginationInfo['start'] + 1;
$to = (int) $this->paginationInfo['start'] + count($this->records);
?>
<p class="small text-body-secondary mt-2 mb-0 cb-tracking-footer">
	<span><?php echo hsc(sprintf(KText::_('STAFF_AUDIT_LIST_SHOWING', 'Showing %1$s–%2$s of %3$s'), $from, $to, (int) $this->listTotalCount));?></span>
	<span>
		<?php echo hsc(($this->retentionDays > 0) ? sprintf(KText::_('TRACKING_LIST_RETENTION', 'Events are kept for %s days, then deleted.'), $this->retentionDays) : KText::_('TRACKING_LIST_NO_RETENTION', 'Events are kept for good.'));?>
		<a href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('TRACKING_LIST_RETENTION_CHANGE', 'Change'));?></a>
	</span>
</p>
