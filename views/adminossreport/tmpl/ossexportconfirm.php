<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The confirmation a download of a provisional return asks for (ConfigboxTaxReport::ossReport() ->provisional), naming
 * the currencies that are converted at the latest rate. Hidden until an export button is clicked; the module
 * configbox/adminOssReport shows it, and "Download anyway" fetches the file with confirm_provisional=1 (the server
 * refuses a provisional download without it). The file name then ends in "-provisional".
 *
 * Hooks: [data-cb-oss-export-confirm], its buttons [data-cb-oss-export-confirmed] and [data-cb-oss-export-cancel].
 *
 * @var $this ConfigboxViewAdminossreport
 */
$report = $this->report;
if (empty($report->provisional) || !$this->exportFormats) {
	return;
}
?>
<div class="alert alert-warning cb-ossreport-export-confirm" data-cb-oss-export-confirm role="alertdialog" aria-labelledby="cb-ossreport-export-confirm-text" hidden>
	<p id="cb-ossreport-export-confirm-text"><?php echo hsc(sprintf(KText::_('OSS_PROVISIONAL_EXPORT_CONFIRM', 'This file is provisional: %s are converted at the latest ECB rate, not the rate of the quarter\'s last day. Do not file it. Download it anyway?'), ConfigboxTaxReport::provisionalCurrencies($report)));?></p>
	<button type="button" class="btn btn-warning" data-cb-oss-export-confirmed><?php echo hsc(KText::_('OSS_PROVISIONAL_EXPORT_YES', 'Download anyway'));?></button>
	<button type="button" class="btn btn-outline-secondary" data-cb-oss-export-cancel><?php echo hsc(KText::_('OSS_PROVISIONAL_EXPORT_NO', 'Cancel'));?></button>
</div>
