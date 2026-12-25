<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Download all data": a ZIP with data.json and the uploaded files. configbox/dataDownload sends the request in the
 * background and saves what comes back; while it works it shows .cb-data-download-label-busy in place of
 * .cb-data-download-label-idle, and the note .cb-data-download-busy-note under the button.
 *
 * Not a <form>: the card sits inside the customer screen's own form, and a form inside a form is dropped by the
 * browser. The fields are data-name elements, which the outer form does not post.
 *
 * @var ConfigboxViewAdminprivacycard $this
 */
?>
<div class="cb-privacy-download-form cb-data-download-form" data-action="<?php echo hsc($this->urlDownload);?>" data-text-failed="<?php echo hsc(KText::_('PRIVACY_EXPORT_FAILED', 'The download couldn\'t be prepared. Please try again.'));?>">
	<input type="hidden" data-name="<?php echo hsc(ConfigboxFormTokenHelper::FIELD_NAME);?>" value="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>" />
	<input type="hidden" data-name="<?php echo hsc($this->subjectParam);?>" value="<?php echo (int) $this->subjectId;?>" />
	<button type="button" class="btn btn-sm btn-outline-primary cb-privacy-download cb-data-download-button">
		<span class="spinner-border spinner-border-sm cb-data-download-busy" hidden aria-hidden="true"></span>
		<span class="cb-data-download-label-idle"><span class="fa fa-download me-1" aria-hidden="true"></span><?php echo KText::_('PRIVACY_DOWNLOAD_BUTTON', 'Download all data (ZIP)');?></span>
		<span class="cb-data-download-label-busy" hidden><?php echo KText::_('PRIVACY_DOWNLOAD_BUSY', 'Preparing the ZIP…');?></span>
	</button>
	<p class="small text-body-secondary mt-1 mb-0 cb-data-download-busy-note" hidden><?php echo KText::_('PRIVACY_DOWNLOAD_BUSY_HINT', 'Up to a minute for customers with many files; the download starts by itself.');?></p>
	<div class="small text-danger mt-1 cb-data-download-problem" role="alert" hidden></div>
</div>
