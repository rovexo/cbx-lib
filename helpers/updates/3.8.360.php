<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.360 - product and page addresses made before 14 Dec 2026 lost their umlauts and accents: the old way dropped
 * every letter outside A-Z, so "Höhenverstellbarer Schreibtisch" became /hhenverstellbarer-schreibtisch. Such a
 * segment - and only one that is exactly what the old way made of the title, so a segment someone typed stays - gets
 * the one titles give now (/hoehenverstellbarer-schreibtisch); the old word is kept and redirects to the new one
 * (ConfigboxUrlSegmentHelper::renewLegacySegments()). Not on Magento, which has addresses of its own.
 *
 * A second run finds nothing: the renewed segments are no longer the old result.
 */

$renewed = ConfigboxUrlSegmentHelper::renewLegacySegments();

if ($renewed) {
	$lines = array();
	foreach ($renewed as $change) {
		$lines[] = $change[0].' '.$change[1].' '.$change[2].': '.$change[3].' -> '.$change[4];
	}
	KLog::log(count($renewed).' URL segments renewed (letters the old way dropped): '.implode('; ', $lines), 'upgrade');
}
