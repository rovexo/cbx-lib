<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In the staff activity list's card, under its title: with recording switched off ($this->recordingEnabled) a warning
 * with the way to the setting ($this->urlSettings). Nothing while recording is on. "Nothing recorded yet" stands in
 * place of the table instead (part 'listempty'). Override alone: templates/adminstaffaudit/notice.php.
 *
 * @var $this ConfigboxViewAdminstaffaudit
 */
if ($this->recordingEnabled) {
	return;
}
?>
<p class="alert alert-warning cb-staff-audit-off" role="note">
	<?php echo hsc(KText::_('STAFF_AUDIT_OFF', 'Recording is switched off.'));?>
	<a class="alert-link" href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('STAFF_AUDIT_OFF_LINK', 'Turn it on under Settings › Data protection.'));?></a>
</p>
