<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.27 - an answer says whether its price is static or calculated.
 *
 * The answer form showed the static prices and the price calculations side by side, in two groups,
 * and the engine ran the calculation whenever one was set. `price_calculated` makes that choice
 * explicit: 0 prices the answer with `price` / `price_recurring` and their group overrides, 1 with
 * `calcmodel` / `calcmodel_recurring` and their calculation overrides. The form shows one set, the
 * pricing cache reads one set (ConfigboxCacheHelper::writePricingCache).
 *
 * Existing answers keep pricing the way they did: one with a calculation set becomes calculated,
 * every other one stays static. The backfill runs only together with adding the column - on a
 * re-run it must not flip an answer the admin has since switched to static.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_answers', 'price_calculated') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_answers` ADD `price_calculated` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `price_recurring_calculation_overrides`");
	$db->query();

	$db->setQuery("
		UPDATE `#__configbox_answers`
		SET `price_calculated` = 1
		WHERE (`calcmodel` IS NOT NULL AND `calcmodel` <> 0)
		   OR (`calcmodel_recurring` IS NOT NULL AND `calcmodel_recurring` <> 0)");
	$db->query();

	KLog::log('3.8.27: added answers.price_calculated and marked every answer with a price calculation as calculated.', 'upgrade_errors');

}
