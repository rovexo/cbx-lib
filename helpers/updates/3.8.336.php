<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.336 - The deal stages get their titles in every active language.
 *
 *   3.8.250 and 3.8.275 wrote the default stages' titles for the languages ConfigBox has a language pack for.
 *   A store that runs in another one had stages without a name: en-US (what Magento starts with), de-AT, ...
 *   Each active language without a title gets the one of the same language (en-US from en-GB), else the store's
 *   default language's, else the English one. Titles that are there stay.
 *
 *   A language made active later needs no migration: Commerce2DealService::pickTitle() chooses the same way
 *   where the titles are read.
 *
 * Idempotent: only missing titles are written.
 */

if (ConfigboxUpdateHelper::tableExists('#__cbx_deal_stage') == false) {
	return;
}

KLog::log('3.8.336: missing deal-stage titles added: '.Commerce2DealService::addMissingTitles().'.', 'info');
