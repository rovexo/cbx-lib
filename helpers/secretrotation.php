<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSecretRotation - re-encrypts every stored credential after the site secret changed
 * (`configbox:secrets:rotate`).
 *
 * The encryption key of ConfigboxSecretStore is derived from the site secret (Joomla: `$secret` in
 * configuration.php). Change that secret - because it leaked, or by routine - and every value encrypted
 * with the old one reads as empty: payment methods lose their keys, part sources their passwords. This
 * class finds every `enc:v1:` value in the CBX tables, decrypts it with the key of the OLD secret and
 * encrypts it again with the current one.
 *
 * - **All or nothing.** First every value is checked: it must open with the old key (or already with the
 *   current one - a value saved after the change, or a second run). One that opens with neither stops the
 *   run before anything is written. Then all values are written in one transaction.
 * - **Where it looks.** Every text column of every CBX table (`configbox_*`, `cbcheckout_*`, `cbx_*`):
 *   ini blobs (`key="enc:v1:..."`), plain columns and JSON, where the slashes of the base64 are escaped
 *   (`\/`) - each value is replaced in place, the text around it is left alone.
 * - **What it cannot carry over.** Values derived with deriveKey() are hashes, not encrypted text: sign-in
 *   backup codes stop working (people make new ones), and passkeys registered from now on get another
 *   user handle (existing passkeys keep working - sign-in does not check the handle).
 *
 * @see ConfigboxSecretStore, docs/technical/com_configbox_payment_secrets.md
 */
class ConfigboxSecretRotation {

	/** An encrypted value, also inside JSON (escaped slashes). */
	const TOKEN_PATTERN = '#enc:v1:(?:[A-Za-z0-9+=]|\\\\?/)+#';

	/** The CBX table families, after the prefix. */
	const TABLE_PATTERNS = array('configbox\\_%', 'cbcheckout\\_%', 'cbx\\_%');

	/**
	 * Re-encrypts every value from $oldSecret's key to the current key.
	 *
	 * @param string $oldSecret the site secret before the change
	 * @param bool   $dryRun    check and count only, write nothing
	 * @return array{ok: bool, rotated: int, current: int, failed: int, columns: array, problems: string[]}
	 *   rotated: values that open with the old key (re-encrypted, or would be); current: values already on
	 *   the current key; failed: values that open with neither - nothing is written when there is one;
	 *   columns: "table.column" => number of values; problems: one line per failed column
	 */
	public static function rotate($oldSecret, $dryRun) {

		$oldKey = ConfigboxSecretStore::keyFromSecret((string) $oldSecret);
		$currentKey = ConfigboxSecretStore::keyFromSecret(ConfigboxSecretStore::getCurrentSecret());

		$result = array('ok' => true, 'rotated' => 0, 'current' => 0, 'failed' => 0, 'columns' => array(), 'problems' => array());

		if (hash_equals($oldKey, $currentKey)) {
			$result['ok'] = false;
			$result['problems'][] = 'The old secret is the current one - change the site secret first, then rotate.';
			return $result;
		}

		$db = KenedoPlatform::getDb();
		$replacements = array(); // table => column => [old token => new token]

		foreach (self::getTextColumns() as $column) {

			$table = $column->table_name;
			$name = $column->column_name;

			$db->setQuery("SELECT `".$name."` FROM `".$table."` WHERE `".$name."` LIKE '%enc:v1:%'");
			$values = (array) $db->loadResultList();

			foreach ($values as $value) {
				if (!preg_match_all(self::TOKEN_PATTERN, (string) $value, $matches)) {
					continue;
				}
				foreach ($matches[0] as $token) {

					if (isset($replacements[$table][$name][$token])) {
						continue;
					}

					$escaped = (strpos($token, '\\/') !== false);
					$stored = $escaped ? str_replace('\\/', '/', $token) : $token;

					$plain = ConfigboxSecretStore::decryptWithKey($stored, $oldKey);

					if ($plain === null) {
						if (ConfigboxSecretStore::decryptWithKey($stored, $currentKey) !== null) {
							$result['current']++;
						}
						else {
							$result['failed']++;
							$result['problems'][$table.'.'.$name] = $table.'.'.$name.': a value opens with neither the old nor the current secret.';
						}
						$replacements[$table][$name][$token] = null;
						continue;
					}

					$new = ConfigboxSecretStore::encryptWithKey($plain, $currentKey);
					$replacements[$table][$name][$token] = $escaped ? str_replace('/', '\\/', $new) : $new;
					$result['rotated']++;
					$result['columns'][$table.'.'.$name] = ($result['columns'][$table.'.'.$name] ?? 0) + 1;
				}
			}
		}

		$result['problems'] = array_values($result['problems']);

		if ($result['failed']) {
			$result['ok'] = false;
			return $result;
		}

		if ($dryRun || $result['rotated'] === 0) {
			return $result;
		}

		$db->startTransaction();

		try {
			foreach ($replacements as $table => $columns) {
				foreach ($columns as $name => $tokens) {
					foreach ($tokens as $old => $new) {
						if ($new === null) {
							continue;
						}
						// A token is unique (random nonce): replacing it by text touches nothing else.
						$db->setPreparedQuery("UPDATE `".$table."` SET `".$name."` = REPLACE(`".$name."`, :old, :new) WHERE `".$name."` LIKE :like",
							array('old' => $old, 'new' => $new, 'like' => '%'.addcslashes($old, '%_\\').'%'));
						$db->query();
					}
				}
			}
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		$db->commitTransaction();

		ConfigboxSecretStore::flushKey();
		ConfigboxPaymentSecrets::flushCache();
		ConfigboxCacheHelper::purgeCache();

		KLog::log('Secret rotation: '.$result['rotated'].' stored credentials re-encrypted with the current site secret ('.implode(', ', array_keys($result['columns'])).').', 'info');

		return $result;
	}

	/**
	 * The text columns of the CBX tables.
	 *
	 * @return object[] table_name, column_name
	 */
	public static function getTextColumns() {

		$db = KenedoPlatform::getDb();
		$prefix = addcslashes($db->getPrefix(), '%_\\');

		$likes = array();
		$params = array();
		foreach (self::TABLE_PATTERNS as $i => $pattern) {
			$likes[] = "`TABLE_NAME` LIKE :p".$i;
			$params['p'.$i] = $prefix.$pattern;
		}

		$db->setPreparedQuery("SELECT `TABLE_NAME` AS `table_name`, `COLUMN_NAME` AS `column_name` FROM `information_schema`.`COLUMNS`
			WHERE `TABLE_SCHEMA` = DATABASE() AND `DATA_TYPE` IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext')
			AND (".implode(' OR ', $likes).")
			ORDER BY `TABLE_NAME`, `ORDINAL_POSITION`", $params);

		$columns = (array) $db->loadObjectList();

		// A table that is there under both names of a renamed pair (the table kept for old releases after the
		// rename to cbx_...) is read once: a statement naming the old one reaches the new one, so listing both
		// would count and rewrite every value in it twice.
		$present = array();
		foreach ($columns as $column) {
			$present[strtolower($column->table_name)] = true;
		}

		$tableNames = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\TableNames::class);
		$prefix = strtolower($db->getPrefix());

		foreach ($columns as $i => $column) {
			$name = strtolower($column->table_name);
			if ($prefix !== '' && strpos($name, $prefix) !== 0) {
				continue;
			}
			$bare = substr($name, strlen($prefix));
			$renamed = $tableNames->toNew($bare);
			if ($renamed !== $bare && isset($present[$prefix.strtolower($renamed)])) {
				unset($columns[$i]);
			}
		}

		return array_values($columns);
	}

}
