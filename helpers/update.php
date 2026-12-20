<?php
class ConfigboxUpdateHelper {

	/**
	 * The target character set and collation for ALL ConfigBox tables. This is the single global
	 * source of truth - the dashboard health check, the charset fixer, and installFresh all read it.
	 *
	 * utf8mb4 is the only charset that stores full Unicode (utf8mb3 is 3-byte and can't hold emoji /
	 * some CJK). utf8mb4_unicode_ci is chosen over utf8mb4_0900_ai_ci deliberately: _0900_ is
	 * MySQL-8-only (absent on MySQL 5.6/5.7 and on every MariaDB), whereas _unicode_ci exists on all
	 * of them, so hardcoding it is portable. It also matches Joomla's own default collation.
	 */
	const TARGET_CHARSET = 'utf8mb4';
	const TARGET_COLLATION = 'utf8mb4_unicode_ci';

	protected static function canInstallFresh() {

		$latestVersion = ConfigboxSystemVars::getVar('latest_update_version');

		if (empty($latestVersion)) {

			$db = KenedoPlatform::getDb();
			$query = "
			SELECT `TABLE_NAME`
			FROM `information_schema`.`TABLES` 
			WHERE `TABLE_SCHEMA` = DATABASE() AND (`TABLE_NAME` LIKE '#__configbox_%' OR `TABLE_NAME` LIKE '#__cbcheckout_%')
			";
			$db->setQuery($query);
			$tables = $db->loadResultList();

			// Table #__configbox_system_vars gets created on the fly, so 1 table is ok.
			if (count($tables) <= 1) {
				return true;
			}
			else {
				return false;
			}

		}
		else {
			return false;
		}

	}

	/**
	 * True when there is update work to do: a fresh install, or unprocessed core/customization update
	 * scripts. Cheap (a few sysvar reads and the remembered script lists, no locking) - this is the
	 * every-request fast path. The DB lock below is only ever taken when this returns true, so the lock costs nothing
	 * on the countless requests where the install is simply up to date.
	 */
	protected static function updatesArePending() {

		if (self::canInstallFresh()) {
			return true;
		}

		$regularDir = KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/updates';
		$customDir = KenedoPlatform::p()->getDirCustomization().'/updates';

		if (count(self::getUnprocessedUpdateScripts($regularDir, 'latest_update_version'))) {
			return true;
		}

		if (count(self::getUnprocessedUpdateScripts($customDir, 'latest_customization_update_version'))) {
			return true;
		}

		return false;

	}

	/**
	 * Name of the MySQL advisory lock that guards update runs. Hashed to stay under MySQL's 64-char
	 * lock-name limit, and scoped to schema + table prefix so two ConfigBox installs on the same MySQL
	 * server (or sharing one schema under different prefixes) never block each other.
	 */
	protected static function getUpdateLockName() {
		$db = KenedoPlatform::getDb();
		return 'cb_updates_'.md5($db->getSchemaName().'|'.$db->getPrefix());
	}

	/**
	 * Tries to become THE process that applies updates. Non-blocking (timeout 0): a loser skips rather
	 * than stalls - a web request must not hang behind a long migration, and the winner is already
	 * doing the work.
	 *
	 * This is a MySQL advisory lock (GET_LOCK), replacing the old tmp-file marker, for three reasons:
	 * check-and-acquire is ATOMIC (the marker had a gap between is_file() and touch() in which several
	 * requests could all start migrating - and a loser's cleanup would even delete the winner's marker
	 * mid-run); it lives IN the database, the resource actually being protected, so it also guards
	 * multi-webserver setups where each host has its own tmp/; and the server releases it automatically
	 * when the holding connection dies, so a killed process (OOM, kill -9) can never freeze future
	 * update runs the way a stale marker file did.
	 */
	protected static function acquireUpdateLock() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT GET_LOCK('".$db->getEscaped(self::getUpdateLockName())."', 0)");
		return ((string)$db->loadResult() === '1');
	}

	protected static function releaseUpdateLock() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT RELEASE_LOCK('".$db->getEscaped(self::getUpdateLockName())."')");
		$db->loadResult();
	}

	static function ensureSysVarsTableExistence() {
		if (self::tableExists('#__configbox_system_vars') == false) {
			$db = KenedoPlatform::getDb();
			// Spelled out to TARGET_CHARSET/TARGET_COLLATION like every other CBX table. This one is
			// the bootstrap table - it self-heals before any migration can run, so it is created
			// outside the fresh-install normalize pass and has to be right on the first try. (It used
			// to say `CHARSET=utf8`, i.e. 3-byte utf8mb3.) `key` is varchar(128) = 512 bytes under
			// utf8mb4, well inside InnoDB's index limit even on MySQL 5.6's 767-byte prefix.
			$query = "
			CREATE TABLE IF NOT EXISTS `#__configbox_system_vars` (
			  `key` varchar(128) NOT NULL,
			  `value` text NOT NULL,
			  PRIMARY KEY (`key`)
			) ENGINE=InnoDB DEFAULT CHARSET=".self::TARGET_CHARSET." COLLATE=".self::TARGET_COLLATION.";";
			$db->setQuery($query);
			$db->query();
		}
	}

	/**
	 * Deals with any database or file updates on software updates. Runs always, it runs PHP scripts for each version.
	 * Keeps track of what update scripts have been run to avoid running anything twice. It does that by storing the
	 * version number in #__configbox_system_vars, key 'latest_update_version'.
	 */
	/**
	 * @return string What happened: 'done' (update work was applied), 'nothing_pending' (up to date -
	 *                the fast path virtually every request takes), 'busy' (another process holds the
	 *                update lock and is doing the work right now), or 'frozen' (failed_update_detected
	 *                is set; nothing runs until an admin clears it). Boot-time callers ignore this;
	 *                the CLI reports it to the operator.
	 */
	/**
	 * Ships web-server access rules into the data/ tree - defence in depth for the one directory
	 * that is both web-reachable and written at runtime.
	 *
	 * The layout has served and unserved areas, so this is NOT a blanket deny (that would break
	 * every product image):
	 *
	 *   - data/.htaccess               denies PHP-ish files TREE-WIDE, serves everything else.
	 *                                  Closes upload-then-execute for the public areas.
	 *   - data/customization/          deny all - PHP sources, require()d by the app, never hit
	 *                                  directly ...
	 *   - data/customization/assets/   ... EXCEPT its assets, which the site links (CSS/JS/images).
	 *                                  The subdirectory rule re-grants, PHP stays denied.
	 *   - data/store/private/          deny all (dompdf fonts, maxmind DBs, settings).
	 *   - data/customer/private/       deny all (private uploads, streamed by controllers).
	 *
	 * Apache only (.htaccess; both 2.4 Require and legacy 2.2 syntax). nginx ignores these files -
	 * the equivalent server rules are documented in the DDEV/ops docs. Existing files are left
	 * alone so an operator's own rules win; missing ones are re-created on the next request.
	 */
	static function ensureDataAccessRules() {

		$dataDir = KenedoPlatform::p()->getComponentDir('com_configbox').'/data';

		if (!is_dir($dataDir)) {
			return;
		}

		$denyPhp = "# ConfigBox: uploads may land in this tree - nothing in here may ever EXECUTE.\n"
			."# Recreated by ConfigboxUpdateHelper::ensureDataAccessRules() when missing.\n"
			."<FilesMatch \"\\.(?i:php|phtml|phar|php[0-9])(\\.|$)\">\n"
			."\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n"
			."\t<IfModule !mod_authz_core.c>\n\t\tOrder allow,deny\n\t\tDeny from all\n\t</IfModule>\n"
			."</FilesMatch>\n";

		$denyAll = "# ConfigBox: this directory is never served directly.\n"
			."# Recreated by ConfigboxUpdateHelper::ensureDataAccessRules() when missing.\n"
			."<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
			."<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";

		$grantExceptPhp = "# ConfigBox: served assets - re-grants what the parent directory denies. PHP stays denied\n"
			."# via the tree-wide FilesMatch rule in data/.htaccess.\n"
			."# Recreated by ConfigboxUpdateHelper::ensureDataAccessRules() when missing.\n"
			."<IfModule mod_authz_core.c>\n\tRequire all granted\n</IfModule>\n"
			."<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tAllow from all\n</IfModule>\n";

		$rules = array(
			$dataDir.'/.htaccess'                      => $denyPhp,
			$dataDir.'/customization/.htaccess'        => $denyAll,
			$dataDir.'/customization/assets/.htaccess' => $grantExceptPhp,
			$dataDir.'/store/private/.htaccess'        => $denyAll,
			$dataDir.'/customer/private/.htaccess'     => $denyAll,
		);

		foreach ($rules as $file => $content) {

			if (is_file($file) || !is_dir(dirname($file))) {
				continue;
			}

			if (@file_put_contents($file, $content) === false) {
				KLog::log('Could not write access rules file "'.$file.'". Check directory permissions.', 'warning');
			}

		}

	}

	static function applyUpdates() {

		self::ensureSysVarsTableExistence();

		// Self-healing, a few file_exists() calls on the fast path. Runs before the pending-work
		// gate on purpose: the rules protect data/ regardless of migration state.
		self::ensureDataAccessRules();

		// In case we had a failed update, we won't go in again until an admin sorted out the mess and removed the flag
		if (ConfigboxSystemVars::getVar('failed_update_detected') === '1') {
			return 'frozen';
		}

		// Fast path: no update work pending - which is the case on virtually every request - means
		// no locking at all.
		if (self::updatesArePending() == false) {
			return 'nothing_pending';
		}

		// There is work to do, and only one process may do it. Try to become that process; losers
		// skip (and say so in the log - a silent skip here cost real debugging time in the past).
		if (self::acquireUpdateLock() == false) {
			KLog::log('Update work is pending, but another process holds the update lock and is applying it. Skipping - this run will find nothing pending once the other process is done.', 'upgrade_errors');
			return 'busy';
		}

		// Whichever request does the work - the installer, the page after an upload, a visitor - must not
		// be stopped half way through a script that has no transaction: not by the host's time limit (a
		// 3.4 store's upgrade runs some 250 scripts) and not by the browser going away.
		@set_time_limit(0);
		@ignore_user_abort(true);

		try {

			// Re-check under the lock: the process we just raced against may have finished the very
			// work we saw pending a moment ago.
			if (self::updatesArePending() == false) {
				return 'nothing_pending';
			}

			if (self::canInstallFresh()) {
				self::installFresh();
			}

			$regularDir = KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/updates';
			$customDir = KenedoPlatform::p()->getDirCustomization().'/updates';

			$regularScripts = self::getUnprocessedUpdateScripts($regularDir, 'latest_update_version');
			$customScripts = self::getUnprocessedUpdateScripts($customDir, 'latest_customization_update_version');

			if (count($regularScripts) || count($customScripts)) {
				self::runUpdateScripts($regularScripts, 'latest_update_version');
				self::runUpdateScripts($customScripts, 'latest_customization_update_version');
			}

			return 'done';

		}
		catch (Throwable $e) {

			ConfigboxSystemVars::setVar('failed_update_detected', '1');

			// Record WHICH script failed and why, so the freeze can explain itself later. Without this
			// the operator sees only "updates are frozen" and has to correlate timestamps by hand.
			$failedScript = self::$scriptInProgress;

			ConfigboxSystemVars::setVar('failed_update_script', ($failedScript !== null) ? $failedScript : '');
			ConfigboxSystemVars::setVar('failed_update_error', get_class($e).': '.$e->getMessage()
				.' in '.$e->getFile().':'.$e->getLine());

			KLog::log('Update script "'.(($failedScript !== null) ? $failedScript : 'unknown').'" FAILED: '
				.get_class($e).': '.$e->getMessage().' in file '.$e->getFile().':'.$e->getLine()
				."\n\nTrace:\n".$e->getTraceAsString(), 'upgrade_errors');

			throw $e;

		}
		finally {
			self::releaseUpdateLock();
		}

	}

	/**
	 * Runs queries for a fresh install (DDL and DML). The complete bundle in updates/complete/
	 * (<version>_ddl.sql, _dml.php, _files.php) reflects the schema, seed data and file setup at
	 * $baselineVersion - fresh installs start there and only replay update scripts newer than it.
	 * @return string The version string for the internal version we'll be after the install
	 * @throws Exception if any queries fail or anything going bad
	 */
	protected static function installFresh() {

		$baselineVersion = '3.6.3';

		$file = __DIR__ . '/updates/complete/'.$baselineVersion.'_ddl.sql';

		// Track the install steps like regular update scripts, so a failure names the step in the
		// freeze details and the log (instead of 'Update script "unknown" FAILED').
		self::$scriptInProgress = 'fresh-install '.$baselineVersion.'_ddl.sql';

		// Get the complete SQL DDL queries. The file uses the standard #__ prefix placeholder
		// directly (the sltxh_ placeholder died with the old 3.3.3.10 bundle - it was the literal
		// table prefix of the site that dump was taken from).
		$contents = file_get_contents($file);
		// Get the individual queries
		$queries = explode(';', $contents);

		$db = KenedoPlatform::getDb();

		// Go execute each
		foreach ($queries as $query) {
			$query = trim($query);
			if ($query == '') {
				continue;
			}
			$db->setQuery($query);
			$db->query();
		}

		// Normalize every fresh table to the target charset/collation. The DDL is intentionally
		// collation-free (portable), so tables inherit the server default here - which varies by
		// server (utf8mb4_0900_ai_ci on MySQL 8, _general_ci on 5.7, uca1400 on new MariaDB). This
		// pass makes a fresh install match TARGET_COLLATION exactly, so it does not immediately trip
		// the dashboard's charset health check. On an empty DB these ALTERs are instant.
		self::$scriptInProgress = 'fresh-install charset normalize';
		foreach (self::getNonConformingCharsetTables() as $tableName) {
			self::convertTableToTargetCharset($tableName);
		}

		// Run the dynamic DML stuff
		self::$scriptInProgress = 'fresh-install '.$baselineVersion.'_dml.php';
		require(__DIR__.'/updates/complete/'.$baselineVersion.'_dml.php');

		// The schema baseline is in place NOW - record it before the files step. If the version were
		// set only at the end (as it used to be), a failure in the files step would leave a complete
		// baseline schema with no version recorded, and the next run would push that schema through
		// the historic update-script chain from version zero (which is where the real damage happens).
		ConfigboxSystemVars::setVar('latest_update_version', $baselineVersion);

		// Run the file updates
		self::$scriptInProgress = 'fresh-install '.$baselineVersion.'_files.php';
		require(__DIR__.'/updates/complete/'.$baselineVersion.'_files.php');

		self::$scriptInProgress = null;

		return $baselineVersion;

	}

	/**
	 * Reports what migration work is outstanding, WITHOUT applying anything.
	 *
	 * ConfigBox tracks its own schema version in #__configbox_system_vars, so the host platform's own
	 * status command (Joomla's extension version, Magento's setup:db:status) happily reports "up to
	 * date" while ConfigBox migrations are outstanding - and the only symptom is a 500 on a product
	 * page once code expects a table the DB does not have yet. This is the check that makes that
	 * state visible; the CLI exposes it as `configbox:migrate --status`.
	 *
	 * Read-only: no lock is taken and no script runs, so it is safe to call any time, including on a
	 * frozen install.
	 *
	 * @return array{installed_version:string|null, latest_available_version:string|null,
	 *               pending_core:string[], installed_customization_version:string|null,
	 *               pending_customization:string[], fresh_install:bool, frozen:bool}
	 *               Pending entries are version strings (script basenames), oldest first.
	 */
	static function getPendingUpdates() {

		self::ensureSysVarsTableExistence();

		$regularDir = KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/updates';
		$customDir = KenedoPlatform::p()->getDirCustomization().'/updates';

		$pendingCore = self::getUnprocessedUpdateScripts($regularDir, 'latest_update_version');
		$pendingCustom = self::getUnprocessedUpdateScripts($customDir, 'latest_customization_update_version');

		// Newest shipped core script - what 'installed_version' should equal once everything has run.
		$coreVersions = self::getUpdateScriptVersions($regularDir);
		$latestAvailable = $coreVersions ? end($coreVersions) : null;

		return array(
			'installed_version'					=> ConfigboxSystemVars::getVar('latest_update_version'),
			'latest_available_version'			=> $latestAvailable,
			'pending_core'						=> array_map(function($file) { return basename($file, '.php'); }, $pendingCore),
			'installed_customization_version'	=> ConfigboxSystemVars::getVar('latest_customization_update_version'),
			'pending_customization'				=> array_map(function($file) { return basename($file, '.php'); }, $pendingCustom),
			'fresh_install'						=> self::canInstallFresh(),
			'frozen'							=> (ConfigboxSystemVars::getVar('failed_update_detected') === '1'),
			'failed_script'						=> ConfigboxSystemVars::getVar('failed_update_script'),
			'failed_error'						=> ConfigboxSystemVars::getVar('failed_update_error'),
			'lock_held'							=> self::isUpdateLockHeld(),
		);

	}

	/**
	 * Whether some connection currently holds the update lock.
	 *
	 * A held lock means a migration is genuinely running right now, elsewhere - it is NOT a stuck state
	 * to be cleared. MySQL releases GET_LOCK automatically when the holding connection dies, which is
	 * precisely why the lock replaced the old marker file: a killed process can no longer freeze future
	 * runs. Reported so "nothing happens when I run migrate" has a visible explanation.
	 *
	 * @return bool
	 */
	static function isUpdateLockHeld() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT IS_USED_LOCK('".$db->getEscaped(self::getUpdateLockName())."')");
		$result = $db->loadResult();
		return ($result !== null && $result !== '');
	}

	/**
	 * Clears the failed-update freeze, and optionally moves a version pointer.
	 *
	 * The freeze (failed_update_detected) is deliberate: after a failed script the schema is in an
	 * unknown half-migrated state, so ConfigBox stops rather than piling more scripts on top. Clearing
	 * it is an explicit operator decision, which is why it lives behind its own command instead of
	 * happening automatically.
	 *
	 * $setVersion is the escape hatch for a script that cannot be made to pass (already applied by hand,
	 * or irrelevant to this install): it moves the pointer so that script and everything below it counts
	 * as done. That SKIPS the script - it never runs. Only pass it knowing the schema already reflects
	 * what the script would have done.
	 *
	 * @param bool        $clearFreeze Clear failed_update_detected (and the recorded failure details).
	 * @param string|null $setVersion  Version to set the pointer to, or NULL to leave it alone.
	 * @param string      $track       'core' or 'customization' - which pointer $setVersion applies to.
	 * @return array{was_frozen:bool, failed_script:?string, failed_error:?string, previous_version:?string, new_version:?string}
	 * @throws Exception If $setVersion is not a plausible version string.
	 */
	static function unblockUpdates($clearFreeze = true, $setVersion = null, $track = 'core') {

		self::ensureSysVarsTableExistence();

		$key = ($track === 'customization') ? 'latest_customization_update_version' : 'latest_update_version';

		$result = array(
			'was_frozen'		=> (ConfigboxSystemVars::getVar('failed_update_detected') === '1'),
			'failed_script'		=> ConfigboxSystemVars::getVar('failed_update_script'),
			'failed_error'		=> ConfigboxSystemVars::getVar('failed_update_error'),
			'previous_version'	=> ConfigboxSystemVars::getVar($key),
			'new_version'		=> null,
		);

		if ($setVersion !== null) {

			// Guard against a typo silently rewriting the install's version pointer to nonsense - which
			// would either re-run every script or skip all of them.
			if (preg_match('/^[0-9]+(\.[0-9]+)*$/', $setVersion) !== 1) {
				throw new Exception('"'.$setVersion.'" is not a valid version string (expected digits separated by dots, e.g. 3.6.3).');
			}

			ConfigboxSystemVars::setVar($key, $setVersion);
			$result['new_version'] = $setVersion;

			KLog::log('Operator set '.$key.' from "'.$result['previous_version'].'" to "'.$setVersion.'" via the unblock command.', 'upgrade_errors');

		}

		if ($clearFreeze) {
			ConfigboxSystemVars::setVar('failed_update_detected', '0');
			ConfigboxSystemVars::setVar('failed_update_script', '');
			ConfigboxSystemVars::setVar('failed_update_error', '');
			KLog::log('Operator cleared the failed-update freeze via the unblock command.', 'upgrade_errors');
		}

		return $result;

	}

	protected static function getUnprocessedUpdateScripts($pathUpdateFilesDir, $keyLatestInstalledVersion) {

		$lastestInstalledVersion = ConfigboxSystemVars::getVar($keyLatestInstalledVersion);
		if ($lastestInstalledVersion === null) {
			$lastestInstalledVersion = '0.0.0';
		}

		// Collect the files that haven't run yet, oldest first
		$filesToProcess = [];
		foreach (self::getUpdateScriptVersions($pathUpdateFilesDir) as $version) {
			if (version_compare($version, $lastestInstalledVersion,'gt') === true) {
				$filesToProcess[] = $pathUpdateFilesDir.'/'.$version.'.php';
			}
		}

		return $filesToProcess;

	}

	/**
	 * The versions of the update scripts in a folder, oldest first. Every request asks for them, so the list is
	 * remembered in the cache together with the folder's stamp and read again as soon as that differs.
	 *
	 * Only the LIST is remembered, never whether something is pending: that is compared with the installed
	 * version each time. A cache that is cold, purged or cannot be used costs a scan and nothing else.
	 *
	 * @param string $dir
	 * @return string[] e.g. ['3.8.1', '3.8.2']
	 */
	protected static function getUpdateScriptVersions($dir) {

		clearstatcache(true, $dir);

		if (!is_dir($dir)) {
			return array();
		}

		// Adding, removing or renaming a file changes the folder's times. The change time (ctime) and the inode
		// are in the stamp because an upload may set the modification time back to the archive's and a
		// deployment may swap the whole folder; the version, because Windows has neither of the two. Taken before
		// the scan: what arrives meanwhile makes it differ.
		$stat = stat($dir);
		$stamp = $stat['mtime'].'.'.$stat['ctime'].'.'.$stat['ino'].'.'.KenedoPlatform::p()->getApplicationVersion();

		$key = 'updateScripts_'.md5($dir);

		try {
			$remembered = ConfigboxCacheHelper::getFromCache($key);
			if (is_array($remembered) && isset($remembered['stamp'], $remembered['versions']) && $remembered['stamp'] === $stamp) {
				return $remembered['versions'];
			}
		}
		catch (Throwable $e) {
			// Unreadable: scan.
		}

		$versions = array_map(function($file) { return basename($file, '.php'); }, KenedoFileHelper::getFiles($dir, '.php$'));
		usort($versions, 'version_compare');

		// Folder times have whole seconds: a script that arrives in the very second of this scan leaves the stamp as
		// it is. So a folder that has only just changed is not remembered yet (the margin allows for a file server
		// whose clock differs).
		$settled = (time() - max($stat['mtime'], $stat['ctime'])) > 10;
		$cacheDir = KenedoPlatform::p()->getDirCache();

		if ($settled && is_writable(is_dir($cacheDir.'/configbox') ? $cacheDir.'/configbox' : $cacheDir)) {
			try {
				$remember = array('stamp' => $stamp, 'versions' => $versions);
				ConfigboxCacheHelper::writeToCache($key, $remember);
			}
			catch (Throwable $e) {
				// The next request scans again; writeToCache() has logged why.
			}
		}

		return $versions;

	}

	/**
	 * The update script currently being executed (version string), or NULL.
	 *
	 * Set immediately before each script runs so a failure can name the culprit. It survives a thrown
	 * exception (the catch in applyUpdates reads it), and it is the only breadcrumb left behind by a
	 * failure mode that no catch block can handle: a hard process kill mid-script (OOM, max_execution_time,
	 * a segfault in an extension). Those leave the log line written by runUpdateScripts as the last
	 * record of what was in flight.
	 *
	 * @var string|null
	 */
	protected static $scriptInProgress = null;

	/**
	 * @return string|null Version string of the update script currently running, or the one that threw.
	 */
	static function getScriptInProgress() {
		return self::$scriptInProgress;
	}

	protected static function runUpdateScripts($filesToProcess, $keyLatestInstalledVersion) {

		// Frozen scripts get their frozen environment. Every script here was written and shipped
		// while the connection ran sql_mode = '' - several rely on it (pre-5.7 GROUP BY shapes,
		// zero-date handling), and a fresh install replays ALL of them. The application connection
		// is strict now (see KenedoDatabase::connect()); these scripts must keep behaving exactly
		// as they did on the day they ran on customers' installs, so the lax mode is restored for
		// their duration and the strict mode after.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SET SESSION sql_mode = ''");
		$db->query();

		foreach ($filesToProcess as $fileToProcess) {

			$version = basename($fileToProcess,'.php');
			self::$scriptInProgress = $version;

			// Logged BEFORE the run, deliberately: if the script kills the process outright there is no
			// after. This line is then the only evidence of which script was executing.
			KLog::log('Running update script "'.$version.'" ('.$keyLatestInstalledVersion.') from '.$fileToProcess, 'upgrade_errors');

			require($fileToProcess);

			ConfigboxSystemVars::setVar($keyLatestInstalledVersion, $version);
			KLog::log('Update script "'.$version.'" completed, '.$keyLatestInstalledVersion.' set to "'.$version.'".', 'upgrade_errors');

			self::$scriptInProgress = null;

		}

		// Back to the strict application mode for whatever runs after the updates in this request.
		$db->setQuery("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
		$db->query();

	}

	/**
	 * usort comparison function. Sorts using version_compare.
	 * @param string $a
	 * @param string $b
	 * @return int
	 */
	static function sortFiles($a, $b) {
		return version_compare($a, $b);
	}

	/**
	 * @param string $tableName Table name with prefix
	 * @return string[] keys and values have the column name for quick isset() use
	 */
	static function getColumnNames($tableName) {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT `COLUMN_NAME`
		FROM `INFORMATION_SCHEMA`.`COLUMNS`
		WHERE `TABLE_NAME` = '".$db->getEscaped($tableName)."'
  		AND `TABLE_SCHEMA` = '".$db->getEscaped($db->getSchemaName())."'";
		$db->setQuery($query);
		return $db->loadResultList('COLUMN_NAME');

	}

	/**
	 * All ConfigBox tables in the current database, real (prefixed) names. Covers the three families:
	 * configbox_*, cbcheckout_* and the commerce2 cbx_* tables. The #__ placeholder is substituted by
	 * the DB layer even inside the LIKE literal (same idiom as canInstallFresh()).
	 * @return string[] Real table names
	 */
	static function getCbxTableNames() {

		$db = KenedoPlatform::getDb();
		$query = "
			SELECT `TABLE_NAME`
			FROM `information_schema`.`TABLES`
			WHERE `TABLE_SCHEMA` = DATABASE()
				AND (`TABLE_NAME` LIKE '#__configbox_%' OR `TABLE_NAME` LIKE '#__cbcheckout_%' OR `TABLE_NAME` LIKE '#__cbx_%')
			ORDER BY `TABLE_NAME`";
		$db->setQuery($query);
		return $db->loadResultList();

	}

	/**
	 * ConfigBox tables that are NOT fully on the target charset/collation (see TARGET_COLLATION): the
	 * table default differs, OR any text column carries a different collation. These are what the
	 * dashboard health check reports and the charset fixer converts.
	 * @return string[] Real table names, ordered
	 */
	static function getNonConformingCharsetTables() {

		$db = KenedoPlatform::getDb();
		$target = $db->getEscaped(self::TARGET_COLLATION);

		$query = "
			SELECT DISTINCT t.`TABLE_NAME`
			FROM `information_schema`.`TABLES` t
			WHERE t.`TABLE_SCHEMA` = DATABASE()
				AND (t.`TABLE_NAME` LIKE '#__configbox_%' OR t.`TABLE_NAME` LIKE '#__cbcheckout_%' OR t.`TABLE_NAME` LIKE '#__cbx_%')
				AND (
					t.`TABLE_COLLATION` <> '".$target."'
					OR EXISTS (
						SELECT 1 FROM `information_schema`.`COLUMNS` c
						WHERE c.`TABLE_SCHEMA` = t.`TABLE_SCHEMA` AND c.`TABLE_NAME` = t.`TABLE_NAME`
							AND c.`COLLATION_NAME` IS NOT NULL AND c.`COLLATION_NAME` <> '".$target."'
					)
				)
			ORDER BY t.`TABLE_NAME`";
		$db->setQuery($query);
		return $db->loadResultList();

	}

	/**
	 * Converts one table (its default AND every text column, via CONVERT TO CHARACTER SET) to the
	 * target charset/collation. Idempotent in effect - running it on an already-conforming table is a
	 * harmless no-op rewrite, but callers pass only non-conforming tables so that never happens.
	 *
	 * Note: CONVERT TO can auto-promote a column's type to preserve its byte length (e.g. a long
	 * VARCHAR). ConfigBox's schema has no indexed varchar above 191 chars, so no index hits MySQL
	 * 5.6's 767-byte prefix limit and no type drift occurs here.
	 *
	 * @param string $tableName Real (prefixed) table name - MUST come from getCbxTableNames() /
	 *                          getNonConformingCharsetTables(), never from request input.
	 * @throws Exception on query failure
	 */
	static function convertTableToTargetCharset($tableName) {

		$db = KenedoPlatform::getDb();
		$query = "ALTER TABLE ".$db->getQuoted($tableName)."
			CONVERT TO CHARACTER SET ".self::TARGET_CHARSET." COLLATE ".self::TARGET_COLLATION;
		$db->setQuery($query);
		$db->query();

	}

	/**
	 * Gets you column info from SHOW COLUMNS
	 * @param string $tableName Table name with prefix
	 * @return object[]
	 */
	static function getTableFields($tableName) {

		$db = KenedoPlatform::getDb();
		$db->setQuery( 'SHOW COLUMNS FROM ' . $tableName );

		$fields = $db->loadObjectList();
		$return = array();
		if (!is_array($fields)) {
			return $return;
		}
		foreach ($fields as $field) {
			$return[$field->Field] = $field;
		}
		return $return;
	}

	/**
	 * @param bool $withPrefixPlaceholders True if you want table prefixes replaced by #__
	 * @return string[] List of tables (without the #__ prefix)
	 */
	static function getTableList($withPrefixPlaceholders = false) {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT `TABLE_NAME`
		FROM `INFORMATION_SCHEMA`.`TABLES` 
		WHERE `TABLE_SCHEMA` = '".$db->getEscaped($db->getSchemaName())."'";
		$db->setQuery($query);
		$tables = $db->loadResultList('TABLE_NAME');

		if ($withPrefixPlaceholders == true) {

			$return = array();
			$prefix = $db->getPrefix();
			$pattern = '/'.preg_quote($prefix, '/').'/';

			foreach ($tables as $table) {
				$newName = preg_replace($pattern, '#__', $table, 1);
				$return[$newName] = $newName;
			}

			return $return;
		}
		else {
			return $tables;
		}

	}

	/**
	 * @param string $tableName Table name with #__ prefix
	 * @return bool
	 */
	static function tableExists($tableName) {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT COUNT(*)
		FROM `INFORMATION_SCHEMA`.`TABLES` 
		WHERE `TABLE_SCHEMA` = '".$db->getEscaped($db->getSchemaName())."' AND `TABLE_NAME` = '".$db->getEscaped($tableName)."'";
		$db->setQuery($query);
		$count = $db->loadResult();

		if ($count == 0) {
			return false;
		}
		else {
			return true;
		}

	}

	/**
	 * @param string $tableName
	 * @param string $columnName
	 * @return bool
	 */
	static function tableFieldExists($tableName, $columnName) {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT COUNT(*)
		FROM `INFORMATION_SCHEMA`.`COLUMNS`
		WHERE `TABLE_NAME` = '".$db->getEscaped($tableName)."'
  		AND `TABLE_SCHEMA` = '".$db->getEscaped($db->getSchemaName())."'
		AND `COLUMN_NAME` = '".$db->getEscaped($columnName)."'
		LIMIT 1";
		$db->setQuery($query);
		$count = $db->loadResult();

		if ($count == 0) {
			return false;
		}
		else {
			return true;
		}

	}

	/**
	 * Whether the place tax rates tell an empty field (NULL) from an entered 0 - the case once migration
	 * 3.8.330 has converted the rows. It sets the column's default to NULL as its last step, so a run that
	 * broke off in between still answers false here.
	 *
	 * @return bool
	 */
	static function taxRatesTellEmptyFromZero() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT `IS_NULLABLE`, `COLUMN_DEFAULT`
		FROM `INFORMATION_SCHEMA`.`COLUMNS`
		WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = '#__configbox_tax_class_rates' AND `COLUMN_NAME` = 'tax_rate'");
		$column = $db->loadAssoc();

		if (!$column || $column['IS_NULLABLE'] !== 'YES') {
			return false;
		}

		// MariaDB spells the missing default as the text NULL
		return ($column['COLUMN_DEFAULT'] === null || strtoupper($column['COLUMN_DEFAULT']) === 'NULL');

	}

	/**
	 *
	 * @param string $tableName (with #__ as prefix placeholder)
	 * @param string $fieldName
	 * @return string Constraint name (or empty string if there is none)
	 */
	static function getFkConstraintName($tableName, $fieldName) {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT `CONSTRAINT_NAME`
		FROM `information_schema`.`KEY_COLUMN_USAGE` AS `us`
		WHERE `us`.`REFERENCED_COLUMN_NAME` IS NOT NULL AND `us`.`TABLE_SCHEMA` LIKE (SELECT DATABASE()) AND `us`.`TABLE_NAME` LIKE '".$tableName."' AND `us`.`COLUMN_NAME` LIKE '".$fieldName."'";
		$db->setQuery($query);
		$constraint = $db->loadResult();

		return ($constraint) ? $constraint : '';

	}

	/**
	 *
	 * @param string $tableName (with #__ as prefix placeholder)
	 * @param string $keyName
	 * @return boolean|null true/false or NULL if the table does not exist
	 */
	static function keyExists($tableName, $keyName) {

		if (self::tableExists($tableName) == false) {
			return NULL;
		}

		$db = KenedoPlatform::getDb();
		$query = "SHOW INDEX FROM `".$tableName."` WHERE `Key_name` = '".$keyName."'";
		$db->setQuery($query);
		$exists = $db->loadAssoc();

		if ($exists) {
			return true;
		}
		else {
			return false;
		}

	}

	/**
	 * Returns key names for that column
	 * @param string $tableName
	 * @param string $columnName
	 * @return string[]
	 */
	static function getKeyNames($tableName, $columnName) {

		if (self::tableExists($tableName) == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$query = "SHOW INDEX FROM `".$tableName."` WHERE `Column_name` = '".$columnName."'";
		$db->setQuery($query);
		$indices = $db->loadAssocList();

		if (!$indices) {
			return array();
		}

		$response = array();
		foreach ($indices as $index) {
			$response[] = $index['Key_name'];
		}

		return $response;


	}

}
