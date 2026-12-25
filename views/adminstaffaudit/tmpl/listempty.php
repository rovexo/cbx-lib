<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In place of the staff activity table when it has no entries (KenedoView::getListEmptyHtml()): with recording on and
 * no filter "Nothing recorded yet" and what will appear; with recording off nothing here (part 'notice' says it above);
 * with filters the list's usual "Nothing matches these filters." and the reset.
 * Override alone: templates/adminstaffaudit/listempty.php.
 *
 * @var $this ConfigboxViewAdminstaffaudit
 */
if ($this->listEmptyFiltered) {
	echo KenedoViewHelper::getEmptyListHtml(true, $this->listEmptyResetUrl);
	return;
}
if (!$this->recordingEnabled) {
	return;
}
?>
<div class="card cb-staff-audit-empty">
	<div class="card-body">
		<p class="fw-semibold mb-1"><?php echo hsc(KText::_('STAFF_AUDIT_EMPTY_TITLE', 'Nothing recorded yet'));?></p>
		<p class="text-body-secondary mb-0"><?php echo hsc(KText::_('STAFF_AUDIT_EMPTY_TEXT', 'Recording is on. Entries appear when someone in your team opens a customer, an order or a quote.'));?></p>
	</div>
</div>
