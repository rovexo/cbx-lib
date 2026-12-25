<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Under the period row: what each file format is for (ConfigboxOssExportFormat::getDescription()), and where the
 * busy state of a download says that the file comes when it is ready.
 *
 * @var $this ConfigboxViewAdminossreport
 */
$notes = array();
foreach ($this->exportFormats as $key => $format) {
	if ($format->getDescription() !== '') {
		$notes[$key] = $format;
	}
}
?>
<p class="form-text cb-ossreport-export-status" data-cb-oss-export-status role="status" aria-live="polite" hidden><?php echo hsc(KText::_('OSS_EXPORT_BUSY_NOTE', 'The file downloads when it is ready.'));?></p>
<?php foreach ($notes as $key => $format) { ?>
	<p class="form-text cb-ossreport-export-description" data-cb-oss-export-description="<?php echo hsc($key);?>"><strong><?php echo hsc($format->getLabel());?>:</strong> <?php echo hsc($format->getDescription());?></p>
<?php } ?>
