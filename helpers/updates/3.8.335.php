<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.335 - phone numbers are written one way: "+43 1 555 0116" (ConfigboxPhoneHelper).
 *
 * Brings the numbers there are into that form, with the country code of the person's country where a number has
 * none: ConfigboxPhoneUpgradeHelper has the rules. Creates #__cbx_phone_assumption, which keeps the text from
 * before for the numbers whose code was assumed. No other column changes. Running it again writes nothing.
 * The log gets counts, no numbers.
 */

foreach (ConfigboxPhoneUpgradeHelper::run() as $column => $counts) {
	if (array_sum($counts)) {
		KLog::log('Phone numbers in '.$column.': '.$counts['fine'].' as they should be, '.$counts['formatted'].' rewritten, country code assumed for '.$counts['own'].' from their own address and for '
			.$counts['elsewhere'].' from elsewhere, '.$counts['noCountry'].' left without one (no country known), '.$counts['noNumber'].' without a number, '.$counts['tooLong'].' left as they are because the country code does not fit the column.', 'upgrade');
	}
}

// Customer and store records are cached
ConfigboxCacheHelper::purgeCache();
