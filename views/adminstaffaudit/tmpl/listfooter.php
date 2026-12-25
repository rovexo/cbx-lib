<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Under the staff activity table (KenedoView::getListFooterHtml()): which entries of how many are shown, and - when the
 * store keeps them for a limited time ($this->retentionDays, Settings > Data protection) - that older ones go by
 * themselves. Override alone: templates/adminstaffaudit/listfooter.php.
 *
 * @var $this ConfigboxViewAdminstaffaudit
 */
if (!$this->records) {
	return;
}
$from = (int) $this->paginationInfo['start'] + 1;
$to = (int) $this->paginationInfo['start'] + count($this->records);
$parts = array(sprintf(KText::_('STAFF_AUDIT_LIST_SHOWING', 'Showing %1$s–%2$s of %3$s'), $from, $to, (int) $this->listTotalCount));
if ($this->retentionDays > 0) {
	$parts[] = sprintf(KText::_('STAFF_AUDIT_LIST_RETENTION', 'Entries older than %s days are removed automatically.'), $this->retentionDays);
}
?>
<p class="small text-body-secondary mt-2 mb-0 cb-staff-audit-footer"><?php echo hsc(implode(' · ', $parts));?></p>
