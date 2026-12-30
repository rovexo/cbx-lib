<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Brings the phone numbers a store already has into the one form (ConfigboxPhoneHelper): migration 3.8.335.
 *
 *  - A number with its country code is written the common way.
 *  - One without gets the code of its own address's country; where that says none, of the country the person
 *    has elsewhere (ConfigboxPhoneHelper::getPartyCountryCode(), getUserCountryCode()). The store's own numbers
 *    and its regional sales managers' go by the store's country.
 *  - With no country anywhere, and where there is no number in the text, it stays exactly as it is.
 *
 * An assumed code can be wrong (a German mobile number with an Austrian address). So the text from before is
 * kept in #__cbx_phone_assumption for KEEP_DAYS. It goes with the record it belongs to (foreign keys), and
 * ConfigboxModelCleanup drops what is past its time. docs/technical/com_configbox_phone_numbers.md has the
 * statement that puts numbers back.
 *
 * Quotes and orders are left alone: the address in them is the one they were made with.
 */
class ConfigboxPhoneUpgradeHelper {

	/** How long the text from before is kept for a number that got an assumed country code. */
	const KEEP_DAYS = 90;

	const TABLE = '#__cbx_phone_assumption';

	/** Rows read at a time: a store can have a few hundred thousand customers. */
	const BATCH = 1000;

	/**
	 * @param bool $dryRun true: count only, write nothing
	 * @return array[] "table.column" => counts: formatted (had its code, written the common way), fine (had its
	 *                 code and the common form), own (code of its own address's country), elsewhere (code of a
	 *                 country found elsewhere), noCountry (a number, but no country known), noNumber,
	 *                 tooLong (no room for the country code in the column, left as it is)
	 */
	public static function run($dryRun = false) {

		$db = KenedoPlatform::getDb();
		$report = array();

		if (!$dryRun) {
			static::createTable();
		}

		foreach (static::getSources() as $table => $source) {

			if (ConfigboxUpdateHelper::tableExists($table) == false) {
				continue;
			}

			foreach ($source['columns'] as $column => $countrySql) {

				if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
					continue;
				}

				$counts = array('formatted' => 0, 'fine' => 0, 'own' => 0, 'elsewhere' => 0, 'noCountry' => 0, 'noNumber' => 0, 'tooLong' => 0);
				$lastId = 0;
				$maxLength = static::getColumnLength($table, $column);

				do {
					$db->setQuery("SELECT t.`id`, t.`".$column."` AS `number`, ".$countrySql." AS `country`, ".$source['person']." AS `person` FROM `".$table."` AS t
						WHERE t.`id` > ".$lastId." AND t.`".$column."` <> '' ORDER BY t.`id` LIMIT ".static::BATCH);
					$rows = (array) $db->loadObjectList();

					foreach ($rows as $row) {

						$lastId = (int) $row->id;
						$old = (string) $row->number;
						$country = (string) $row->country;
						$parts = ConfigboxPhoneHelper::parse($old, $country);
						$from = 'own';

						if ($parts === null && ConfigboxPhoneHelper::needsCountryCode($old) && $source['finder']) {
							$country = call_user_func($source['finder'], (int) $row->person);
							$parts = ConfigboxPhoneHelper::parse($old, $country);
							$from = 'elsewhere';
						}

						if ($parts === null) {
							$counts[ConfigboxPhoneHelper::needsCountryCode($old) ? 'noCountry' : 'noNumber']++;
							continue;
						}

						$new = ConfigboxPhoneHelper::normalize($old, $country);

						// Two numbers and a note may not leave room for the country code: a text cut off, or an
						// upgrade that stops here, is worse than a number without it
						if ($maxLength && mb_strlen($new) > $maxLength) {
							$counts['tooLong']++;
							continue;
						}

						$counts[$parts['assumed'] ? $from : (($new === $old) ? 'fine' : 'formatted')]++;

						if ($dryRun || $new === $old) {
							continue;
						}

						// The old text first: a run that stops in between must not lose it
						if ($parts['assumed'] && $source['key']) {
							$db->setPreparedQuery("INSERT INTO `".static::TABLE."` (`".$source['key']."`, `column_name`, `old_value`, `new_value`, `created_at`) VALUES (:id, :col, :old, :new, :now)", array(
								'id' => $lastId, 'col' => $column, 'old' => $old, 'new' => $new, 'now' => KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'),
							));
							$db->query();
						}
						$db->setPreparedQuery("UPDATE `".$table."` SET `".$column."` = :number WHERE `id` = :id", array('number' => $new, 'id' => $lastId));
						$db->query();
					}
				} while (count($rows) === static::BATCH);

				// The report names a table as it always did: by the old name of a renamed table
				$report[\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\TableNames::class)->toOld(str_replace('#__', '', $table)).'.'.$column] = $counts;
			}
		}

		return $report;
	}

	/** @return int how many characters the column takes, 0 where it has no limit of its own */
	protected static function getColumnLength($table, $column) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SHOW COLUMNS FROM `".$table."` LIKE '".$db->getEscaped($column)."'");
		$field = $db->loadObject();
		return ($field && preg_match('/^varchar\((\d+)\)/i', $field->Type, $match)) ? (int) $match[1] : 0;
	}

	/** @return array[] table => columns (phone column => SQL for its own country, the row is `t`), person (SQL), finder (person id => ISO code), key (column of TABLE that names the record) */
	protected static function getSources() {

		$countryById = "(SELECT c.`country_2_code` FROM `#__cbx_countries` AS c WHERE c.`id` = t.`%s`)";
		$store = "'".KenedoPlatform::getDb()->getEscaped(ConfigboxPhoneHelper::getStoreCountryCode())."'";
		$party = array('ConfigboxPhoneHelper', 'getPartyCountryCode');

		return array(
			'#__cbx_address' => array('columns' => array('phone' => "t.`country_code`"), 'person' => "t.`party_id`", 'finder' => $party, 'key' => 'address_id'),
			'#__cbx_party' => array('columns' => array('phone' => "''"), 'person' => "t.`id`", 'finder' => $party, 'key' => 'party_id'),
			'#__cbx_company' => array('columns' => array('company_phone' => "t.`country_code`"), 'person' => "t.`party_id`", 'finder' => $party, 'key' => 'company_id'),
			'#__cbx_users' => array('columns' => array('billing_phone' => sprintf($countryById, 'billing_country_id'), 'shipping_phone' => sprintf($countryById, 'shipping_country_id')),
				'person' => "t.`id`", 'finder' => array('ConfigboxPhoneHelper', 'getUserCountryCode'), 'key' => 'user_id'),
			'#__cbx_regional_sales_manager' => array('columns' => array('phone' => $store), 'person' => "0", 'finder' => null, 'key' => 'manager_id'),
			// The store's own three numbers: no personal data, and all on one form
			'#__cbx_shopdata' => array('columns' => array('shopphonesales' => sprintf($countryById, 'country_id'), 'shopphonesupport' => sprintf($countryById, 'country_id'), 'shopfax' => sprintf($countryById, 'country_id')),
				'person' => "0", 'finder' => null, 'key' => null),
		);
	}

	/** One nullable key per kind of record, so that deleting the record deletes the old text with it. */
	protected static function createTable() {

		if (ConfigboxUpdateHelper::tableExists(static::TABLE)) {
			return;
		}

		$columns = array();
		$keys = array();

		foreach (static::getSources() as $table => $source) {
			if (!$source['key'] || ConfigboxUpdateHelper::tableExists($table) == false) {
				continue;
			}
			$columns[] = "`".$source['key']."` INT UNSIGNED NULL DEFAULT NULL";
			$keys[] = "KEY `idx_phone_assumption_".$source['key']."` (`".$source['key']."`)";
			$keys[] = "FOREIGN KEY (`".$source['key']."`) REFERENCES `".$table."` (`id`) ON DELETE CASCADE ON UPDATE CASCADE";
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("CREATE TABLE IF NOT EXISTS `".static::TABLE."` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			".implode(",\n\t\t\t", $columns).",
			`column_name` VARCHAR(64) NOT NULL,
			`old_value` VARCHAR(255) NOT NULL,
			`new_value` VARCHAR(255) NOT NULL,
			`created_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			KEY `idx_phone_assumption_created` (`created_at`),
			".implode(",\n\t\t\t", $keys)."
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$db->query();
	}

	/**
	 * Drops the old texts that are past their time (ConfigboxModelCleanup).
	 *
	 * @return int how many
	 */
	public static function prune() {

		if (ConfigboxUpdateHelper::tableExists(static::TABLE) == false) {
			return 0;
		}

		$where = " FROM `".static::TABLE."` WHERE `created_at` < :before";
		$params = array('before' => KenedoTimeHelper::getFormattedOnly('-'.static::KEEP_DAYS.' days', 'datetime'));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*)".$where, $params);
		$count = (int) $db->loadResult();

		if ($count) {
			$db->setPreparedQuery("DELETE".$where, $params);
			$db->query();
		}

		return $count;
	}

}
