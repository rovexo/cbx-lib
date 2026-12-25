<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The data protection requests carried out for the person so far (#__configbox_privacy_requests).
 *
 * @var ConfigboxViewAdminprivacycard $this
 */
if (!$this->requests) {
	return;
}
?>
<h3 class="h6 mt-3"><?php echo KText::_('PRIVACY_REQUESTS_TITLE', 'Requests carried out');?></h3>
<ul class="list-unstyled small mb-2 cb-privacy-requests">
	<?php foreach ($this->requests as $request) { ?>
		<li class="mb-1 cb-privacy-request" data-kind="<?php echo hsc($request->kind);?>">
			<strong><?php echo hsc(KenedoTimeHelper::getFormatted($request->done_at));?></strong>
			<?php echo hsc(isset($this->requestKindLabels[$request->kind]) ? $this->requestKindLabels[$request->kind] : $request->kind);?>
			<?php if ((string) $request->done_by_name !== '') { ?>
				<span class="text-body-secondary">· <?php echo hsc(sprintf(KText::_('PRIVACY_REQUEST_BY', 'by %s'), $request->done_by_name));?></span>
			<?php } ?>
			<?php if ((string) $request->reference !== '') { ?>
				<span class="text-body-secondary">· <?php echo hsc($request->reference);?></span>
			<?php } ?>
		</li>
	<?php } ?>
</ul>
