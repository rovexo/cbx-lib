<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The downloads of the One-Stop Shop return, one button per file format (ConfigboxOssExportFormatRegistry: csv, bzst
 * and a store's own), in the period row of part oss. Each button carries its idle and busy label; the module
 * configbox/adminOssReport fetches the file, shows the busy state meanwhile and hands the file to the browser.
 * What a format is for (getDescription()) follows in part ossexportnotes, below the row.
 *
 * Hooks: [data-cb-oss-export="<key>"]; the CSV keeps .cb-ossreport-csv and [data-cb-oss-csv].
 *
 * @var $this ConfigboxViewAdminossreport
 */
if (!$this->exportFormats) {
	return;
}
?>
<span class="cb-ossreport-exports" data-cb-oss-exports>
	<?php foreach ($this->exportFormats as $key => $format) { ?>
		<a class="btn btn-outline-secondary cb-ossreport-export-button<?php echo ($key === 'csv') ? ' cb-ossreport-csv' : '';?>" href="<?php echo hsc($this->link('exportOss', array('export_format' => $key)));?>"
			data-cb-oss-export="<?php echo hsc($key);?>"<?php echo ($key === 'csv') ? ' data-cb-oss-csv' : '';?>>
			<span class="cb-ossreport-export-idle"><?php echo hsc($format->getLabel());?></span>
			<span class="cb-ossreport-export-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('OSS_EXPORT_BUSY', 'Exporting…'));?></span>
		</a>
	<?php } ?>
</span>
