<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.97 - Time zones: everything stored in UTC, everything shown in the reader's zone.
 *
 * 1. Columns for the reader's zone: the customer's own choice (`configbox_users`.`timezone`, and the order's copies of
 *    the customer, country and state records), the zone of a
 *    country and of a state (the store's map, edited in the Countries and States forms) and the store's default
 *    zone (`configbox_config`.`timezone_default`; empty = the platform site's zone).
 * 2. The states of countries with several zones get their built-in zone (ConfigboxTimeZoneHelper::
 *    getBuiltInStateZones()) - only where the store has not set one.
 * 3. The customer field "Time zone" (shown on the checkout, quotation and profile forms like "Preferred
 *    language"; admins switch it off under Customer fields).
 * 4. Times that were written in the SERVER's zone, converted to UTC - once (sysvar marker
 *    `utc_conversion_3_8_97`). Only columns whose every writer wrote server time until now:
 *    - PHP date() writers (the php.ini zone): payments (`created`, `updated`, `settled_at`), payment events
 *      (`occurred`), `cbcheckout_order_records`.`tracking_fired_at`, the chat advisor's conversations
 *      (`created_at`, `updated_at`, `lessons_learned_at`), its turns except the agent journal's (surface 'mcp'
 *      was written in UTC from the start), recommendations (`first_seen_at`, `created_at`), evidence
 *      (`created_at`), outreach (`sent_at`).
 *    - MySQL NOW() writers (the MySQL server's zone): conversations' `reconciled_at`, notes' `created_at`, the
 *      vendor relay log (`created_at`, `sent_at`).
 *    - Both: recommendations' `last_evidenced_at`, `updated_at`, `status_changed_at`, `relayed_at` (a copy of
 *      `updated_at`, else NOW()).
 *    The PHP zone is date_default_timezone_get() of the process running this script. The MySQL zone counts as
 *    the same zone only when MySQL converts four sample times of the year exactly like PHP does; otherwise the
 *    NOW() and mixed columns are left as they are (logged). When the PHP zone is UTC (WordPress and Magento
 *    force it) the date() columns already are UTC and nothing is shifted.
 *    Everything else ConfigBox writes was UTC already (KenedoTimeHelper, gmdate, UTC_TIMESTAMP).
 */

$db = KenedoPlatform::getDb();

// 1. Columns

$columns = array(
	'#__configbox_users'     => 'timezone',
	'#__configbox_countries' => 'timezone',
	'#__configbox_states'    => 'timezone',
	'#__configbox_config'    => 'timezone_default',
	// The order's copies of the customer, country and state records (ConfigboxUserHelper::setOrderAddress() and
	// storeOrderCountryData()/storeOrderStateData() insert the whole record)
	'#__cbcheckout_order_users'     => 'timezone',
	'#__cbcheckout_order_countries' => 'timezone',
	'#__cbcheckout_order_states'    => 'timezone',
);

foreach ($columns as $table => $column) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `".$column."` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
		$db->query();
	}
}

// 2. Built-in zones for states of multi-zone countries

if (ConfigboxUpdateHelper::tableExists('#__configbox_states') && ConfigboxUpdateHelper::tableExists('#__configbox_countries')) {

	$builtIn = ConfigboxTimeZoneHelper::getBuiltInStateZones();

	$db->setPreparedQuery("
		SELECT s.`id`, s.`iso_code`, s.`name`, c.`country_2_code`
		FROM `#__configbox_states` AS s
		INNER JOIN `#__configbox_countries` AS c ON c.`id` = s.`country_id`
		WHERE (s.`timezone` IS NULL OR s.`timezone` = '') AND c.`country_2_code` IN (:codes)", array('codes' => array_keys($builtIn)));
	$states = $db->loadObjectList();

	foreach ((array) $states as $state) {
		$zone = ConfigboxTimeZoneHelper::getBuiltInZoneForState((string) $state->country_2_code, (string) $state->iso_code, (string) $state->name);
		if ($zone !== '') {
			$db->setPreparedQuery("UPDATE `#__configbox_states` SET `timezone` = :zone WHERE `id` = :id", array('zone' => $zone, 'id' => (int) $state->id));
			$db->query();
		}
	}
}

// 3. The customer field

if (ConfigboxUpdateHelper::tableExists('#__configbox_user_field_definitions')) {
	$db->setQuery("SELECT COUNT(*) FROM `#__configbox_user_field_definitions` WHERE `field_name` = 'timezone'");
	if ((int) $db->loadResult() === 0) {
		$db->setQuery("
			INSERT INTO `#__configbox_user_field_definitions`
			(`field_name`, `show_checkout`, `require_checkout`, `show_quotation`, `require_quotation`, `show_saveorder`, `require_saveorder`, `show_profile`, `require_profile`, `validation_browser`, `validation_server`)
			VALUES ('timezone', '1', '0', '1', '0', '0', '0', '1', '0', '', '')");
		$db->query();
	}
}

// 4. Server-time columns to UTC, once

// Progress is kept per column in the sysvar `utc_conversion_3_8_97_columns`, written in the same transaction as
// the column's rows - a run that dies halfway resumes without shifting a column twice.
if (ConfigboxSystemVars::getVar('utc_conversion_3_8_97') === null) {

	$doneColumns = json_decode((string) ConfigboxSystemVars::getVar('utc_conversion_3_8_97_columns'), true);
	if (!is_array($doneColumns)) {
		$doneColumns = array();
	}

	$phpZoneName = date_default_timezone_get();
	$phpZone = new DateTimeZone($phpZoneName);
	$utc = new DateTimeZone('UTC');

	$phpIsUtc = ($phpZone->getOffset(new DateTime('2026-01-15 12:00:00', $utc)) === 0 && $phpZone->getOffset(new DateTime('2026-07-15 12:00:00', $utc)) === 0);

	// Does MySQL's own zone (the connection runs at +00:00 now; NOW() used to run at the global zone) convert
	// like PHP's? Four times of the year catch a zone with another summer time rule.
	$mysqlLikePhp = true;
	$mysqlIsUtc = true;
	foreach (array('2025-01-15 12:00:00', '2025-04-15 12:00:00', '2025-07-15 12:00:00', '2025-10-30 12:00:00') as $sample) {
		// Plain query: in a prepared one the ':00' of the offset would read as a placeholder
		$db->setQuery("SELECT CONVERT_TZ('".$db->getEscaped($sample)."', '+00:00', @@global.time_zone)");
		$mysqlLocal = (string) $db->loadResult();
		$phpLocal = (new DateTime($sample, $utc))->setTimezone($phpZone)->format('Y-m-d H:i:s');
		if ($mysqlLocal !== $phpLocal) {
			$mysqlLikePhp = false;
		}
		if ($mysqlLocal !== $sample) {
			$mysqlIsUtc = false;
		}
	}

	// table => [column, writers ('php', 'mysql', 'both'), extra WHERE]
	$targets = array(
		array('#__configbox_payments', 'created', 'php', ''),
		array('#__configbox_payments', 'updated', 'php', ''),
		array('#__configbox_payments', 'settled_at', 'php', ''),
		array('#__configbox_payment_events', 'occurred', 'php', ''),
		array('#__cbcheckout_order_records', 'tracking_fired_at', 'php', ''),
		array('#__configbox_chat_conversations', 'created_at', 'php', ''),
		array('#__configbox_chat_conversations', 'updated_at', 'php', ''),
		array('#__configbox_chat_conversations', 'lessons_learned_at', 'php', ''),
		array('#__configbox_chat_conversations', 'reconciled_at', 'mysql', ''),
		array('#__configbox_chat_turns', 'created_at', 'php', "(`surface` IS NULL OR `surface` <> 'mcp')"),
		array('#__configbox_chat_recommendations', 'first_seen_at', 'php', ''),
		array('#__configbox_chat_recommendations', 'created_at', 'php', ''),
		array('#__configbox_chat_recommendations', 'last_evidenced_at', 'both', ''),
		array('#__configbox_chat_recommendations', 'updated_at', 'both', ''),
		array('#__configbox_chat_recommendations', 'status_changed_at', 'both', ''),
		array('#__configbox_chat_recommendations', 'relayed_at', 'both', ''),
		array('#__configbox_chat_recommendation_evidence', 'created_at', 'php', ''),
		array('#__configbox_chat_recommendation_notes', 'created_at', 'mysql', ''),
		array('#__configbox_chat_outreach', 'sent_at', 'php', ''),
		array('#__configbox_chat_recommendation_relays', 'created_at', 'mysql', ''),
		array('#__configbox_chat_recommendation_relays', 'sent_at', 'mysql', ''),
	);

	$report = array();

	foreach ($targets as $target) {

		list($table, $column, $writers, $where) = $target;

		if (!ConfigboxUpdateHelper::tableExists($table) || !ConfigboxUpdateHelper::tableFieldExists($table, $column)) {
			continue;
		}

		// Without '#__': setVar()'s query would turn the placeholder inside the value into the real prefix
		$key = substr($table, 3).'.'.$column;

		if (in_array($key, $doneColumns, true)) {
			$report[] = $table.'.'.$column.': converted in an earlier run';
			continue;
		}

		// Already UTC: nothing to do
		if (($writers === 'php' && $phpIsUtc) || ($writers === 'mysql' && $mysqlIsUtc) || ($writers === 'both' && $phpIsUtc && $mysqlIsUtc)) {
			$report[] = $table.'.'.$column.': already UTC';
			continue;
		}

		// Written in a zone we cannot be sure of: leave it
		if ($writers !== 'php' && !$mysqlLikePhp) {
			$report[] = $table.'.'.$column.': left as it is (MySQL and PHP zones differ)';
			continue;
		}

		$db->setQuery("SELECT `id`, `".$column."` AS v FROM `".$table."` WHERE `".$column."` IS NOT NULL".($where ? " AND ".$where : ""));
		$rows = $db->loadObjectList();

		$map = array();
		foreach ((array) $rows as $row) {
			$value = (string) $row->v;
			if ($value === '' || strpos($value, '0000-00-00') === 0) {
				continue;
			}
			$hasFraction = (strpos($value, '.') !== false);
			try {
				$time = new DateTime($value, $phpZone);
			}
			catch (Exception $e) {
				continue;
			}
			$time->setTimezone($utc);
			$map[(int) $row->id] = $time->format($hasFraction ? 'Y-m-d H:i:s.v' : 'Y-m-d H:i:s');
		}

		$db->startTransaction();
		try {
			foreach (array_chunk($map, 500, true) as $chunk) {
				$cases = array();
				foreach ($chunk as $id => $value) {
					$cases[] = "WHEN ".(int) $id." THEN '".$db->getEscaped($value)."'";
				}
				$db->setQuery("UPDATE `".$table."` SET `".$column."` = CASE `id` ".implode(' ', $cases)." ELSE `".$column."` END WHERE `id` IN (".implode(',', array_keys($chunk)).")");
				$db->query();
			}
			$doneColumns[] = $key;
			ConfigboxSystemVars::setVar('utc_conversion_3_8_97_columns', json_encode($doneColumns));
			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		$report[] = $table.'.'.$column.': '.count($map).' converted from '.$phpZoneName;
	}

	ConfigboxSystemVars::setVar('utc_conversion_3_8_97', json_encode(array('zone' => $phpZoneName, 'mysqlLikePhp' => $mysqlLikePhp, 'columns' => $report)));
	KLog::log('3.8.97 UTC conversion ('.$phpZoneName.'): '.implode('; ', $report), 'upgrade');
}
