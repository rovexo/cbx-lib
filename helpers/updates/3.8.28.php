<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.28 - the recurring price gets a static-or-calculated switch of its own.
 *
 * 3.8.27 introduced `price_calculated` as ONE switch for the one-off and the recurring price, and
 * marked an answer calculated when either calculation was set. The recurring price now has
 * `price_recurring_calculated`, so a flat monthly amount can go with a calculated one-off surcharge
 * and the other way round. Backfilled from `calcmodel_recurring`; and `price_calculated` goes back
 * to reflecting `calcmodel` alone, undoing 3.8.27's over-marking.
 *
 * Both steps run only together with adding the column: on a re-run they must not flip a switch the
 * admin has since set by hand.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_answers', 'price_recurring_calculated') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_answers` ADD `price_recurring_calculated` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `price_calculated`");
	$db->query();

	$db->setQuery("
		UPDATE `#__configbox_answers`
		SET `price_recurring_calculated` = 1
		WHERE `calcmodel_recurring` IS NOT NULL AND `calcmodel_recurring` <> 0");
	$db->query();

	$db->setQuery("
		UPDATE `#__configbox_answers`
		SET `price_calculated` = 0
		WHERE `price_calculated` = 1 AND (`calcmodel` IS NULL OR `calcmodel` = 0)");
	$db->query();

	KLog::log('3.8.28: added answers.price_recurring_calculated (set where a recurring calculation is set) and limited price_calculated to answers with a one-off calculation.', 'upgrade_errors');

}
