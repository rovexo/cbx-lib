<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What is installed. configbox/adminGeolocation replaces it after an upload or download.
 *
 * @var $this KenedoPropertyGeolocationdatabase
 */
$info = ConfigboxGeolocationDatabase::getInfo();

if ($info === null) { ?>
	<span class="cb-geo-db-none"><?php echo hsc(KText::_('GEOLOCATION_DB_NONE', 'No database file yet. Until there is one, visitors are not located.'));?></span>
	<?php
	return;
}

if ($info['problem'] !== '') { ?>
	<div class="alert alert-warning cb-geo-db-problem"><?php echo hsc($info['problem']);?></div>
	<?php
	return;
}
?>
<span class="cb-geo-db-installed" data-database-type="<?php echo hsc($info['type']);?>">
	<span class="fa fa-check-circle" aria-hidden="true"></span>
	<?php echo hsc(sprintf(KText::_('GEOLOCATION_DB_INSTALLED', '%1$s of %2$s, %3$s MB'), $info['type'], ConfigboxDatesHelper::getFormatted(gmdate('Y-m-d', $info['builtAt'])), (string) max(1, (int) round($info['bytes'] / 1048576))));?>
</span>
<?php if ($info['stale']) { ?>
	<div class="alert alert-warning cb-geo-db-stale"><?php echo hsc(sprintf(KText::_('GEOLOCATION_DB_STALE', 'This file is older than %s days. Addresses change hands, and MaxMind\'s licence for GeoLite2 asks you to replace old files. Upload or download a new one.'), ConfigboxGeolocationDatabase::STALE_DAYS));?></div>
<?php } ?>
