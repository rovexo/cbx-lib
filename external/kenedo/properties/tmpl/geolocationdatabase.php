<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The file input has no name: the form must not post the file, configbox/adminGeolocation sends it in pieces.
 *
 * @var $this KenedoPropertyGeolocationdatabase
 */
?>
<div class="cb-geo-db" data-cb-geo-db data-piece-bytes="<?php echo (int) ConfigboxGeolocationDatabase::getPieceBytes();?>"
	data-text-uploading="<?php echo hsc(KText::_('GEOLOCATION_DB_UPLOADING', 'Uploading… %s %'));?>"
	data-text-checking="<?php echo hsc(KText::_('GEOLOCATION_DB_CHECKING', 'Uploaded, checking the file…'));?>"
	data-text-downloading="<?php echo hsc(KText::_('GEOLOCATION_DB_DOWNLOADING', 'Downloading from MaxMind. This can take a few minutes…'));?>"
	data-text-done="<?php echo hsc(KText::_('GEOLOCATION_DB_DONE', 'The new database is in use.'));?>"
	data-text-failed="<?php echo hsc(KText::_('GEOLOCATION_REQUEST_FAILED', 'That did not work. Check your connection and try it again.'));?>">
	<div class="cb-geo-db-state"><?php echo $this->renderState();?></div>
	<div class="cb-geo-db-actions">
		<label class="btn btn-sm btn-outline-secondary cb-geo-db-choose">
			<span><?php echo hsc(KText::_('GEOLOCATION_DB_UPLOAD', 'Upload a file'));?></span>
			<input type="file" class="visually-hidden cb-geo-db-file" accept=".mmdb,.gz,.tgz,.tar">
		</label>
		<button type="button" class="btn btn-sm btn-outline-secondary cb-geo-db-download"><?php echo hsc(KText::_('GEOLOCATION_DB_DOWNLOAD', 'Download from MaxMind'));?></button>
	</div>
	<div class="cb-geo-db-progress" hidden>
		<div class="progress"><div class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="<?php echo hsc(KText::_('GEOLOCATION_DB_UPLOAD', 'Upload a file'));?>"></div></div>
		<div class="cb-geo-db-progress-line"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <span class="cb-geo-db-progress-text" role="status"></span></div>
	</div>
	<div class="cb-geo-db-result" role="status" aria-live="polite"></div>
	<div class="form-text"><?php echo hsc(KText::_('GEOLOCATION_DB_HELP', 'A GeoLite2 or GeoIP2 database, City or Country, as .mmdb or .tar.gz. Downloading needs the account ID and licence key below, uploading does not. Both take effect at once.'));?>
		<?php echo ConfigboxHelpHelper::getArticleLinkHtml('settings/locate-visitors-by-ip-address.md', KText::_('GEOLOCATION_GUIDE', 'How to set it up'), 'maxmind-database-file');?></div>
</div>
