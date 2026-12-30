<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Database\Schema\TableCharsets;
use Rovexo\CbxCore\Framework\Updates\DataFolderAccessRules;
use Rovexo\CbxCore\Framework\Updates\FreshInstall;
use Rovexo\CbxCore\Framework\Updates\SchemaMilestones;
use Rovexo\CbxCore\Framework\Updates\SystemVariablesTable;
use Rovexo\CbxCore\Framework\Updates\UpdateFreeze;
use Rovexo\CbxCore\Framework\Updates\UpdateLock;
use Rovexo\CbxCore\Framework\Updates\UpdateProgress;
use Rovexo\CbxCore\Framework\Updates\Updates;
use Rovexo\CbxCore\Framework\Updates\UpdateScripts;
use Rovexo\CbxCore\Framework\Updates\UpdateStatus;

/**
 * ConfigboxUpdateHelper - the name from before the namespaces: applying update scripts, and the questions a script
 * asks about the schema. Every method forwards to a service; new code asks for that.
 *
 * THIS NAME STAYS THE WAY UPDATE SCRIPTS CALL IT. Every script in helpers/updates/ and in stores' own updates/
 * folders says ConfigboxUpdateHelper::tableExists(), ::tableFieldExists(), ::keyExists(), ::getFkConstraintName(),
 * ::TARGET_CHARSET ... - and a script that has shipped is never edited. Write new scripts the same way.
 *
 * Rovexo\CbxCore\Framework\Database\Schema:
 *   SchemaReader           questions about the schema as it is now (hasTable(), hasColumn(), hasKey(),
 *                          getForeignKeyName(), getColumns(), getKeyNames(), getTableNames() ...). Nothing is
 *                          remembered: a script asks, changes and asks again
 *   TableCharsets          the character set and collation of every table (the two constants below are defined
 *                          from its own), the tables that are not on it, and the repair
 *   SchemaConnection       how these statements reach the database: as text, on the old database class
 * Rovexo\CbxCore\Framework\Updates:
 *   Updates                apply(): the one call that brings the database to the version of the code
 *   UpdateStatus           what is outstanding, without applying anything (get())
 *   UpdateScripts          the scripts of a folder and which of them have not run
 *   UpdateTracks           the two series: the component's scripts and the store's
 *   UpdateFreeze           the stop after a failed script, and clearing it (unblock())
 *   UpdateLock             one process at a time
 *   UpdateProgress         which script is running, and moving a series' version on
 *   FreshInstall           a database without the component gets the baseline
 *   SystemVariablesTable   the one table that has to be there before any update
 *   DataFolderAccessRules  the web server's rules in data/
 *   SchemaMilestones       what a script changed about the meaning of data (the place tax rates)
 *
 * What callers passed (a name as NULL or a number, a flag as 1) is read here as it was, and what comes back is
 * what came back before: TRUE, FALSE or NULL, plain arrays, the objects of SHOW COLUMNS.
 *
 * The protected static $scriptInProgress is gone: UpdateProgress keeps it (getScriptInProgress() still answers).
 * The protected methods are still here for a class that extends this one and calls them; one that REPLACED one
 * of them is no longer asked - a store changes the service instead (a class of the same path under CbxCustom\
 * in <customization>/src/).
 *
 * @see docs/technical/com_configbox_migrations.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxUpdateHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * The character set and collation of ALL ConfigBox tables, for a script's CREATE TABLE:
	 *
	 *   ) ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION
	 *
	 * Defined in one place, TableCharsets, which says why these two.
	 */
	const TARGET_CHARSET = TableCharsets::TARGET_CHARSET;
	const TARGET_COLLATION = TableCharsets::TARGET_COLLATION;

	// ================================================================================================
	// Applying updates
	// ================================================================================================

	/**
	 * Applies what is pending: a fresh install on a database without the component, then every update script that
	 * has not run. Guards itself (nothing pending costs a few reads, one process at a time, a failed script stops
	 * all updates).
	 *
	 * @return string 'done' (update work was applied), 'nothing_pending' (up to date), 'busy' (another process
	 *                holds the update lock and is doing the work right now) or 'frozen' (failed_update_detected is
	 *                set; nothing runs until an admin clears it)
	 * @throws Throwable What a script threw, after the freeze was set
	 * @see Updates::apply()
	 */
	static function applyUpdates() {
		return Cbx::get(Updates::class)->apply();
	}

	/**
	 * @return bool Whether there is update work: a fresh install, or scripts that have not run
	 * @see Updates::arePending()
	 */
	protected static function updatesArePending() {
		return Cbx::get(Updates::class)->arePending();
	}

	/**
	 * @param string[] $filesToProcess Full paths, in the order to run them
	 * @param string $keyLatestInstalledVersion The system variable of the series
	 * @see Updates::runScripts()
	 */
	protected static function runUpdateScripts($filesToProcess, $keyLatestInstalledVersion) {
		Cbx::get(Updates::class)->runScripts(array_values(array_map('strval', (array) $filesToProcess)), (string) $keyLatestInstalledVersion);
	}

	/**
	 * Reports what migration work is outstanding, WITHOUT applying anything. Read-only: safe at any time, also on
	 * a frozen install.
	 *
	 * @return array{installed_version:string|null, latest_available_version:string|null,
	 *               pending_core:string[], installed_customization_version:string|null,
	 *               pending_customization:string[], fresh_install:bool, frozen:bool,
	 *               failed_script:string|null, failed_error:string|null, lock_held:bool}
	 *               Pending entries are version strings (script basenames), oldest first.
	 * @see UpdateStatus::get()
	 */
	static function getPendingUpdates() {
		return Cbx::get(UpdateStatus::class)->get()->toRecord();
	}

	/**
	 * @return string|null Version string of the update script currently running, or the one that threw.
	 * @see UpdateProgress::getScript()
	 */
	static function getScriptInProgress() {
		return Cbx::get(UpdateProgress::class)->getScript();
	}

	/**
	 * Clears the failed-update freeze, and optionally moves a version pointer (which SKIPS the scripts up to it).
	 *
	 * @param bool        $clearFreeze Clear failed_update_detected (and the recorded failure details).
	 * @param string|null $setVersion  Version to set the pointer to, or NULL to leave it alone.
	 * @param string      $track       'core' or 'customization' - which pointer $setVersion applies to.
	 * @return array{was_frozen:bool, failed_script:?string, failed_error:?string, previous_version:?string, new_version:?string}
	 * @throws Exception If $setVersion is not a plausible version string.
	 * @see UpdateFreeze::unblock()
	 */
	static function unblockUpdates($clearFreeze = true, $setVersion = null, $track = 'core') {

		$result = Cbx::get(UpdateFreeze::class)->unblock(
			(bool) $clearFreeze,
			($setVersion === null) ? null : (string) $setVersion,
			($track === 'customization') ? 'customization' : 'core'
		)->toRecord();

		// Given back as it was passed (a number stayed a number)
		if ($setVersion !== null) {
			$result['new_version'] = $setVersion;
		}

		return $result;

	}

	/**
	 * @return bool Whether this is a database without the component
	 * @see FreshInstall::isPossible()
	 */
	protected static function canInstallFresh() {
		return Cbx::get(FreshInstall::class)->isPossible();
	}

	/**
	 * @return string The version the installation is at afterwards
	 * @see FreshInstall::install()
	 */
	protected static function installFresh() {
		return Cbx::get(FreshInstall::class)->install();
	}

	/**
	 * @param string $pathUpdateFilesDir
	 * @param string $keyLatestInstalledVersion The system variable with the version the series has reached
	 * @return string[] Full paths of the scripts that have not run, oldest first
	 * @see UpdateScripts::getPending()
	 */
	protected static function getUnprocessedUpdateScripts($pathUpdateFilesDir, $keyLatestInstalledVersion) {
		return Cbx::get(UpdateScripts::class)->getPending((string) $pathUpdateFilesDir, (string) $keyLatestInstalledVersion);
	}

	/**
	 * @param string $dir
	 * @return string[] The versions of the scripts in a folder, oldest first, e.g. ['3.8.1', '3.8.2']
	 * @see UpdateScripts::getVersions()
	 */
	protected static function getUpdateScriptVersions($dir) {
		return Cbx::get(UpdateScripts::class)->getVersions((string) $dir);
	}

	/**
	 * usort comparison function. Sorts using version_compare.
	 * @param string $a
	 * @param string $b
	 * @return int
	 * @see UpdateScripts::compareVersions()
	 */
	static function sortFiles($a, $b) {
		return Cbx::get(UpdateScripts::class)->compareVersions((string) $a, (string) $b);
	}

	/**
	 * @return string Name of the MySQL advisory lock that guards update runs
	 * @see UpdateLock::getName()
	 */
	protected static function getUpdateLockName() {
		return Cbx::get(UpdateLock::class)->getName();
	}

	/**
	 * @return bool False when another connection holds the lock
	 * @see UpdateLock::acquire()
	 */
	protected static function acquireUpdateLock() {
		return Cbx::get(UpdateLock::class)->acquire();
	}

	/**
	 * @see UpdateLock::release()
	 */
	protected static function releaseUpdateLock() {
		Cbx::get(UpdateLock::class)->release();
	}

	/**
	 * @return bool Whether some connection currently holds the update lock (a migration is running right now)
	 * @see UpdateLock::isHeld()
	 */
	static function isUpdateLockHeld() {
		return Cbx::get(UpdateLock::class)->isHeld();
	}

	/**
	 * Makes #__cbx_system_vars when it is not there.
	 * @see SystemVariablesTable::ensure()
	 */
	static function ensureSysVarsTableExistence() {
		Cbx::get(SystemVariablesTable::class)->ensure();
	}

	/**
	 * Ships web-server access rules (.htaccess) into the data/ tree where they are missing.
	 * @see DataFolderAccessRules::ensure()
	 */
	static function ensureDataAccessRules() {
		Cbx::get(DataFolderAccessRules::class)->ensure();
	}

	// ================================================================================================
	// Questions about the schema - what update scripts call
	// ================================================================================================

	/**
	 * @param string $tableName Table name with #__ prefix
	 * @return bool
	 * @see SchemaReader::hasTable()
	 */
	static function tableExists($tableName) {
		return Cbx::get(SchemaReader::class)->hasTable((string) $tableName);
	}

	/**
	 * @param string $tableName
	 * @param string $columnName
	 * @return bool
	 * @see SchemaReader::hasColumn()
	 */
	static function tableFieldExists($tableName, $columnName) {
		return Cbx::get(SchemaReader::class)->hasColumn((string) $tableName, (string) $columnName);
	}

	/**
	 * @param string $tableName Table name with prefix
	 * @return string[] keys and values have the column name for quick isset() use
	 * @see SchemaReader::getColumnNames()
	 */
	static function getColumnNames($tableName) {
		return Cbx::get(SchemaReader::class)->getColumnNames((string) $tableName);
	}

	/**
	 * Gets you column info from SHOW COLUMNS
	 * @param string $tableName Table name with prefix
	 * @return object[]
	 * @see SchemaReader::getColumns()
	 */
	static function getTableFields($tableName) {
		return Cbx::get(SchemaReader::class)->getColumns((string) $tableName);
	}

	/**
	 * @param bool $withPrefixPlaceholders True if you want table prefixes replaced by #__
	 * @return string[] List of tables
	 * @see SchemaReader::getTableNames()
	 */
	static function getTableList($withPrefixPlaceholders = false) {
		return Cbx::get(SchemaReader::class)->getTableNames((bool) $withPrefixPlaceholders);
	}

	/**
	 * All ConfigBox tables in the current database, real (prefixed) names: configbox_*, cbcheckout_* and cbx_*.
	 * @return string[] Real table names
	 * @see SchemaReader::getComponentTableNames()
	 */
	static function getCbxTableNames() {
		return Cbx::get(SchemaReader::class)->getComponentTableNames();
	}

	/**
	 * @param string $tableName (with #__ as prefix placeholder)
	 * @param string $fieldName
	 * @return string Constraint name (or empty string if there is none)
	 * @see SchemaReader::getForeignKeyName()
	 */
	static function getFkConstraintName($tableName, $fieldName) {
		return Cbx::get(SchemaReader::class)->getForeignKeyName((string) $tableName, (string) $fieldName);
	}

	/**
	 * @param string $tableName (with #__ as prefix placeholder)
	 * @param string $keyName
	 * @return boolean|null true/false or NULL if the table does not exist
	 * @see SchemaReader::hasKey()
	 */
	static function keyExists($tableName, $keyName) {
		return Cbx::get(SchemaReader::class)->hasKey((string) $tableName, (string) $keyName);
	}

	/**
	 * Returns key names for that column
	 * @param string $tableName
	 * @param string $columnName
	 * @return string[]
	 * @see SchemaReader::getKeyNames()
	 */
	static function getKeyNames($tableName, $columnName) {
		return Cbx::get(SchemaReader::class)->getKeyNames((string) $tableName, (string) $columnName);
	}

	/**
	 * Whether the place tax rates tell an empty field (NULL) from an entered 0 - the case once migration 3.8.330
	 * has converted the rows.
	 *
	 * @return bool
	 * @see SchemaMilestones::placeTaxRatesTellEmptyFromZero()
	 */
	static function taxRatesTellEmptyFromZero() {
		return Cbx::get(SchemaMilestones::class)->placeTaxRatesTellEmptyFromZero();
	}

	// ================================================================================================
	// Character set and collation
	// ================================================================================================

	/**
	 * ConfigBox tables that are NOT fully on the target charset/collation (see TARGET_COLLATION).
	 * @return string[] Real table names, ordered
	 * @see TableCharsets::getNonConformingTables()
	 */
	static function getNonConformingCharsetTables() {
		return Cbx::get(TableCharsets::class)->getNonConformingTables();
	}

	/**
	 * Converts one table (its default AND every text column) to the target charset/collation.
	 *
	 * @param string $tableName Real (prefixed) table name - MUST come from getCbxTableNames() /
	 *                          getNonConformingCharsetTables(), never from request input.
	 * @throws Exception on query failure
	 * @see TableCharsets::convertTable()
	 */
	static function convertTableToTargetCharset($tableName) {
		Cbx::get(TableCharsets::class)->convertTable((string) $tableName);
	}

}
