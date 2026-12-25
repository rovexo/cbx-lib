<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The card once the person was anonymised: instead of the inventory and the actions, one line saying when, by whom
 * and with which request reference ($this->getErasure()), and what was kept for the tax records
 * ($this->getKeptOrderCount(), the orders inside "Orders must be kept for (years)").
 *
 * @var ConfigboxViewAdminprivacycard $this
 */
$erasure = $this->getErasure();
if (!$erasure) {
	return;
}
$kept = $this->getKeptOrderCount();
$facts = array(KenedoTimeHelper::getFormatted($erasure->done_at));
if ((string) $erasure->done_by_name !== '') {
	$facts[0] .= ' '.sprintf(KText::_('PRIVACY_REQUEST_BY', 'by %s'), $erasure->done_by_name);
}
if ((string) $erasure->reference !== '') {
	$facts[] = $erasure->reference;
}
?>
<div class="cb-privacy-done">
	<p class="mb-1 cb-privacy-done-line">
		<span class="badge text-bg-danger cb-privacy-done-badge"><?php echo KText::_('PRIVACY_DONE_BADGE', 'Anonymised');?></span>
		<span class="cb-privacy-done-facts"><?php echo hsc(implode(' · ', $facts));?></span>
	</p>
	<p class="small text-body-secondary mb-0 cb-privacy-done-kept">
		<?php if ($kept === 1) { ?>
			<?php echo hsc(KText::_('PRIVACY_DONE_KEPT_ONE_ORDER', '1 order kept for tax records. Within the retention period it keeps the name and addresses. Everything else was deleted.'));?>
		<?php } elseif ($kept > 1) { ?>
			<?php echo hsc(sprintf(KText::_('PRIVACY_DONE_KEPT_ORDERS', '%d orders kept for tax records. Those within the retention period keep the name and addresses. Everything else was deleted.'), $kept));?>
		<?php } else { ?>
			<?php echo hsc(KText::_('PRIVACY_DONE_NOTHING_KEPT', 'Everything was deleted; no orders had to be kept.'));?>
		<?php } ?>
	</p>
</div>
