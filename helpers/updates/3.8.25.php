<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Makes every VALUE column of `#__configbox_config_ai` NULLABLE, so the settings form can be saved.
 *
 * THE BUG. `KenedoProperty::store()` writes a `storeExternally` property by converting an absent or
 * empty value to SQL `NULL`, and says so itself: *"External columns are nullable by convention (the
 * side tables declare NULL DEFAULT NULL throughout), and the '' a form posts for an untouched
 * control means 'no value'."* `#__configbox_config_ai` never followed that convention — 3.7.6
 * created it with `NOT NULL DEFAULT ''` throughout and 3.7.7, 3.8.8.1 and 3.8.11 added more columns
 * the same way. So saving the settings is refused outright the moment ANY AI field is empty:
 *
 *     Storing a record of model "ConfigboxModelConfig": Column 'ai_api_key' cannot be null
 *
 * On a store that has never configured the assistant, most of those fields ARE empty — so the whole
 * settings form, AI-related or not, could not be saved at all. It fails one column at a time, so the
 * message names whichever empty column is reached first and reads as though that single field were
 * at fault. It is not: it is every empty column in the table.
 *
 * A `DEFAULT` does not help. A default applies when a column is OMITTED from the statement, and
 * store() names the column and passes NULL explicitly.
 *
 * Reported from a live store on 2026-08-31, where three save attempts produced three different
 * column names in the log and the cause looked field-specific for exactly that reason.
 *
 * WHY A REPAIR SCRIPT AND NOT JUST THE DDL. The four scripts above now declare these columns NULL,
 * which keeps NEW installs clean; this script is what repairs the installs that already ran them.
 * Same split as 3.8.3 did for the charset trap in those same scripts.
 *
 * DRIVEN FROM THE TABLE rather than a hardcoded column list, deliberately: the AI feature set has
 * grown a column at a time across four releases, and a list would go stale the next time it does.
 * Anything added later in the same shape is repaired the next time this runs.
 *
 * NOT touched: `config_id`. That is the side table's KEY — legitimately NOT NULL. The rule is about
 * a property side table's VALUE columns.
 *
 * Each column keeps its existing type and DEFAULT, so a store that HAS configured the assistant
 * keeps its fallbacks. The charset is respelled from the TARGET_* constants on textual columns:
 * a `MODIFY` with no CHARACTER SET clause re-derives it from the TABLE default, which is precisely
 * how a column drifts onto a server-dependent collation (the trap 3.8.3 exists to clean up).
 *
 * Idempotent: columns already nullable are skipped, so a conforming install is a no-op.
 *
 * @see KenedoProperty::store()   the '' -> NULL conversion this depends on
 * @see 3.7.6                     the CREATE TABLE this repairs
 * @see 3.8.3                     the same fix-the-script-plus-repair-the-installs split
 */

$db = KenedoPlatform::getDb();

$table = '#__configbox_config_ai';
$keyColumn = 'config_id';

if (ConfigboxUpdateHelper::tableFieldExists($table, $keyColumn) == false) {
	// The table does not exist yet on this install. 3.7.6 creates it already-nullable.
	return;
}

$charset = ' CHARACTER SET ' . ConfigboxUpdateHelper::TARGET_CHARSET
		 . ' COLLATE ' . ConfigboxUpdateHelper::TARGET_COLLATION;

// Only these take a CHARACTER SET clause; a numeric or date column must not carry one.
$textualTypes = array('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'enum', 'set');

// A TEXT-family column cannot carry a literal DEFAULT.
$noDefaultTypes = array('text', 'tinytext', 'mediumtext', 'longtext');

$db->setQuery("SHOW COLUMNS FROM `" . $table . "`");
$columns = $db->loadObjectList();

if (!$columns) {
	return;
}

foreach ($columns as $column) {

	if ($column->Field === $keyColumn) {
		continue;
	}

	if ($column->Null === 'YES') {
		continue;
	}

	$baseType = strtolower(preg_replace('/\(.*$/', '', $column->Type));

	$definition = $column->Type;

	if (in_array($baseType, $textualTypes, true)) {
		$definition .= $charset;
	}

	$definition .= ' NULL';

	if ($column->Default !== null && !in_array($baseType, $noDefaultTypes, true)) {
		$definition .= " DEFAULT '" . $db->getEscaped($column->Default) . "'";
	}

	$db->setQuery("ALTER TABLE `" . $table . "` MODIFY `" . $column->Field . "` " . $definition);
	$db->query();

}
