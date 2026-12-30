<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.14 — local usage statistics: one snapshot row per day, running totals.
 *
 * The point is IMPACT SIZING. A vendor recommendation saying "visitors keep asking for X" means
 * something different on a store doing three configurations a week than on one doing three
 * hundred a day - and the shop itself has no at-a-glance record of how much it is used either.
 * This table is that record: a daily snapshot of RUNNING TOTALS (users, cart positions, orders,
 * conversations, turns, products), written idempotently by the analysis sweep and before every
 * vendor relay.
 *
 * Running totals rather than per-day deltas on purpose: totals are robust against any later
 * pruning question (a delta between two snapshot dates is always computable, the reverse is
 * not), and a missed day costs nothing - the next snapshot simply carries the current totals.
 *
 * (Numbered against every live branch on 2026-08-15 - 3.8.13, this branch, was the highest
 * anywhere. Check again at landing time.)
 *
 * @see ConfigboxUsageStatsHelper
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_usage_stats') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_usage_stats` (
		`stat_date` DATE NOT NULL,
		`users_total` INT UNSIGNED NOT NULL DEFAULT 0,
		`cart_positions_total` INT UNSIGNED NOT NULL DEFAULT 0,
		`orders_total` INT UNSIGNED NOT NULL DEFAULT 0,
		`conversations_total` INT UNSIGNED NOT NULL DEFAULT 0,
		`turns_total` INT UNSIGNED NOT NULL DEFAULT 0,
		`products_total` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`stat_date`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}
