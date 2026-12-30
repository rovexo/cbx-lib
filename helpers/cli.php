<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * Platform-agnostic operations behind the ConfigBox CLI commands.
 *
 * This class is the REUSABLE CORE of the CLI suite. It contains no Joomla (or WordPress, or Magento)
 * code — only Kenedo/ConfigBox calls that behave identically on every platform ConfigBox targets.
 * Each host platform ships a thin CLI wrapper (a Joomla console command, a WP-CLI command, a Magento
 * console command) that (1) bootstraps its host far enough for Kenedo to initialise, then (2) calls
 * one method here. All the actual work lives here so the three platforms share it.
 *
 * Preconditions: Kenedo must already be initialised (initKenedo('com_configbox') has run) before any
 * method here is called. The host wrapper is responsible for that bootstrap.
 *
 * WHO SAYS "THIS IS THE CONSOLE". Not this class: its methods are also called from web requests (the
 * MCP tools, the admin assistant), and a web request must never become trusted by calling one. The
 * wrapper says it, before it boots Kenedo - the class needs nothing but its own file:
 *
 *     require_once $componentDir . '/src/Framework/Runtime.php';
 *     \Rovexo\CbxCore\Framework\Runtime::declare(true, true);   // the console, and its caller is trusted
 *
 * A wrapper that says nothing is taken for the console when PHP runs under the `cli` SAPI, as it always
 * was. Trusted means what it meant for the command line: the permission gates of the back office let
 * the process pass without a user (KenedoController::isAuthorized()).
 *
 * Design notes:
 *  - Cache clearing and migrations already have single, platform-abstracted entry points
 *    (ConfigboxCacheHelper::purgeCache / ConfigboxUpdateHelper::applyUpdates) — we just wrap them so
 *    the CLI gets structured results and useful warnings.
 *  - runTask() does what the /cbx-api/ endpoint does (see components/com_configbox/configbox.php and
 *    plugins/system/configbox/configbox.php): it makes a request with the vars, asks the kernel
 *    (Rovexo\CbxCore\Framework\Kernel) to run the task and gives back the response's body. It uses
 *    the same seams the web request uses (KRequest reads the request the kernel was handed;
 *    ConfigboxUserHelper::setUserId is the session-backed identity), so a task cannot tell it is
 *    being run from the CLI.
 *
 * @see ConfigboxCacheHelper::purgeCache()
 * @see ConfigboxUpdateHelper::applyUpdates()
 * @see helpers/user.php (ConfigboxUserHelper::setUserId - the impersonation seam)
 */
class ConfigboxCliHelper {

	/**
	 * Clears all ConfigBox caches (calculation/translation/assignment/pricing/product data, etc.).
	 *
	 * Delegates to the single clear-all primitive ConfigboxCacheHelper::purgeCache(), which wipes the
	 * file cache directory (or the APCu namespace) and invalidates OPcache for the cached files.
	 * Regeneration is lazy — each cache repopulates on next access, so there is nothing to rebuild.
	 *
	 * @return array{cleared: bool, warnings: string[]} A structured result the wrapper can print.
	 * @throws Exception If the cache directory exists but is not writable (surfaced from purgeCache).
	 */
	public static function clearCache() {

		$warnings = array();

		// Web APCu is a separate memory space a CLI process cannot reach directly. purgeCache()
		// handles that by bumping the shared cache-generation file, which renames the APCu key
		// namespace for every process - web entries become orphans and rebuild lazily. If that
		// bump fails (unwritable generation file), purgeCache() returns false and logs the cause.
		$result = ConfigboxCacheHelper::purgeCache();

		if ($result === false) {
			$warnings[] = 'The cache-generation bump failed, so the web server\'s APCu entries may '
				. 'still be live. Check the CB error log for the unwritable path, or reload '
				. 'PHP-FPM / the web server to drop them.';
		}

		return array(
			'cleared'  => ($result !== false),
			'warnings' => $warnings,
		);

	}

	/**
	 * Which engine this install runs: the vocabulary set init.php selects, the sources version the
	 * component is built against (helpers/ENGINE_VERSION), the plaintext directory actually served
	 * (NULL when the encoded bundle is in use), and what the committed bundles were encoded from.
	 *
	 * The three facts that have to agree for a dev site and a shipped install to run the same engine.
	 * When they cannot even be read - a pinned version whose directory is not mounted - init.php has
	 * already refused to boot, naming the directory; that refusal is the answer then.
	 *
	 * `bundlesMatch` is the one verdict: do the committed bundles hold the set this component reads, at
	 * the version it is built against? An install without the plaintext sources runs the bundles, so a
	 * mismatch is a broken install waiting for its first visitor - and one no dev site can see, because
	 * dev sites run the plaintext sources. It is exactly what happened on 2026-09-06: bundles encoded from
	 * the array set (protected_files_cb4) shipped in a component reading value objects, and every
	 * auto-selection on a new configuration became NULL. NULL when there is no record to judge.
	 *
	 * @return array{variant: string, version: string, sourcesDir: ?string, candidates: string[], encodedFrom: string[], encodedSet: ?string, encodedVersion: ?string, bundlesMatch: ?bool, loaderVersion: ?string}
	 */
	public static function getEngineStatus() {

		$appDir = KenedoPlatform::p()->getComponentDir('com_configbox');

		$encodedFrom = array();
		$recordFile = $appDir.'/helpers/encoded/ENCODED_FROM';
		if (is_file($recordFile)) {
			foreach (explode("\n", (string) file_get_contents($recordFile)) as $line) {
				$line = trim($line);
				if ($line !== '') {
					$encodedFrom[] = $line;
				}
			}
		}

		$variant = cbSelectProtectedHelperVariant($appDir);
		$version = cbGetEngineSourcesVersion($appDir);

		// The first line of the record reads <set>/<version>, or <set> alone for the flat base.
		$encodedSet = null;
		$encodedVersion = null;
		$bundlesMatch = null;
		if (isset($encodedFrom[0])) {
			$parts = explode('/', $encodedFrom[0], 2);
			$encodedSet = $parts[0];
			$encodedVersion = isset($parts[1]) ? $parts[1] : '';
			$bundlesMatch = ($encodedSet === $variant && $encodedVersion === $version);
		}

		return array(
			'variant'        => $variant,
			'version'        => $version,
			'sourcesDir'     => cbResolveProtectedHelperDir($appDir),
			'candidates'     => cbGetProtectedHelperCandidates($appDir),
			'encodedFrom'    => $encodedFrom,
			'encodedSet'     => $encodedSet,
			'encodedVersion' => $encodedVersion,
			'bundlesMatch'   => $bundlesMatch,
			'loaderVersion'  => function_exists('ioncube_loader_version') ? (string) ioncube_loader_version() : null,
		);

	}

	/**
	 * `configbox:customization:check`: does a customization folder still fit this version of the component?
	 * Reads the folder and the component as source - nothing of the folder is loaded or run, so a folder that
	 * would stop the site can be checked - and finds what stopped working (errors), what will with a later
	 * version (warnings) and what still works under an old name (notes). The same check as
	 * build/customization-check.php, which the package does not carry.
	 *
	 * @param string|null $dir The folder to check; this installation's customization folder without it
	 * @param string[] $rules Rule ids to narrow the report to (the `code` of a finding); every finding without
	 * @return \Rovexo\CbxCore\Customization\Check\CheckReport
	 * @throws Exception when the folder is not there, InvalidArgumentException for an id that is no rule
	 */
	public static function checkCustomization($dir = null, $rules = array()) {

		if ($dir === null || $dir === '') {
			$dir = KenedoPlatform::p()->getDirCustomization();
		}

		$real = realpath((string) $dir);

		if ($real === false || !is_dir($real)) {
			throw new Exception('There is no folder '.$dir.'.');
		}

		return \Rovexo\CbxCore\Customization\Check\CheckReport::of($real, KenedoPlatform::p()->getComponentDir('com_configbox'))
			->withRules(array_values((array) $rules));

	}

	/**
	 * Human-readable lines for checkCustomization(), as the wrappers' renderLines() takes them.
	 *
	 * @param \Rovexo\CbxCore\Customization\Check\CheckReport $report
	 * @param bool $withNotes Also what still works under an old name
	 * @return array<int, array{level:string, text:string}> level: text, success, warning or error
	 */
	public static function describeCustomizationCheck($report, $withNotes = false) {

		$lines = array();

		foreach ($report->getLines((bool) $withNotes) as $line) {
			$lines[] = array('level' => 'text', 'text' => $line);
		}

		$counts = $report->getCounts();
		$level = $counts['error'] ? 'error' : ($counts['warning'] ? 'warning' : 'success');

		$lines[] = array('level' => $level, 'text' => $report->getSummary((bool) $withNotes));

		return $lines;

	}

	/**
	 * Human-readable lines for getEngineStatus().
	 *
	 * @param array $status
	 * @return string[]
	 */
	public static function describeEngineStatus(array $status) {

		$lines = array();
		$lines[] = sprintf('%-16s: %s', 'Vocabulary set', $status['variant']);
		$lines[] = sprintf('%-16s: %s', 'Built against', ($status['version'] !== '') ? $status['version'].' (helpers/ENGINE_VERSION)' : 'no pin - a checkout from before versioned sources; runs the flat set');

		if ($status['sourcesDir'] !== null) {
			$lines[] = sprintf('%-16s: %s', 'Sources', $status['sourcesDir'].' (plaintext)');
		}
		else {
			$lines[] = sprintf('%-16s: %s', 'Sources', 'encoded bundle (helpers/encoded/)'.($status['loaderVersion'] !== null ? ', ionCube loader '.$status['loaderVersion'] : ', no ionCube loader present'));
			$lines[] = sprintf('%-16s: %s', 'Looked for', implode(', ', $status['candidates']));
		}

		if (count($status['encodedFrom'])) {
			$lines[] = sprintf('%-16s: %s', 'Encoded from', $status['encodedFrom'][0].(isset($status['encodedFrom'][1]) ? ' ('.implode('; ', array_slice($status['encodedFrom'], 1)).')' : ''));
		}
		else {
			$lines[] = sprintf('%-16s: %s', 'Encoded from', 'unknown - no helpers/encoded/ENCODED_FROM');
		}

		if ($status['bundlesMatch'] === true) {
			$lines[] = sprintf('%-16s: %s', 'Bundles', 'match - the set this component reads, at the version it is built against');
		}
		elseif ($status['bundlesMatch'] === false) {
			$expected = $status['variant'].($status['version'] !== '' ? '/'.$status['version'] : '');
			$lines[] = sprintf('%-16s: %s', 'Bundles', 'MISMATCH - encoded from '.$status['encodedFrom'][0].', but this component reads '.$expected.'. An install without the plaintext sources runs these bundles and misreads what the engine returns (a dev site does not: it runs the sources). Re-encode: build/encode-engine.sh');
		}
		else {
			$lines[] = sprintf('%-16s: %s', 'Bundles', 'unknown - nothing records what they hold; re-encode with build/encode-engine.sh to find out');
		}

		return $lines;

	}

	/**
	 * Applies all outstanding ConfigBox migration (update) scripts.
	 *
	 * Delegates to ConfigboxUpdateHelper::applyUpdates(), the self-guarding orchestrator that handles
	 * fresh installs, the core update track and the customization update track, and records the
	 * installed version in #__cbx_system_vars.
	 *
	 * Two operator-facing guards from applyUpdates() are surfaced here rather than left silent:
	 *  - failed_update_detected: a prior failed run freezes updates. applyUpdates() would return
	 *    'frozen'; we detect the flag first and (optionally) clear it so the run proceeds.
	 *  - a concurrent run: applyUpdates() returns 'busy' when another process holds the DB update
	 *    lock (GET_LOCK) and is applying the work; we report it as skipped.
	 *
	 * What update scripts left for the operator to read (Rovexo\CbxCore\Framework\Updates\UpdateNotes: the views
	 * the table rename made again, a view it could not make again, a trigger that names an old table) comes back
	 * as `notes`, each {level: 'note'|'warning', text}.
	 *
	 * @param bool $clearFailedFlag When true, clears a stuck failed_update_detected flag before running.
	 * @return array{ran: bool, skipped_reason: ?string, cleared_failed_flag: bool}
	 * @throws Throwable Re-thrown from applyUpdates() if a script fails (the flag is set by applyUpdates).
	 */
	public static function applyMigrations($clearFailedFlag = false) {

		$clearedFailedFlag = false;

		// The first command on an empty database: the table the next lines ask is not there yet
		ConfigboxUpdateHelper::ensureSysVarsTableExistence();

		if (ConfigboxSystemVars::getVar('failed_update_detected') === '1') {
			if ($clearFailedFlag) {
				ConfigboxSystemVars::setVar('failed_update_detected', '0');
				$clearedFailedFlag = true;
			}
			else {
				return array(
					'ran' => false,
					'skipped_reason' => 'A previous update failed (failed_update_detected is set). '
						. 'Fix the cause, then re-run with the option to clear the failed flag.',
					'cleared_failed_flag' => false,
				);
			}
		}

		// Snapshot what is outstanding BEFORE applying, so the run can report which scripts it actually
		// executed. applyUpdates() itself only returns a coarse status, which cannot distinguish
		// "applied seven migrations" from "there was nothing to do" - a distinction that matters a lot
		// when you are staring at a deploy log wondering whether anything happened.
		$before = ConfigboxUpdateHelper::getPendingUpdates();

		$status = ConfigboxUpdateHelper::applyUpdates();

		if ($status === 'busy') {
			return array(
				'ran' => false,
				'skipped_reason' => 'Another process holds the update lock and is applying the updates right now. '
					. 'Re-run once it finishes - this run will then find nothing pending.',
				'cleared_failed_flag' => $clearedFailedFlag,
				'status' => $status,
				'applied_core' => array(),
				'applied_customization' => array(),
				'fresh_install' => false,
			);
		}

		if ($status === 'frozen') {
			return array(
				'ran' => false,
				'skipped_reason' => 'A previous update failed and updates are frozen (failed_update_detected). '
					. 'Run configbox:migrate:unblock after fixing the cause.',
				'cleared_failed_flag' => $clearedFailedFlag,
				'status' => $status,
				'applied_core' => array(),
				'applied_customization' => array(),
				'fresh_install' => false,
			);
		}

		// Anything that was pending before and is not pending now was applied by this run.
		$after = ConfigboxUpdateHelper::getPendingUpdates();

		// 'done' and 'nothing_pending' both mean the install is up to date now.
		return array(
			'ran' => true,
			'skipped_reason' => null,
			'cleared_failed_flag' => $clearedFailedFlag,
			'status' => $status,
			'applied_core' => array_values(array_diff($before['pending_core'], $after['pending_core'])),
			'applied_customization' => array_values(array_diff($before['pending_customization'], $after['pending_customization'])),
			'fresh_install' => !empty($before['fresh_install']),
			'notes' => \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Updates\UpdateNotes::class)->getAll(),
		);

	}

	/**
	 * Runs a ConfigBox controller task exactly as the /cbx-api/ endpoint would, and returns its output.
	 *
	 * This is the CLI equivalent of hitting index.php?option=com_configbox&controller=<c>&task=<t>...
	 * The $params array plays the role of GET/POST parameters: each entry is injected into the request
	 * (via KRequest::setVar, which writes the superglobals the task reads). output_mode defaults to
	 * 'view_only' so only the component's own output is produced (no page chrome) — the caller does not
	 * need to pass it.
	 *
	 * User context: pass a resolved ConfigBox user id as $cbUserId to run the task AS THAT USER (CB
	 * behaves as if the user is logged in — see resolveUserId()). Pass null/0 to run as a guest.
	 *
	 * Calls are ISOLATED FROM EACH OTHER. The request state and the acting user are snapshotted on the
	 * way in and restored on the way out (including when the task throws), so running several tasks in
	 * one process behaves like running each on its own: a task sees only the $params it was given, and
	 * only the user it was given. Before that was true, "pass null to run as a guest" quietly meant
	 * "keep whichever user the previous call impersonated".
	 *
	 * @param string   $controller  Kenedo controller name (e.g. 'cart', 'configuratorpage').
	 * @param string   $task        Task (public controller method), default 'display'.
	 * @param array    $params      Request parameters (GET/POST equivalents), key => value.
	 * @param int|null $cbUserId    ConfigBox user id to impersonate, or null/0 for a guest.
	 * @param string   $outputMode  Output mode; defaults to 'view_only' (component output only).
	 * @return string  The task's output (what the endpoint would have sent to the client).
	 * @throws Exception If the controller does not exist, or the task is missing/not public.
	 */
	public static function runTask($controller, $task = 'display', array $params = array(), $cbUserId = null, $outputMode = 'view_only') {

		// The task gets a request of its own, and the kernel makes it the request for as long as the task
		// runs: what the request that got here holds (the command line's, the MCP server's) plus what is
		// injected below. Nothing is written to the request that got here, so a second task in the same
		// process (the CLI commands, every tools/call of the MCP server) never reads the first one's
		// parameters. The acting user is another matter: setUserId() writes to the session and is never
		// reverted, so it is taken BEFORE touching it and put back in the finally below.
		$userSnapshot = ConfigboxUserHelper::getUserIdSnapshot();

		try {

			// Establish the acting user (session-backed; every getUserId() consumer follows this).
			if ($cbUserId !== null && (int)$cbUserId > 0) {
				ConfigboxUserHelper::setUserId((int)$cbUserId);
			}

			// The request of the task. These are the vars the dispatch and the task read.
			$request = Cbx::get(Request::class)->duplicate();
			$request->set('option', 'com_configbox');
			$request->set('controller', $controller);
			$request->set('task', $task);
			$request->set('output_mode', $outputMode);
			// format=raw mirrors what the cbx-api parse rule sets for view_only; keeps chrome off and makes
			// getOutputMode() resolve to view_only even if the mode string were dropped somewhere.
			if ($outputMode === 'view_only') {
				$request->set('format', 'raw');
			}

			foreach ($params as $key => $value) {
				$request->set($key, $value);
			}

			$className = KenedoController::getControllerClass('com_configbox', $controller, '');

			if (!KenedoController::controllerExists($className)) {
				throw new Exception('ConfigBox controller "' . $controller . '" (class ' . $className . ') does not exist.');
			}

			// Run inside the request that got here (the MCP server, the chat advisor), which was checked
			// as a request already: the request guard does not ask this task for a form token of its own.
			KenedoController::$internalDispatchDepth++;
			try {
				// What the task threw is thrown on; what it echoed, or the body of the response it
				// returned, is what the caller gets - nothing reaches a client from here.
				$response = Cbx::get(Kernel::class)->dispatch($request);
			}
			finally {
				KenedoController::$internalDispatchDepth--;
			}

			return $response->getBody();

		}
		finally {
			// Runs on the way out however we leave - normal return, or the exceptions thrown above.
			ConfigboxUserHelper::restoreUserIdSnapshot($userSnapshot);
		}

	}

	/**
	 * Parses a list of "key=value" strings (the run-task request params) into an associative array.
	 *
	 * This is console-framework-agnostic glue shared by every platform's CLI wrapper (Joomla Symfony
	 * console, WP-CLI, Magento console) so none of them has to re-implement the same parsing/validation.
	 * The values become the GET/POST equivalents runTask() injects into the request.
	 *
	 * @param array $pairs List of raw "key=value" strings.
	 * @return array<string,string> The parsed parameters (later duplicate keys win).
	 * @throws Exception If any entry is not a "key=value" pair (missing '=' or empty key).
	 */
	public static function parseKeyValueParams(array $pairs) {

		$params = array();

		foreach ($pairs as $pair) {

			if (!is_string($pair) || strpos($pair, '=') === false) {
				throw new Exception('Invalid parameter "' . (is_scalar($pair) ? $pair : gettype($pair)) . '". Parameters must be key=value pairs.');
			}

			list($key, $value) = explode('=', $pair, 2);

			if ($key === '') {
				throw new Exception('Invalid parameter "' . $pair . '". The key (left of "=") must not be empty.');
			}

			$params[$key] = $value;

		}

		return $params;

	}

	/**
	 * Builds human-readable message lines describing a clearCache() result.
	 *
	 * Shared presentation glue: turns the structured array clearCache() returns into a small list of
	 * lines each platform wrapper can print with its own success/warning styling. Each entry is
	 * ['level' => 'success'|'warning'|'error', 'text' => string], in the order it should be shown.
	 *
	 * @param array $result The array returned by self::clearCache().
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeCacheResult(array $result) {

		$lines = array();

		foreach ($result['warnings'] as $warning) {
			$lines[] = array('level' => 'warning', 'text' => $warning);
		}

		if (!empty($result['cleared'])) {
			$lines[] = array('level' => 'success', 'text' => 'CBX caches cleared.');
		}
		else {
			$lines[] = array('level' => 'error', 'text' => 'The ConfigBox cache could not be cleared.');
		}

		return $lines;

	}

	/**
	 * Builds human-readable message lines describing an applyMigrations() result.
	 *
	 * Shared presentation glue for the migrate command: turns the structured array applyMigrations()
	 * returns into ordered ['level' => ..., 'text' => ...] lines. (A thrown migration is handled by the
	 * caller's try/catch; this describes only the non-throwing outcomes.)
	 *
	 * @param array $result The array returned by self::applyMigrations().
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeMigrationResult(array $result) {

		$lines = array();

		if (!empty($result['cleared_failed_flag'])) {
			$lines[] = array('level' => 'note', 'text' => 'Cleared a stuck failed-update flag from a previous run.');
		}

		if (empty($result['ran'])) {
			$lines[] = array('level' => 'warning', 'text' => 'Migrations were not applied: ' . $result['skipped_reason']);
			return $lines;
		}

		if (!empty($result['fresh_install'])) {
			$lines[] = array('level' => 'note', 'text' => 'No ConfigBox schema was present - a fresh install was performed.');
		}

		$applied = array_merge(
			isset($result['applied_core']) ? $result['applied_core'] : array(),
			isset($result['applied_customization']) ? $result['applied_customization'] : array()
		);

		// Name what ran. "Applied (or already up to date)" told the operator nothing.
		if ($applied) {

			if (!empty($result['applied_core'])) {
				$lines[] = array('level' => 'text', 'text' => 'Applied core migrations ('.count($result['applied_core']).'): '.implode(', ', $result['applied_core']));
			}

			if (!empty($result['applied_customization'])) {
				$lines[] = array('level' => 'text', 'text' => 'Applied customization migrations ('.count($result['applied_customization']).'): '.implode(', ', $result['applied_customization']));
			}

		}

		// What the scripts left to read: the views the table rename made again, and what it left for a person
		foreach (isset($result['notes']) && is_array($result['notes']) ? $result['notes'] : array() as $note) {
			$lines[] = array('level' => ($note['level'] === 'warning') ? 'warning' : 'note', 'text' => $note['text']);
		}

		if ($applied) {
			$lines[] = array('level' => 'success', 'text' => 'ConfigBox migrations applied: '.count($applied).' script(s).');
		}
		elseif (!empty($result['fresh_install'])) {
			$lines[] = array('level' => 'success', 'text' => 'ConfigBox installed.');
		}
		else {
			$lines[] = array('level' => 'success', 'text' => 'ConfigBox was already up to date - nothing to apply.');
		}

		return $lines;

	}

	/**
	 * Reports outstanding migrations without applying them (the `--status` path of configbox:migrate).
	 *
	 * @return array See ConfigboxUpdateHelper::getPendingUpdates().
	 */
	public static function getMigrationStatus() {

		$status = ConfigboxUpdateHelper::getPendingUpdates();

		// Which names the tables have (configbox_... before the rename, cbx_... after it), and what needs a person
		$status['table_names'] = self::getTableNamesStatus();

		return $status;

	}

	/**
	 * Which generation of names the component's tables have, as the database really has them: `configbox_...` and
	 * `cbcheckout_...` (before the rename of 4.1), `cbx_...` (after it), or some of each.
	 *
	 * @return array{generation:string, prefix:string, old:string[], new:string[], both:string[], table_for_old_releases:bool, unlisted:string[], views:string[], views_not_read:string[], triggers:string[], trigger_tables:array<string, string>}|null
	 *         NULL when the database cannot be asked. `both`: tables that are there under both names, by the old one.
	 *         `unlisted`: tables under an old family's name that are not in the list (a store's own, or a newer version's).
	 *         `views`, `triggers`: the store's views and triggers that still name a renamed table by its old name
	 *         (`trigger_tables`: trigger => the table it is on); `views_not_read`: views the database account may not read.
	 * @see \Rovexo\CbxCore\Framework\Database\Schema\TableNamesCheck::look()
	 * @see \Rovexo\CbxCore\Framework\Database\Schema\ViewsAndTriggersCheck::look()
	 */
	public static function getTableNamesStatus() {

		try {
			$found = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\Schema\TableNamesCheck::class)->look();
		}
		catch (Throwable $e) {
			return null;
		}

		$status = $found->toRecord();

		try {
			$status += \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\Schema\ViewsAndTriggersCheck::class)->look($found)->toRecord();
		}
		catch (Throwable $e) {
			// An account that may not read views and triggers: the status goes on without them
			$status += array('views' => array(), 'views_not_read' => array(), 'triggers' => array(), 'trigger_tables' => array());
		}

		return $status;

	}

	/**
	 * Renders getTableNamesStatus() as {level,text} lines (same shape as describeMigrationStatus()).
	 *
	 * @param array|null $status
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeTableNamesStatus($status) {

		$lines = array();

		if (!is_array($status) || $status['generation'] === 'none') {
			return $lines;
		}

		$list = function (array $tables) {
			$shown = array_slice($tables, 0, 12);
			$more = count($tables) - count($shown);
			return implode(', ', $shown).(($more > 0) ? ' and '.$more.' more' : '');
		};

		$renamed = count($status['new']) + count($status['both']);

		if ($status['generation'] === 'old') {
			$lines[] = array('level' => 'text', 'text' => 'Table names:             configbox_... / cbcheckout_... ('.count($status['old']).' tables, not renamed yet - the update script that renames them to cbx_... has not run)');
		}
		elseif ($status['generation'] === 'new') {
			$lines[] = array('level' => 'text', 'text' => 'Table names:             cbx_... ('.$renamed.' tables renamed)');
		}
		else {
			$lines[] = array('level' => 'warning', 'text' => 'Table names: the rename is HALF DONE - '.count($status['old']).' tables still have their old name, '.$renamed.' the new one. Parts of the store fail until it is finished. Run configbox:migrate (the script that renames finishes the rest). Still old: '.$list($status['old']));
		}

		if ($status['both']) {
			$lines[] = array('level' => 'warning', 'text' => count($status['both']).' tables are in the database under BOTH names (old and cbx_), which is what an old backup restored on top of a renamed database leaves. The store works with the cbx_ tables; what is in the old ones is not read. Decide which set is current and drop the other: '.$list($status['both']));
		}

		if ($status['generation'] === 'new' && !$status['table_for_old_releases']) {
			$lines[] = array('level' => 'warning', 'text' => 'The small table '.$status['prefix'].'configbox_system_vars is missing. It keeps a release from before the rename from installing a new, empty store beside the data if it is ever started on this database. Do not downgrade without restoring a backup.');
		}

		if (!empty($status['views'])) {
			$lines[] = array('level' => 'warning', 'text' => count($status['views']).' views of this database name renamed tables by their old name and fail when they are read. The update that renames the tables makes such views again; these it could not (the upgrade log has the server\'s message and the statement for each), or they were made after it. Make them again with the cbx_ names: '.$list($status['views']));
		}

		if (!empty($status['triggers'])) {
			$triggers = array();
			foreach ($status['triggers'] as $trigger) {
				$triggers[] = $trigger.(isset($status['trigger_tables'][$trigger]) ? ' (on '.$status['trigger_tables'][$trigger].')' : '');
			}
			$lines[] = array('level' => 'warning', 'text' => count($triggers).' triggers of this database name renamed tables by their old name. Each fails when it fires, and the statement that fired it fails with it (error 1146). Make them again with the cbx_ names (SHOW CREATE TRIGGER gives the statement): '.$list($triggers));
		}

		if ($status['unlisted']) {
			$lines[] = array('level' => 'note', 'text' => count($status['unlisted']).' tables with an old-style name are not ConfigBox\'s own (the store\'s, or a newer version\'s) and keep their names: '.$list($status['unlisted']));
		}

		if (!empty($status['views_not_read'])) {
			$lines[] = array('level' => 'note', 'text' => count($status['views_not_read']).' views of this database cannot be read by the database account (it lacks SHOW VIEW for them), so whether they name a renamed table is not known: '.$list($status['views_not_read']));
		}

		return $lines;

	}

	/**
	 * Charset/collation status of the ConfigBox tables (for a CLI --status or an UI check).
	 * @return array{target:string, totalTables:int, nonConforming:string[]}
	 */
	public static function getCharsetStatus() {
		return array(
			'target' => ConfigboxUpdateHelper::TARGET_COLLATION,
			'totalTables' => count(ConfigboxUpdateHelper::getCbxTableNames()),
			'nonConforming' => ConfigboxUpdateHelper::getNonConformingCharsetTables(),
		);
	}

	/**
	 * Converts every ConfigBox table that is not on the target charset/collation. Platform-agnostic
	 * core shared by the Joomla / WordPress / Magento CLI wrappers (and equivalent to what the admin
	 * "Database Character Set" fixer page does, minus the per-request batching a browser needs).
	 *
	 * @param callable|null $onProgress Optional callback ($tableName, $doneCount, $total) after each
	 *                                  table, so a CLI wrapper can drive a progress bar.
	 * @return array{target:string, converted:string[], total:int}
	 */
	public static function convertCharset($onProgress = null) {

		$tables = ConfigboxUpdateHelper::getNonConformingCharsetTables();
		$total = count($tables);
		$converted = array();

		foreach ($tables as $i => $table) {
			ConfigboxUpdateHelper::convertTableToTargetCharset($table);
			$converted[] = $table;
			if (is_callable($onProgress)) {
				call_user_func($onProgress, $table, $i + 1, $total);
			}
		}

		return array(
			'target' => ConfigboxUpdateHelper::TARGET_COLLATION,
			'converted' => $converted,
			'total' => $total,
		);

	}

	/**
	 * Renders getCharsetStatus() as {level,text} lines (same shape as describeMigrationStatus()).
	 * @param array $status
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeCharsetStatus(array $status) {

		$lines = array();
		$lines[] = array('level' => 'text', 'text' => 'Target character set: '.$status['target']);

		$n = count($status['nonConforming']);
		if ($n === 0) {
			$lines[] = array('level' => 'success', 'text' => 'All '.$status['totalTables'].' ConfigBox tables are on the target character set.');
		}
		else {
			$lines[] = array('level' => 'warning', 'text' => $n.' of '.$status['totalTables'].' ConfigBox tables are not on the target character set:');
			foreach ($status['nonConforming'] as $table) {
				$lines[] = array('level' => 'text', 'text' => '  '.$table);
			}
		}

		return $lines;

	}

	/**
	 * Renders a convertCharset() result as {level,text} lines.
	 * @param array $result
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeCharsetResult(array $result) {

		$lines = array();

		if ($result['total'] === 0) {
			$lines[] = array('level' => 'success', 'text' => 'All ConfigBox tables were already on '.$result['target'].' - nothing to convert.');
		}
		else {
			$lines[] = array('level' => 'success', 'text' => 'Converted '.$result['total'].' table(s) to '.$result['target'].'.');
		}

		return $lines;

	}

	/**
	 * Absolute path of the migration log, whether or not it exists yet.
	 *
	 * @return string
	 */
	public static function getUpgradeLogPath() {
		return KenedoPlatform::p()->getLogPath().'/configbox/configbox_upgrade_errors.log';
	}

	/**
	 * Last lines of the migration log - the "why did it fail" detail for the CLI.
	 *
	 * Migrations log to their own file (configbox_upgrade_errors.log), which is exactly the file nobody
	 * remembers the path of at the moment they need it. Reads from the end so a log grown large over
	 * years still costs one small read.
	 *
	 * @param int $maxLines How many trailing lines to return.
	 * @return array{path:string, exists:bool, lines:string[]}
	 */
	public static function getUpgradeLogTail($maxLines = 40) {

		$path = self::getUpgradeLogPath();

		if (!is_file($path)) {
			return array('path' => $path, 'exists' => false, 'lines' => array());
		}

		// Read at most the last 128 KB; entries are short, so that is far more than $maxLines worth.
		$size = filesize($path);
		$readBytes = 131072;
		$offset = ($size > $readBytes) ? $size - $readBytes : 0;

		$contents = @file_get_contents($path, false, null, $offset);

		if ($contents === false) {
			return array('path' => $path, 'exists' => true, 'lines' => array());
		}

		$lines = preg_split('/\r\n|\r|\n/', trim($contents));
		$lines = array_values(array_filter($lines, function($line) { return trim($line) !== ''; }));

		if (count($lines) > $maxLines) {
			$lines = array_slice($lines, -$maxLines);
		}

		return array('path' => $path, 'exists' => true, 'lines' => $lines);

	}

	/**
	 * Everything worth knowing after a migration threw: which script, the exception chain, the log.
	 *
	 * Called from the CLI's catch block. Deliberately defensive - it runs when something has already
	 * gone wrong, so it must not throw on top of the original failure.
	 *
	 * @param Throwable $e        The exception applyMigrations() re-threw.
	 * @param int       $logLines How many trailing migration-log lines to include.
	 * @return array{failed_script:?string, exception:array<int, array{class:string, message:string, file:string, line:int}>, trace:string, log:array}
	 */
	public static function getMigrationFailureDiagnostics($e, $logLines = 40) {

		$chain = array();
		$current = $e;

		// Walk the previous-exception chain: the useful message is often the innermost one (the DB
		// error), while the outermost is a generic wrapper.
		while ($current instanceof Throwable) {
			$chain[] = array(
				'class'		=> get_class($current),
				'message'	=> $current->getMessage(),
				'file'		=> $current->getFile(),
				'line'		=> $current->getLine(),
			);
			$current = $current->getPrevious();
		}

		try {
			$failedScript = ConfigboxUpdateHelper::getScriptInProgress();
		}
		catch (Throwable $ignored) {
			$failedScript = null;
		}

		try {
			$log = self::getUpgradeLogTail($logLines);
		}
		catch (Throwable $ignored) {
			$log = array('path' => '', 'exists' => false, 'lines' => array());
		}

		return array(
			'failed_script'	=> $failedScript,
			'exception'		=> $chain,
			'trace'			=> $e->getTraceAsString(),
			'log'			=> $log,
		);

	}

	/**
	 * Clears the failed-update freeze so migrations can run again (the configbox:migrate:unblock command).
	 *
	 * @param bool        $clearFreeze Clear failed_update_detected.
	 * @param string|null $setVersion  Move the version pointer (skips scripts at or below it), or NULL.
	 * @param string      $track       'core' or 'customization'.
	 * @return array See ConfigboxUpdateHelper::unblockUpdates().
	 * @throws Exception On an invalid version string.
	 */
	public static function unblockMigrations($clearFreeze = true, $setVersion = null, $track = 'core') {
		return ConfigboxUpdateHelper::unblockUpdates($clearFreeze, $setVersion, $track);
	}

	/**
	 * Builds human-readable message lines describing a getMigrationStatus() result.
	 *
	 * @param array $status The array returned by self::getMigrationStatus().
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeMigrationStatus(array $status) {

		$lines = array();

		if (!empty($status['fresh_install'])) {
			$lines[] = array('level' => 'warning', 'text' => 'No ConfigBox schema found - a fresh install will be performed on the next run.');
			return $lines;
		}

		$lines[] = array('level' => 'text', 'text' => 'Installed core version:  '.($status['installed_version'] !== null ? $status['installed_version'] : '(none)'));
		$lines[] = array('level' => 'text', 'text' => 'Latest shipped version:  '.($status['latest_available_version'] !== null ? $status['latest_available_version'] : '(none)'));

		if ($status['installed_customization_version'] !== null) {
			$lines[] = array('level' => 'text', 'text' => 'Customization version:   '.$status['installed_customization_version']);
		}

		$pendingCount = count($status['pending_core']) + count($status['pending_customization']);

		if ($status['pending_core']) {
			$lines[] = array('level' => 'warning', 'text' => 'Pending core migrations ('.count($status['pending_core']).'): '.implode(', ', $status['pending_core']));
		}

		if ($status['pending_customization']) {
			$lines[] = array('level' => 'warning', 'text' => 'Pending customization migrations ('.count($status['pending_customization']).'): '.implode(', ', $status['pending_customization']));
		}

		// Worth stating plainly: core scripts always run BEFORE customization scripts, so a
		// customization script must cope with a schema core has already migrated.
		if ($status['pending_core'] && $status['pending_customization']) {
			$lines[] = array('level' => 'note', 'text' => 'Core scripts run before customization scripts - the customization scripts above will execute against the already-migrated schema.');
		}

		if ($status['lock_held']) {
			$lines[] = array('level' => 'note', 'text' => 'Another process currently holds the update lock and is applying migrations right now. This is not a stuck state - MySQL frees the lock if that process dies. Re-run in a moment.');
		}

		if ($status['frozen']) {

			$text = 'Updates are FROZEN: a previous run failed (failed_update_detected is set), so no further migrations run.';

			if (!empty($status['failed_script'])) {
				$text .= "\nFailed script: ".$status['failed_script'];
			}

			if (!empty($status['failed_error'])) {
				$text .= "\nError: ".$status['failed_error'];
			}

			$text .= "\nFix the cause, then: configbox:migrate:unblock  (or configbox:migrate --clear-failed-flag to clear and apply in one go).";

			$lines[] = array('level' => 'warning', 'text' => $text);

		}

		// Which names the tables have, and the states that need a person (both names, a rename half done)
		if (isset($status['table_names'])) {
			$tableLines = self::describeTableNamesStatus($status['table_names']);
			$generationLine = array_shift($tableLines);
			if ($generationLine) {
				// Under the versions, where it belongs
				$at = ($status['installed_customization_version'] !== null) ? 3 : 2;
				array_splice($lines, $at, 0, array($generationLine));
			}
			foreach ($tableLines as $tableLine) {
				$lines[] = $tableLine;
			}
		}

		if ($pendingCount === 0 && !$status['frozen']) {
			$lines[] = array('level' => 'success', 'text' => 'ConfigBox is up to date - nothing pending.');
		}

		return $lines;

	}

	/**
	 * Resolves a user selector to a ConfigBox user id, for the "run as this user" CLI option.
	 *
	 * Accepts, in this order of interpretation:
	 *   - an e-mail address (contains '@')            -> matched against the ConfigBox user's e-mail
	 *   - 'platform:<id>' or 'joomla:<id>'            -> a host (Joomla/WP/Magento) user id, mapped to CB
	 *   - a plain integer                             -> treated as a ConfigBox user id directly
	 *
	 * @param string $selector The user selector from the CLI.
	 * @return int The ConfigBox user id.
	 * @throws Exception If the selector cannot be resolved to an existing ConfigBox user.
	 */
	public static function resolveUserId($selector) {

		$selector = trim((string)$selector);

		if ($selector === '') {
			throw new Exception('Empty user selector.');
		}

		// E-mail address.
		if (strpos($selector, '@') !== false) {
			$id = ConfigboxUserHelper::getUserIdByEmail($selector);
			if (!$id) {
				throw new Exception('No ConfigBox user found with e-mail "' . $selector . '".');
			}
			return (int)$id;
		}

		// Host platform user id (Joomla/WP/Magento), mapped to the ConfigBox user.
		if (preg_match('/^(platform|joomla|wp|wordpress|magento):(\d+)$/i', $selector, $m)) {
			$id = ConfigboxUserHelper::getUserIdByPlatformUserId((int)$m[2]);
			if (!$id) {
				throw new Exception('No ConfigBox user is linked to platform user id ' . $m[2] . '.');
			}
			return (int)$id;
		}

		// Plain integer: a ConfigBox user id. Verify it resolves to a real user.
		if (ctype_digit($selector)) {
			$cbUserId = (int)$selector;
			$user = ConfigboxUserHelper::getUser($cbUserId, false, false);
			if (empty($user) || empty($user->id)) {
				throw new Exception('No ConfigBox user found with id ' . $cbUserId . '.');
			}
			return $cbUserId;
		}

		throw new Exception('Could not interpret user selector "' . $selector . '". Use an e-mail, a '
			. 'ConfigBox user id, or platform:<host-user-id>.');

	}

	/**
	 * Reads a value from the ConfigBox system-vars store (#__cbx_system_vars).
	 *
	 * The system-vars store is a low-level key/value table for internal bookkeeping (e.g.
	 * latest_update_version, failed_update_detected, last_cleanup). Values are always strings.
	 * This is NOT the settings/configuration store — for admin-configurable settings use the config
	 * methods below.
	 *
	 * @param string $key The system-var key.
	 * @return string|null The value, or null if the key does not exist.
	 */
	public static function getSystemVar($key) {
		$value = ConfigboxSystemVars::getVar($key);

		return ($value !== null && $value !== '' && self::isSecretSystemVar($key)) ? self::HIDDEN_VALUE : $value;
	}

	/**
	 * Writes a value to the ConfigBox system-vars store.
	 *
	 * Caution: these are internal bookkeeping vars. Setting one to a wrong value (for example a bogus
	 * latest_update_version) can change how ConfigBox behaves on the next init. Intended for support
	 * and recovery (e.g. clearing failed_update_detected) rather than routine configuration.
	 *
	 * @param string $key   The system-var key.
	 * @param string $value The value to store (stored as a string).
	 * @return void
	 * @throws Exception On a database error.
	 */
	public static function setSystemVar($key, $value) {
		ConfigboxSystemVars::setVar($key, (string)$value);
	}

	/**
	 * Lists all system-vars as an ordered key => value map.
	 *
	 * @return array<string,string>
	 */
	public static function listSystemVars() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `key`, `value` FROM `#__cbx_system_vars` ORDER BY `key`");
		$rows = $db->loadAssocList();

		$out = array();
		foreach ($rows as $row) {
			$out[$row['key']] = ((string) $row['value'] !== '' && self::isSecretSystemVar($row['key'])) ? self::HIDDEN_VALUE : $row['value'];
		}

		return $out;

	}

	/** What is shown in the place of a secret */
	const HIDDEN_VALUE = '(hidden)';

	/**
	 * @param string $key
	 * @return bool
	 * @see SystemVariables::isSecret()
	 */
	protected static function isSecretSystemVar($key) {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Data\SystemVariables::class)->isSecret((string) $key);
	}

	// ------------------------------------------------------------------------------------------------
	// Settings / configuration (#__cbx_config, via ConfigboxModelConfig — id is always 1).
	//
	// These operate through the SAME model the admin UI uses, so validation and translatable storage
	// behave exactly like a UI save. The config row is a single record (id=1). Setting one field means
	// loading the whole record, overlaying that field, validating, and storing the whole object — the
	// model's store() writes the entire row and requires every field to be present.
	// ------------------------------------------------------------------------------------------------

	/** The fixed primary key of the single config row. */
	const CONFIG_RECORD_ID = 1;

	/**
	 * Classifies a config property as editable-from-CLI or not, and why.
	 *
	 * Editable scalars live in the config row (string/number/boolean/dropdown/join). Translatables live in
	 * #__cbx_strings (per language). Everything else is layout (groupstart/groupend/note), a
	 * sub-listing (childentries), multi-valued/xref (multiselect), file-backed (image), the key (id),
	 * or hidden (invisible) — none of which this simple get/set pair handles.
	 *
	 * @param array $propDef A single property definition.
	 * @return array{editable: bool, kind: string, reason: string}
	 *   kind is 'scalar' | 'translatable' | 'not-editable'.
	 */
	protected static function classifyConfigProperty(array $propDef) {

		$type = isset($propDef['type']) ? $propDef['type'] : '';

		if (!empty($propDef['invisible'])) {
			return array('editable' => false, 'kind' => 'not-editable', 'reason' => 'hidden (invisible)');
		}

		if (in_array($type, array('string', 'number', 'boolean', 'dropdown', 'join'), true)) {
			return array('editable' => true, 'kind' => 'scalar', 'reason' => $type);
		}

		if ($type === 'translatable') {
			return array('editable' => true, 'kind' => 'translatable', 'reason' => 'translatable (per language)');
		}

		$notEditableReasons = array(
			'groupstart'   => 'layout',
			'groupend'     => 'layout',
			'note'         => 'display only',
			'childentries' => 'sub-listing (managed in its own view)',
			'multiselect'  => 'multi-valued (xref-backed)',
			'image'        => 'file-backed (upload in the UI)',
			'id'           => 'record key',
		);

		$reason = isset($notEditableReasons[$type]) ? $notEditableReasons[$type] : ('type "' . $type . '" not supported by the CLI');

		return array('editable' => false, 'kind' => 'not-editable', 'reason' => $reason);

	}

	/**
	 * Lists all config settings with their type, editability and current value.
	 *
	 * @param string $languageTag Language for translatable values (defaults to the current language).
	 * @return array<int, array{name:string, type:string, editable:bool, reason:string, value:?string}>
	 */
	public static function listConfig($languageTag = '') {

		$model = KenedoModel::getModel('ConfigboxModelConfig');
		$propDefs = $model->getEffectivePropertyDefinitions();

		$languageTag = $languageTag ?: KText::getLanguageTag();
		$record = $model->getRecord(self::CONFIG_RECORD_ID, $languageTag);

		$out = array();

		foreach ($propDefs as $name => $propDef) {

			$class = self::classifyConfigProperty($propDef);

			$value = null;
			if ($class['kind'] === 'scalar') {
				$value = isset($record->$name) ? (string)$record->$name : null;
			}
			elseif ($class['kind'] === 'translatable') {
				$dataFieldKey = $name . '-' . $languageTag;
				$value = isset($record->$dataFieldKey) ? (string)$record->$dataFieldKey : null;
			}

			$out[] = array(
				'name'     => $name,
				'type'     => isset($propDef['type']) ? $propDef['type'] : '',
				'editable' => $class['editable'],
				'reason'   => $class['reason'],
				'value'    => $value,
			);

		}

		return $out;

	}

	/**
	 * Reads a single config setting's current value.
	 *
	 * @param string $key         The setting name.
	 * @param string $languageTag Language for a translatable setting (defaults to the current language).
	 * @return string|null The value, or null if unset; a setting made of several values (order_mails) as JSON.
	 * @throws Exception If the setting name is unknown.
	 */
	public static function getConfig($key, $languageTag = '') {

		$model = KenedoModel::getModel('ConfigboxModelConfig');
		$propDefs = $model->getEffectivePropertyDefinitions();

		if (!isset($propDefs[$key])) {
			throw new Exception('Unknown ConfigBox setting "' . $key . '". Use config:list to see the available settings.');
		}

		$languageTag = $languageTag ?: KText::getLanguageTag();
		$record = $model->getRecord(self::CONFIG_RECORD_ID, $languageTag);

		$class = self::classifyConfigProperty($propDefs[$key]);

		if ($class['kind'] === 'translatable') {
			$dataFieldKey = $key . '-' . $languageTag;
			return isset($record->$dataFieldKey) ? (string)$record->$dataFieldKey : null;
		}

		if (isset($record->$key) && (is_array($record->$key) || is_object($record->$key))) {
			return json_encode($record->$key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}

		return isset($record->$key) ? (string)$record->$key : null;

	}

	/**
	 * Sets a single config setting, running the SAME validation a UI save runs.
	 *
	 * Loads the whole config record, overlays the one field, validates it through the model's
	 * validateData() (exactly as the admin form does), and stores the whole object. Translatable
	 * values are written to #__cbx_strings automatically by the property's own store logic; the
	 * other languages' values are preserved because the full record is loaded first. Clears the cache
	 * afterwards so translatable/setting reads pick up the change.
	 *
	 * @param string $key         The setting name.
	 * @param string $value       The new value.
	 * @param string $languageTag Language for a translatable setting (defaults to the current language).
	 * @return void
	 * @throws Exception If the setting is unknown/not editable, validation fails, or the store fails.
	 */
	public static function setConfig($key, $value, $languageTag = '') {

		$model = KenedoModel::getModel('ConfigboxModelConfig');
		$propDefs = $model->getEffectivePropertyDefinitions();

		if (!isset($propDefs[$key])) {
			throw new Exception('Unknown ConfigBox setting "' . $key . '". Use config:list to see the available settings.');
		}

		$class = self::classifyConfigProperty($propDefs[$key]);
		if (!$class['editable']) {
			throw new Exception('Setting "' . $key . '" is not editable from the CLI (' . $class['reason'] . ').');
		}

		$languageTag = $languageTag ?: KText::getLanguageTag();

		// Load the FULL current record - store() writes the whole row and needs every field present.
		$data = $model->getRecord(self::CONFIG_RECORD_ID, $languageTag);

		// Overlay just the one field.
		if ($class['kind'] === 'translatable') {
			$data->{$key . '-' . $languageTag} = $value;
		}
		else {
			$data->$key = $value;
		}

		// The record and the argument hold plain numbers (decimal point), whatever the language.
		$plainBefore = KenedoPropertyNumber::$readPlainNumbers;
		KenedoPropertyNumber::$readPlainNumbers = true;

		// The exact same validation the admin form runs.
		try {
			$model->prepareForStorage($data);
			$model->validateData($data);
			$model->store($data);
		}
		catch (KenedoValidationException $e) {
			throw new Exception('Validation failed: ' . implode(' ', $e->getMessages()));
		}
		finally {
			KenedoPropertyNumber::$readPlainNumbers = $plainBefore;
		}

		// Settings and translatables are cached; drop the cache so reads see the new value.
		self::clearCache();

	}

	// ------------------------------------------------------------------------------------------------
	// Custom CLI commands — the customization layer's own commands (namespace "configbox custom").
	//
	// Integrators add site-specific CLI commands without touching core: one file at
	// data/customization/cli/commands.php returns an array of command definitions (contract below).
	// Each platform wrapper exposes them under a "custom" namespace (WordPress:
	// `wp configbox custom <command>`) through a DISPATCHER that loads this file only when a custom
	// command is actually invoked. The stock commands never load customization code, so a broken
	// commands.php — a thrown exception, an invalid contract, even a parse error — cannot take the
	// stock suite down; it only breaks the `custom` namespace, with the load error reported there.
	//
	// The definition contract (full guide: docs/customization/com_configbox_custom_cli_commands.md):
	//
	//   return array(
	//       'order-export' => array(                                   // name: [a-z0-9-], hyphenated
	//           'shortdesc' => 'Export recent orders as CSV',           // one-liner for the listing
	//           'synopsis'  => '<days> [--format=<fmt>]',               // optional, shown in the listing
	//           'callback'  => function (array $args, array $options) { // the command itself
	//               echo "...\n";                                       // print to stdout
	//               return 0;                                           // exit code; null counts as 0
	//           },
	//       ),
	//   );
	//
	// The callback receives the positional args (after the command name) and the option flags the
	// wrapper collected, echoes its own output, and returns an exit code. Kenedo is fully booted by
	// the time it runs, so all ConfigBox classes/helpers are available.
	// ------------------------------------------------------------------------------------------------

	/**
	 * Returns how a CBX CLI command is invoked on the RUNNING platform.
	 *
	 * Every host reaches the same command suite through its own console binary, so any message that
	 * tells an operator to run something has to name the binary of the platform it is printed on.
	 * Hardcoding Joomla's `php cli/joomla.php` — as this helper, the OpenAPI/Postman exports and the
	 * API's own refusals all used to — hands a WordPress or Magento operator a command their site
	 * does not have.
	 *
	 * Pass the command name to get a complete invocation; omit it for the bare binary. Note the
	 * WordPress suite is `wp configbox <group> <verb>` (spaces), not the `configbox:group:verb`
	 * colon form the other two use, so the command name is translated to match.
	 *
	 * @param string $command Command name in canonical colon form, e.g. 'configbox:generate-types'.
	 * @return string e.g. 'php cli/joomla.php configbox:generate-types', 'php bin/magento
	 *                configbox:generate-types', 'wp configbox generate-types'.
	 */
	public static function getCliInvocation($command = '') {
		return Cbx::get(\Rovexo\CbxCore\Framework\Console\CommandLine::class)->write((string) $command);
	}

	/**
	 * Returns the path of the customization layer's CLI commands file.
	 *
	 * The file is optional — most installs do not have one. It lives in the upgrade-safe
	 * customization layer (KenedoPlatform::p()->getDirCustomization()), so it survives updates and is
	 * the integrator's own code, never shipped by ConfigBox.
	 *
	 * @return string Absolute path of data/customization/cli/commands.php (existing or not).
	 */
	public static function getCustomCliCommandsPath() {
		return Cbx::get(\Rovexo\CbxCore\Framework\Console\CustomCommands::class)->getFile();
	}

	/**
	 * Loads and validates the customization layer's CLI command definitions.
	 *
	 * Returns an empty array when the commands file does not exist (the normal case). When it exists,
	 * the file is include()'d and its return value validated against the contract documented above.
	 * Contract violations throw with a message that names the file and the exact violation, so the
	 * integrator can fix it without digging. Anything the file itself throws (including a PHP parse
	 * error — a Throwable since PHP 7) propagates to the caller.
	 *
	 * IMPORTANT for wrappers: call this lazily — only when the operator actually invokes a custom
	 * command — and catch Throwable around it. That is what keeps the stock commands unaffected by a
	 * broken customization file.
	 *
	 * @return array<string, array{shortdesc:string, synopsis:string, callback:callable}> Keyed by
	 *   command name, in the file's order.
	 * @throws Throwable If the file violates the contract, or whatever the file itself throws.
	 */
	public static function loadCustomCliCommands() {
		return Cbx::get(\Rovexo\CbxCore\Framework\Console\CustomCommands::class)->getAll();
	}

	/**
	 * Runs one custom CLI command definition and normalizes its exit code.
	 *
	 * The callback prints its own output (echo) and may return an int exit code; null (a plain
	 * return-less function) counts as success. Exceptions are NOT caught here — the platform wrapper
	 * catches Throwable and renders the failure in its own console style, keeping one custom
	 * command's crash contained to that command.
	 *
	 * @param array{callback:callable} $def  A definition as returned by loadCustomCliCommands().
	 * @param string[] $args    Positional arguments after the command name.
	 * @param array<string, string|bool> $options Option flags (--key=value and boolean --flag).
	 * @return int The exit code (0 = success).
	 * @throws Throwable Whatever the callback throws.
	 */
	public static function executeCustomCliCommand(array $def, array $args, array $options) {

		return Cbx::get(\Rovexo\CbxCore\Framework\Console\CustomCommandRunner::class)->run(
			$def + array('name' => '', 'shortdesc' => '', 'synopsis' => '', 'longdesc' => '', 'permission' => ''),
			$args,
			$options
		);

	}

	// ------------------------------------------------------------------------------------------------
	// Type generation
	// ------------------------------------------------------------------------------------------------

	/**
	 * Regenerates the record classes and JSON schemas for one artifact set.
	 *
	 * @param string $mode ConfigboxTypeGenerator::MODE_BASE - the only mode; kept as a parameter so
	 *                     signatures stay stable (the per-install 'overlay' set was removed)
	 * @param bool $ignoreCustomization Build from stock definitions only - the packagers' setting,
	 *                     so a release cannot ship an install's customization amendments
	 * @param string|null $outputDir Write somewhere other than components/com_configbox/generated/
	 *                     (a package staging area); null writes the canonical, committed set
	 * @return array{written: string[], removed: string[]}
	 * @throws Exception if an output directory is not writable
	 */
	public static function generateTypes($mode = ConfigboxTypeGenerator::MODE_BASE, $ignoreCustomization = false, $outputDir = null) {
		$generator = new ConfigboxTypeGenerator(null, $ignoreCustomization);

		if ($outputDir !== null) {
			$generator->setOutputDir($outputDir);
		}

		$result = $generator->write($mode);

		// Carried out so the command can warn about custom property types that never said how they
		// are stored - their generated columns are a guess, and a silent guess is the failure mode
		// the customization layer can least afford.
		$result['undeclared'] = $generator->getUndeclaredStorage();

		// Only ever non-empty on a stock build: customization classes that shaped the output anyway
		// because they shadow stock ones. The command turns these into a warning - output built
		// through them is not the guaranteed-stock set the flag promises.
		$result['customizationSourced'] = $generator->getCustomizationSourcedClasses();

		return $result;
	}

	/**
	 * Reports whether the committed artifacts still match the definitions, writing nothing.
	 *
	 * @param string $mode ConfigboxTypeGenerator::MODE_BASE - the only mode; kept as a parameter so
	 *                     signatures stay stable (the per-install 'overlay' set was removed)
	 * @param bool $ignoreCustomization Compare against a STOCK build instead of the effective one -
	 *                     answers "are the committed artifacts free of this install's customization?"
	 * @return array[] One entry per drifted file, empty when everything is current
	 * @throws Exception
	 */
	public static function checkTypes($mode = ConfigboxTypeGenerator::MODE_BASE, $ignoreCustomization = false) {
		$generator = new ConfigboxTypeGenerator(null, $ignoreCustomization);
		return $generator->check($mode);
	}

	/**
	 * Reports properties whose declared dataType/nullable disagrees with the live table.
	 *
	 * @param bool $ignoreCustomization Diagnose the stock definitions only - customization-added
	 *                     fields and models are then not compared against their columns
	 * @return array[] One entry per mismatch, empty when the definitions describe the schema
	 * @throws Exception
	 */
	public static function reportTypeSchemaDrift($ignoreCustomization = false) {
		$generator = new ConfigboxTypeGenerator(null, $ignoreCustomization);
		return $generator->reportSchemaDrift();
	}

	/**
	 * Builds human-readable message lines describing a generateTypes() result.
	 *
	 * @param array $result The array returned by self::generateTypes().
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeTypeGenerationResult(array $result) {

		$lines = array();

		if (!$result['written'] && !$result['removed']) {
			$lines[] = array('level' => 'success', 'text' => 'Generated types are already up to date.');
			return array_merge($lines, self::describeUndeclaredStorage($result), self::describeCustomizationSourced($result));
		}

		foreach ($result['written'] as $path) {
			$lines[] = array('level' => 'text', 'text' => '  + '.$path);
		}

		foreach ($result['removed'] as $path) {
			$lines[] = array('level' => 'text', 'text' => '  - '.$path.' (no longer generated)');
		}

		$lines[] = array('level' => 'success', 'text' => 'Wrote '.count($result['written']).' file(s), removed '.count($result['removed']).'.');

		$lines = array_merge($lines, self::describeUndeclaredStorage($result), self::describeCustomizationSourced($result));

		return $lines;

	}

	/**
	 * Warns about customization classes that shaped a STOCK build anyway (class shadowing).
	 *
	 * @param array $result A generateTypes() result
	 * @return array<int, array{level:string, text:string}>
	 */
	protected static function describeCustomizationSourced(array $result) {

		if (empty($result['customizationSourced'])) {
			return array();
		}

		$lines = array();

		foreach ($result['customizationSourced'] as $class => $file) {
			$lines[] = array('level' => 'text', 'text' => sprintf('  %-40s %s', $class, $file));
		}

		$lines[] = array(
			'level' => 'warning',
			'text' => count($result['customizationSourced']).' class(es) loaded from the customization layer took part '
				.'in this stock build - they shadow stock classes, and what they answer (storage, data types, select '
				.'lists) is baked into the output. The artifacts are only as stock as these classes let them be; for a '
				.'guaranteed-stock set, generate from a checkout without these overrides installed.',
		);

		return $lines;

	}

	/**
	 * Builds human-readable message lines describing a checkTypes() result.
	 *
	 * @param array $drift The array returned by self::checkTypes().
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeTypeDrift(array $drift) {

		if (!$drift) {
			return array(array('level' => 'success', 'text' => 'Generated types are up to date.'));
		}

		$lines = array();

		foreach ($drift as $item) {
			$lines[] = array('level' => 'text', 'text' => '  '.$item['reason'].': '.$item['path']);
		}

		// Deliberately NOT a flat "regenerate and commit": the artifacts encode the language set and
		// customization models of the site that generated them, so a regeneration from a site with a
		// different set is drift of its own and must not be committed (see the --check note in
		// com_configbox_cli_commands.md). Name both outcomes and let the operator tell them apart.
		$lines[] = array(
			'level' => 'error',
			'text' => count($drift).' generated file(s) do not match the current definitions. If the '
				.'definitions changed, run "'.self::getCliInvocation('configbox:generate-types').'" and '
				.'commit the result. If this site simply has a different language or customization set '
				.'than the one the artifacts were generated on, that is expected — do NOT commit a '
				.'regeneration from here.',
		);

		return $lines;

	}

	/**
	 * Builds human-readable message lines describing a reportTypeSchemaDrift() result.
	 *
	 * Each row names both sides of the disagreement: the model and property (with its property type)
	 * that would carry a 'dataType' / 'nullable' override, and the table and column (with its real
	 * column type) that the definition is meant to describe.
	 *
	 * @param array $mismatches The array returned by self::reportTypeSchemaDrift().
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeSchemaDrift(array $mismatches) {

		if (!$mismatches) {
			return array(array('level' => 'success', 'text' => 'Every column-backed property matches its table.'));
		}

		// Wide enough that no value is truncated or pushed out of its column - the longest model
		// name in the product is 41 characters, and a table.column can reach the high forties.
		$format = '  %-44s %-34s %-16s %-54s %-26s %-10s %-12s %s';

		$lines = array();
		$lines[] = array('level' => 'text', 'text' => sprintf($format,
			'MODEL', 'PROPERTY', 'PROP TYPE', 'TABLE.COLUMN', 'COLUMN TYPE', 'ISSUE', 'DECLARED', 'ACTUAL'));

		foreach ($mismatches as $item) {
			$lines[] = array('level' => 'text', 'text' => sprintf($format,
				isset($item['model']) ? $item['model'] : $item['entity'],
				$item['field'],
				isset($item['propertyType']) ? $item['propertyType'] : '-',
				(isset($item['table']) ? $item['table'] : '?').'.'.$item['field'],
				isset($item['columnType']) ? $item['columnType'] : '-',
				$item['issue'],
				$item['declared'],
				$item['actual']
			));
		}

		$lines[] = array(
			'level' => 'note',
			'text' => count($mismatches).' propert(ies) disagree with the database. Add an explicit '
				."'dataType' / 'nullable' to those definitions, or correct the schema if the definition is right.",
		);

		return $lines;

	}


	/**
	 * Warns about custom property types that inherited their storage rather than declaring it.
	 *
	 * @param array $result A generateTypes() result
	 * @return array<int, array{level:string, text:string}>
	 */
	protected static function describeUndeclaredStorage(array $result) {

		if (empty($result['undeclared'])) {
			return array();
		}

		$lines = array();

		foreach ($result['undeclared'] as $item) {
			$lines[] = array('level' => 'text', 'text' => sprintf('  %-24s %-28s type "%s" (%s)',
				$item['entity'], $item['field'], $item['type'], $item['class']));
		}

		$lines[] = array(
			'level' => 'warning',
			'text' => count($result['undeclared']).' propert(ies) use a custom type that does not declare '
				.'getStorageKind() or getDefaultDataType(), so their generated column type is the inherited '
				.'default (varchar(255)) rather than anything the type actually chose. Declare them on the '
				.'property class - see docs/technical/com_configbox_type_generation.md.',
		);

		return $lines;

	}

	/**
	 * Finds `#__cbx_strings` rows whose owning record no longer exists.
	 *
	 * WHY THEY HAPPEN. A translatable value lives in `#__cbx_strings`, keyed by langType + the
	 * record id - not on the record. Deleting through a model runs
	 * KenedoPropertyTranslatable::delete() and takes the strings with it; deleting the ROW with raw
	 * SQL does not, and the strings stay forever with nothing pointing at them.
	 *
	 * WHY IT MATTERS BEYOND TIDINESS. The translation cache loads the ENTIRE strings table for a
	 * language, so every orphan is re-read into memory on every request that renders anything. This
	 * install had reached 13,522 of them against ~600 live rows.
	 *
	 * WHICH TYPES ARE CHECKED. The map is DERIVED from the models - every translatable property's
	 * `langType`, paired with its model's own table and key. A hand-kept list is the kind that
	 * silently stops covering a field somebody added later. A type no model claims is reported and
	 * left ALONE: unknown ownership means it cannot be shown to be an orphan.
	 *
	 * @return array{types: list<array{type: int, owner: string, rows: int, orphans: int}>, orphans: int, unmapped: int[]}
	 */
	public static function getOrphanedStringStatus() {

		$db = KenedoPlatform::getDb();
		$owners = self::getStringTypeOwners();

		$db->setQuery("SELECT `type`, COUNT(*) AS `rows` FROM `#__cbx_strings` GROUP BY `type` ORDER BY `type`");
		$counts = $db->loadObjectList();

		$types = array();
		$unmapped = array();
		$total = 0;

		foreach ((array) $counts as $row) {

			$type = (int) $row->type;

			if (!isset($owners[$type])) {
				$unmapped[] = $type;
				continue;
			}

			$owner = $owners[$type];

			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_strings` s
				LEFT JOIN ".$db->getQuoted($owner['table'])." t ON t.".$db->getQuoted($owner['key'])." = s.`key`
				WHERE s.`type` = ".$type." AND t.".$db->getQuoted($owner['key'])." IS NULL");

			$orphans = (int) $db->loadResult();

			if (!$orphans) {
				continue;
			}

			$total += $orphans;

			$types[$type] = array(
				'type' => $type,
				'owner' => $owner['model'].'.'.$owner['property'],
				'rows' => (int) $row->rows,
				'orphans' => $orphans,
			);
		}

		return array('types' => $types, 'orphans' => $total, 'unmapped' => $unmapped);
	}

	/**
	 * Deletes the orphaned rows getOrphanedStringStatus() reports, and purges the cache after.
	 *
	 * Deleted per type with the same LEFT JOIN that identified them, so the delete can only ever
	 * remove rows the status call would have listed - there is no window where a record created
	 * between the two calls looks like an orphan.
	 *
	 * @return array{deleted: int, types: array}
	 */
	public static function purgeOrphanedStrings() {

		$db = KenedoPlatform::getDb();
		$owners = self::getStringTypeOwners();
		$status = self::getOrphanedStringStatus();

		$deleted = 0;
		$perType = array();

		foreach ($status['types'] as $type => $info) {

			$owner = $owners[$type];

			$db->setQuery("DELETE s FROM `#__cbx_strings` s
				LEFT JOIN ".$db->getQuoted($owner['table'])." t ON t.".$db->getQuoted($owner['key'])." = s.`key`
				WHERE s.`type` = ".(int) $type." AND t.".$db->getQuoted($owner['key'])." IS NULL");
			$db->query();

			$perType[$type] = $info;
			$deleted += $info['orphans'];
		}

		if ($deleted) {
			ConfigboxCacheHelper::purgeCache();
		}

		return array('deleted' => $deleted, 'types' => $perType);
	}

	/**
	 * Removes - or, dry, only reports - the upload files no stored selection names any more. The
	 * maintenance cleanup runs the same sweep on its schedule; this is the on-demand and the
	 * look-first way.
	 *
	 * @param bool $dryRun Report only
	 * @param int|null $minAgeHours Files modified more recently are kept; null for the default grace
	 *                              period (ConfigboxQuestionUpload::SWEEP_MIN_AGE_SECONDS, a day)
	 * @return array The report of ConfigboxQuestionUpload::sweepOrphanedFiles()
	 * @see ConfigboxQuestionUpload::sweepOrphanedFiles()
	 */
	public static function sweepOrphanedUploads($dryRun = false, $minAgeHours = null) {

		// The question type classes load lazily, by type name, through the question class
		$uploadType = ConfigboxQuestion::getTypeClassName('upload');

		if ($uploadType === null) {
			throw new Exception('The upload question type is not available on this install, so there is no upload folder to sweep.');
		}

		$minAgeSeconds = ($minAgeHours === null)
			? ConfigboxConfigurationLinks::getUploadGraceSeconds($uploadType::SWEEP_MIN_AGE_SECONDS)
			: max(0, (int) $minAgeHours) * 3600;

		return $uploadType::sweepOrphanedFiles($minAgeSeconds, $dryRun);

	}

	/**
	 * langType => the model and table whose id the strings `key` column points at.
	 *
	 * Built from the models themselves. A langType two different fields declare (getLangTypeClashes()) has no
	 * single owner: it is left out, so the purge never takes one field's rows for orphans of the other.
	 *
	 * @return array<int, array{table: string, key: string, model: string, property: string}>
	 */
	protected static function getStringTypeOwners() {

		$owners = array();
		$clashing = self::getLangTypeClashes()['clashes'];

		foreach (ConfigboxEntityApiHelper::getEntityModels() as $model) {

			foreach ($model->getProperties() as $property) {

				if ($property->getType() !== 'translatable') {
					continue;
				}

				$langType = (int) $property->getPropertyDefinition('langType', 0);

				if (!$langType || isset($owners[$langType]) || isset($clashing[$langType])) {
					continue;
				}

				$owners[$langType] = array(
					'table' => $model->getTableName(),
					'key' => $model->getTableKey(),
					'model' => \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model),
					'property' => $property->propertyName,
				);
			}
		}

		return $owners;
	}

	/**
	 * The language types of every translatable field - `configbox:strings:check`.
	 *
	 * A translatable text is stored in `#__cbx_strings` under its field's langType and the record's id. Two
	 * fields with one langType therefore write into the same rows wherever their records' ids meet: saving one deletes
	 * or overwrites the other (3.8.590: Store information's imprint and a question's info unit shared 166, and saving
	 * question 1 wiped the imprint of store 1). Each translatable field needs a type of its own.
	 *
	 * Walks every model file of the component and of the customization folder (models/), loads it and reads
	 * getProperties() - which includes a store's own fields (model_property_customization) - and collects each
	 * translatable property's langType. One field reached through two models of the same table (and the same
	 * property name) is one owner, not a clash.
	 *
	 * @return array{types: array, clashes: array, skipped: string[]} types: langType => owners (model, table,
	 *               property), sorted; clashes: the langTypes with more than one owner; skipped: models that could not
	 *               be loaded, with the reason
	 */
	public static function getLangTypeClashes() {

		// The component's models by short name (a model that moved under the namespace is one of them), then the store's files
		$files = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model');
		$customDir = KenedoPlatform::p()->getDirCustomization().'/models';
		if (is_dir($customDir)) {
			$files = array_merge($files, glob($customDir.'/*.php') ?: array());
		}

		$types = array();
		$skipped = array();
		$seenClasses = array();

		foreach ($files as $file) {

			$base = basename($file, '.php');

			try {
				$model = KenedoModel::getModel('ConfigboxModel'.$base);
			}
			catch (Throwable $e) {
				$skipped[] = $base.': '.$e->getMessage();
				continue;
			}

			if (!$model instanceof KenedoModel || isset($seenClasses[\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model)])) {
				continue;
			}
			$seenClasses[\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model)] = true;

			try {
				$properties = $model->getProperties();
				$table = (string) $model->getTableName();
			}
			catch (Throwable $e) {
				$skipped[] = $base.': '.$e->getMessage();
				continue;
			}

			foreach ($properties as $property) {

				if ($property->getType() !== 'translatable') {
					continue;
				}

				$langType = (int) $property->getPropertyDefinition('langType', 0);
				if (!$langType) {
					continue;
				}

				// One field, two models over its table: one owner
				$ownerKey = $table.'.'.$property->propertyName;
				if (isset($types[$langType][$ownerKey])) {
					continue;
				}

				$types[$langType][$ownerKey] = array(
					'model' => \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model),
					'table' => $table,
					'property' => (string) $property->propertyName,
				);
			}
		}

		ksort($types);

		$clashes = array();
		foreach ($types as $langType => $owners) {
			$types[$langType] = array_values($owners);
			if (count($owners) > 1) {
				$clashes[$langType] = array_values($owners);
			}
		}

		return array('types' => $types, 'clashes' => $clashes, 'skipped' => $skipped);
	}

	/**
	 * `configbox:strings:check` as printable lines: each clash with its fields, or that every field has a type of its
	 * own; with $list every type in use.
	 *
	 * @param array $result getLangTypeClashes()
	 * @param bool  $list   Also list every language type and its field
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeLangTypeClashes(array $result, $list = false) {

		$lines = array();
		$describe = function($owner) {
			return $owner['model'].'.'.$owner['property'].' ('.$owner['table'].')';
		};

		if ($list) {
			foreach ($result['types'] as $langType => $owners) {
				$lines[] = array('level' => 'text', 'text' => sprintf('  %4d  %s', $langType, implode(', ', array_map($describe, $owners))));
			}
		}

		foreach ($result['skipped'] as $skipped) {
			$lines[] = array('level' => 'note', 'text' => 'Model not checked - it could not be loaded: '.$skipped);
		}

		if (!$result['clashes']) {
			$lines[] = array('level' => 'success', 'text' => 'Every translatable field has a language type of its own ('.count($result['types']).' types in use).');
			return $lines;
		}

		foreach ($result['clashes'] as $langType => $owners) {
			$lines[] = array('level' => 'error', 'text' => 'Language type '.$langType.' is used by '.count($owners).' fields: '.implode(', ', array_map($describe, $owners))
				.'. Their texts overwrite each other wherever their record ids meet.');
		}

		$lines[] = array('level' => 'note', 'text' => 'Give each translatable field a langType no other field uses, and move the stored rows with a migration '
			.'(see helpers/updates/3.8.590.php). The ranges taken are listed in docs/customization/com_configbox_property_definitions.md.');

		return $lines;
	}

	// ---------------------------------------------------------------------------------------------
	// Product transfer
	// ---------------------------------------------------------------------------------------------
	//
	// THE DECISIONS AND THE WORDING LIVE HERE, not in the host wrappers. Three hosts run these commands
	// and a fourth surface (MCP) shares the rule they enforce, so a refusal that is worded - or decided -
	// per host is three chances to disagree about when an import is allowed. The wrappers own only their
	// own I/O: parsing arguments, printing lines, choosing an exit code, and asking a human when there is
	// one to ask.
	//
	// @see ConfigboxProductTransferHelper           the package format and the export
	// @see ConfigboxProductTransferValidationHelper what is checked before anything is written
	// @see ConfigboxProductTransferImportHelper     the import itself

	/**
	 * Removes the agent activity entries that are older than the store keeps them. What
	 * `configbox:agentlog:prune` runs, and the maintenance cleanup on its schedule.
	 *
	 * @param bool     $dryRun     Count what would go, remove nothing.
	 * @param int|null $days       Instead of the setting "Keep agent activity for this many days" (0 = for good).
	 * @param int|null $detailDays Instead of the setting for the finest entries (0 = as long as the rest).
	 * @return array days, detailDays, expired, expiredDetail, removed, remaining
	 * @see ConfigboxAgentLogHelper::prune()
	 */
	public static function pruneAgentLog($dryRun = false, $days = null, $detailDays = null) {
		return ConfigboxAgentLogHelper::prune($dryRun, $days, $detailDays);
	}

	/**
	 * Links the earlier agent activity to the quotes and orders it led to - what
	 * `configbox:agentlog:link` runs (the 3.8.96 update did it once). Idempotent.
	 *
	 * @return array entries (quotes and orders looked at), links (written now)
	 */
	public static function linkAgentLog() {
		return ConfigboxAgentLogHelper::linkAllLeadUps();
	}

	// ---------------------------------------------------------------------------------------------
	// Sample data
	// ---------------------------------------------------------------------------------------------

	/**
	 * Seeds the sample data - what `configbox:sampledata:seed` runs on every host. The host wrapper
	 * parses its arguments into these options, prints the lines and picks the exit code
	 * (sampleDataExitCode()); everything else is decided here and in ConfigboxSampleDataHelper.
	 *
	 * @param array $options layer (demo | suite | all), section (comma-separated names, or an array),
	 *                       dryRun, reset, force, report (bool each), onLine (callable($level, $text))
	 * @return array ConfigboxSampleDataHelper::seed()
	 */
	public static function seedSampleData(array $options = array()) {

		$sections = isset($options['section']) ? $options['section'] : array();

		if (!is_array($sections)) {
			$sections = array_filter(array_map('trim', explode(',', (string) $sections)), 'strlen');
		}

		return ConfigboxSampleDataHelper::seed(array(
			'layer'    => !empty($options['layer']) ? strtolower(trim((string) $options['layer'])) : ConfigboxSampleDataHelper::LAYER_DEMO,
			'sections' => array_map('strtolower', array_values($sections)),
			'dryRun'   => !empty($options['dryRun']),
			'reset'    => !empty($options['reset']),
			'force'    => !empty($options['force']),
			'report'   => !empty($options['report']),
			'onLine'   => isset($options['onLine']) ? $options['onLine'] : null,
		));
	}

	/**
	 * The exit code of a seed: 0 = done (also when nothing had to change), 1 = refused or a section
	 * failed, 2 = done, but something was skipped (an account the host does not know, say).
	 *
	 * @param array $report seedSampleData()
	 * @return int
	 */
	public static function sampleDataExitCode(array $report) {

		if (empty($report['ok'])) {
			return 1;
		}

		return !empty($report['totals']['skipped']) ? 2 : 0;
	}

	/**
	 * The closing line of a seed. Says nothing of what did not happen: a run that changed nothing
	 * reads "Done. Everything was there already", with the number of records it found.
	 *
	 * @param array $report seedSampleData()
	 * @return string
	 */
	public static function describeSampleDataResult(array $report) {

		// A release install has no sampledata folder: the reason, on its own.
		if (!empty($report['unavailable'])) {
			return implode(' / ', (array) $report['errors']);
		}

		if (empty($report['ok'])) {
			return 'Not done: '.implode(' / ', (array) $report['errors']);
		}

		$totals = $report['totals'];
		$changed = $totals['created'] + $totals['updated'] + $totals['removed'];

		if (!$changed && !$totals['skipped']) {
			return 'Done. Everything was there already ('.$totals['unchanged'].' records left alone).';
		}

		return (!empty($report['dryRun']) ? 'Dry run - nothing was written. It would be: ' : 'Done. ').ConfigboxSampleDataHelper::describeCounts($totals).'.';
	}

	/**
	 * The inventory as lines: per layer, each kind with its number or its breakdown.
	 *
	 * @param array $inventory ConfigboxSampleDataHelper::getInventory()
	 * @return string[]
	 */
	public static function describeSampleDataInventory(array $inventory) {

		$lines = array();

		foreach ($inventory as $layer => $kinds) {

			$lines[] = ucfirst($layer).' layer';

			foreach ($kinds as $kind => $value) {

				if (is_array($value)) {
					$bits = array();
					foreach ($value as $state => $number) {
						$bits[] = $number.' '.$state;
					}
					$value = array_sum($value).($bits ? ' ('.implode(', ', $bits).')' : '');
				}

				$lines[] = '  '.str_pad($kind, 36).$value;
			}
		}

		return $lines;
	}

	/**
	 * Every product an export could name, for `--list`.
	 *
	 * @return list<array{id:int, sku:string, title:string, status:string}>
	 */
	public static function listExportableProducts() {

		$model = KenedoModel::getModel('ConfigboxModelProducts');
		$products = $model->getRecords();

		$rows = array();

		foreach ($products as $product) {
			$rows[] = array(
				'id'     => (int) $product->id,
				'sku'    => (string) ($product->sku ?? ''),
				'title'  => ConfigboxProductTransferHelper::getRecordTitle($product),
				'status' => !empty($product->published) ? 'published' : 'unpublished',
			);
		}

		return $rows;

	}

	/**
	 * Turns whatever the caller named into product ids, or explains why it cannot.
	 *
	 * AN AMBIGUOUS SKU IS REFUSED, NOT RESOLVED. SKUs are not unique in this schema, so picking the first
	 * match would write a package that is right today and wrong tomorrow - and the operator would have no
	 * way to know which product they exported. The candidates are returned so the caller can list them.
	 *
	 * @param string[] $skus
	 * @param int[]    $ids
	 * @return array{ids:int[], error:string, candidates:array}
	 */
	public static function resolveExportTargets(array $skus, array $ids) {

		$resolved = array();

		foreach ($ids as $id) {
			if ((int) $id > 0) {
				$resolved[] = (int) $id;
			}
		}

		foreach ($skus as $sku) {

			$sku = (string) $sku;

			if ($sku === '') {
				continue;
			}

			$matches = array();

			foreach (self::listExportableProducts() as $row) {
				if ($row['sku'] === $sku) {
					$matches[] = $row;
				}
			}

			if (!$matches) {
				return array('ids' => array(), 'error' => KText::sprintf('No product has the SKU %s.', $sku), 'candidates' => array());
			}

			if (count($matches) > 1) {
				return array(
					'ids'        => array(),
					'error'      => KText::sprintf('The SKU %s matches %s products. Export them by id instead.', $sku, count($matches)),
					'candidates' => $matches,
				);
			}

			$resolved[] = (int) $matches[0]['id'];

		}

		return array('ids' => array_values(array_unique($resolved)), 'error' => '', 'candidates' => array());

	}

	/**
	 * Writes a package. A thin pass-through, so every host reports the same fields.
	 *
	 * @param int[]  $productIds
	 * @param string $path
	 * @return array{path:string, products:array, fileCount:int, bytes:int}
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function exportProductPackage(array $productIds, $path) {

		$result = ConfigboxProductTransferHelper::exportProducts($productIds, $path);

		$result['bytes'] = is_file($result['path']) ? filesize($result['path']) : 0;

		return $result;

	}

	/**
	 * What importing a package would do. Changes nothing.
	 *
	 * @param string $path
	 * @param string $mode  'new' or 'exact'
	 * @param bool   $newIds Give clashing ids new ones instead of overwriting other products' records
	 * @return array{findings:array[], resolvedReferences:array, products:array[], canProceed:bool, warningKinds:string[], reassignIds:array, hasIdConflicts:bool} As ConfigboxProductTransferValidationHelper::validatePackage returns it
	 * @throws KenedoValidationException
	 */
	public static function checkProductPackage($path, $mode, $newIds = false) {

		return ConfigboxProductTransferValidationHelper::validatePackage($path, $mode, array(
			'reassignConflictingIds' => ($newIds && $mode === ConfigboxProductTransferImportHelper::MODE_EXACT),
		));

	}

	/**
	 * @param string $mode
	 * @return bool Whether it is one of the two the importer knows
	 */
	public static function isTransferMode($mode) {

		return in_array($mode, array(
			ConfigboxProductTransferImportHelper::MODE_NEW,
			ConfigboxProductTransferImportHelper::MODE_EXACT,
		), true);

	}

	/**
	 * The check's findings as printable lines, grouped so a blocker cannot read like a notice.
	 *
	 * @param array $validation
	 * @param string $mode
	 * @param bool  $newIds
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describePackageCheck(array $validation, $mode, $newIds = false) {

		$lines = array();

		foreach ($validation['products'] as $product) {

			$bits = array();

			foreach ($product['counts'] as $what => $howMany) {
				$bits[] = $howMany.' '.$what;
			}

			$lines[] = array('level' => 'line', 'text' => '  '.$product['label'].' - '.implode(', ', $bits));

		}

		if (!$validation['findings']) {
			$lines[] = array('level' => 'line', 'text' => 'The check found nothing to report.');
		}

		$headings = array(
			ConfigboxProductTransferValidationHelper::LEVEL_BLOCKER => array('error', 'Cannot import'),
			ConfigboxProductTransferValidationHelper::LEVEL_WARNING => array('warning', 'Your decision'),
			ConfigboxProductTransferValidationHelper::LEVEL_NOTICE  => array('line', 'For information'),
		);

		foreach ($headings as $level => $heading) {

			$messages = array();

			foreach ($validation['findings'] as $finding) {
				if ($finding['level'] === $level) {
					$messages[] = $finding['message'];
				}
			}

			if (!$messages) {
				continue;
			}

			$lines[] = array('level' => 'line', 'text' => $heading[1].':');

			foreach ($messages as $message) {
				$lines[] = array('level' => $heading[0], 'text' => '  * '.$message);
			}

		}

		// The way out of an id clash, named by the flag the caller would have to pass.
		if (!$validation['canProceed'] && !$newIds && !empty($validation['hasIdConflicts'])
			&& $mode === ConfigboxProductTransferImportHelper::MODE_EXACT) {
			$lines[] = array('level' => 'warning', 'text' =>
				'Some of those are id clashes with other products. The new-ids option imports those items under new ids instead, leaving the other products alone.');
		}

		return $lines;

	}

	/**
	 * Whether an import may run, and if not, why not - the rule all four surfaces share.
	 *
	 * BLOCKERS always refuse. WARNINGS refuse unless somebody has accepted them: a tick per kind on the
	 * screen, a prompt or --force on a CLI, acknowledge_warnings over MCP. NOTICES are printed. "No answer
	 * means no", because an exact-mode import deletes records and can take live cart rows with them.
	 *
	 * @param array $validation
	 * @param bool  $accepted     Whether the warnings have been accepted deliberately
	 * @param bool  $interactive  Whether there is somebody to ask (changes only the wording)
	 * @return array{allowed:bool, reason:string}
	 */
	public static function mayImportPackage(array $validation, $accepted, $interactive = false) {

		if (!$validation['canProceed']) {
			return array(
				'allowed' => false,
				'reason'  => KText::_('Refused: this package cannot be imported as it is. Resolve the blocking issues above.'),
			);
		}

		if ($validation['warningKinds'] && !$accepted) {
			return array(
				'allowed' => false,
				'reason'  => $interactive
					? KText::_('Aborted; nothing was imported.')
					: KText::_('Refused: there are warnings and nobody here to acknowledge them. Re-run with --force if you accept them, or with --dry-run to read them again.'),
			);
		}

		return array('allowed' => true, 'reason' => '');

	}

	/**
	 * Imports every product in a package, one transaction each.
	 *
	 * Does NOT decide whether it is allowed to - ask mayImportPackage() first. On failure the exception
	 * travels, and `imported` on the exception's own report says what had already landed: see
	 * describeTransferFailure(), which is the half that matters when this throws.
	 *
	 * @param string $path
	 * @param array  $validation As checkProductPackage returned it
	 * @param string $mode
	 * @param array  $imported   Filled in as products land, so a caller catching can report the partial state
	 * @return array<int, array{label:string, productId:int, taxNote:string, removedCount:int}>
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function importProductPackage($path, array $validation, $mode, array &$imported = array()) {

		$phpCode = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Access\PhpCode::class);

		if ($phpCode->mayWrite() == false && ConfigboxProductTransferHelper::packageInstallsForeignCode($path, $mode, !empty($validation['reassignIds']))) {
			throw new KenedoValidationException($phpCode->getPackageRefusal());
		}

		$filesDir = dirname($path).'/.cbx-package-files-'.getmypid();

		try {

			ConfigboxProductTransferHelper::extractFiles($path, $filesDir);

			foreach ($validation['products'] as $product) {

				$package = ConfigboxProductTransferHelper::readProductPackage($path, $product['productId']);

				$result = ConfigboxProductTransferImportHelper::importProduct(
					$package, $filesDir, $mode, $validation['resolvedReferences'], $validation['reassignIds']);

				$pruned = $result['pruned'];

				$imported[] = array(
					'label'        => $product['label'],
					'productId'    => (int) $result['productId'],
					// What became of its tax class ('' when it came with one): ConfigboxProductTransferImportHelper::applyDefaultTaxClass()
					'taxNote'      => (string) ($result['taxClass']['note'] ?? ''),
					'removedCount' => count($pruned['pages'] ?? array())
						+ count($pruned['questions'] ?? array())
						+ count($pruned['answers'] ?? array()),
				);

			}

		}
		finally {
			self::removeTransferFilesDir($filesDir);
		}

		return $imported;

	}

	/**
	 * Everything known about a failed transfer, as printable lines.
	 *
	 * FOUR THINGS, because a CLI has nobody to ask a follow-up: what went wrong, WHERE in the package,
	 * what state the install is in now, and where to look for more. getContextualMessage() is what carries
	 * the where - every level of the import adds itself on the way up, so the reason arrives as
	 * "import of product 20931 -> Pages ID 71 -> Questions ID 402 -> ..." instead of naming the product
	 * and leaving 40 records to search. The state is the easiest to forget and the most expensive: products
	 * import one transaction each, so a package that fails on its third product has left two behind.
	 *
	 * @param Throwable $e
	 * @param array     $imported What had landed before it failed
	 * @param int       $total    How many the package holds
	 * @return array<int, array{level:string, text:string}>
	 */
	public static function describeTransferFailure($e, array $imported = array(), $total = 0) {

		$reason = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();

		$lines = array(array('level' => 'error', 'text' => KText::sprintf('The import failed: %s', $reason)));

		if ($e instanceof KenedoValidationException) {

			$messages = $e->getMessages();

			if (count($messages) > 1) {
				foreach ($messages as $message) {
					$lines[] = array('level' => 'error', 'text' => '  * '.$message);
				}
			}

		}

		if ($imported) {

			$names = array();

			foreach ($imported as $entry) {
				$names[] = $entry['label'].' as product '.$entry['productId'];
			}

			$lines[] = array('level' => 'warning', 'text' => KText::sprintf(
				'%s of %s product(s) were imported before the failure and are STILL HERE - each product is committed on its own, so this install now holds part of the package. Kept: %s. Re-running in exact mode replaces them again; in new mode it would add second copies.',
				count($imported), $total, implode(', ', $names)));

		}
		else {
			$lines[] = array('level' => 'line', 'text' => KText::_('Nothing was imported - the failed product was rolled back and no earlier product had landed.'));
		}

		$lines[] = array('level' => 'line', 'text' => ConfigboxProductTransferHelper::getLogHint());

		return $lines;

	}

	/**
	 * Removes an extracted package's files. They are a copy of somebody's catalogue; nothing keeps them.
	 *
	 * @param string $dir
	 * @return void
	 */
	protected static function removeTransferFilesDir($dir) {

		if (!is_dir($dir)) {
			return;
		}

		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST);

		foreach ($items as $item) {
			$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
		}

		@rmdir($dir);

	}


	/**
	 * Runs the reference configurations of every product with a materials list, or of one product,
	 * and reports per reference. The materials list's regression check, for cron and for CI.
	 *
	 * @param int|null $productId One product, or null for every product that has references
	 * @return array {
	 *     references: array[] [['productId', 'productTitle', 'referenceId', 'title', 'result', 'summary'], …],
	 *     passed: int, failed: int, stale: int
	 * }
	 */
	public static function verifyMaterials($productId = null) {

		$db = KenedoPlatform::getDb();

		if ($productId) {
			$db->setQuery("SELECT DISTINCT `product_id` FROM `#__cbx_bom_reference_configs` WHERE `product_id` = ".intval($productId));
		}
		else {
			$db->setQuery("SELECT DISTINCT `product_id` FROM `#__cbx_bom_reference_configs` ORDER BY `product_id`");
		}

		$products = KenedoModel::getModel('ConfigboxModelProducts');
		$referenceModel = KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');

		$report = array('references' => array(), 'passed' => 0, 'failed' => 0, 'stale' => 0);

		foreach ($db->loadResultList() ?: array() as $id) {

			$product = $products->getRecord((int) $id);
			$results = ConfigboxBomHelper::runReferencesOfProduct((int) $id);

			foreach ($results as $referenceId => $result) {

				$reference = $referenceModel->getRecord($referenceId);
				$diff = json_decode((string) ($reference ? $reference->last_diff : ''), true);
				$summary = array();

				if (is_array($diff)) {
					foreach ((array) ($diff['added'] ?? array()) as $part) { $summary[] = '+ '.$part['partNumber'].' '.$part['quantity'].' '.$part['unit']; }
					foreach ((array) ($diff['removed'] ?? array()) as $part) { $summary[] = '- '.$part['partNumber'].' '.$part['quantity'].' '.$part['unit']; }
					foreach ((array) ($diff['changed'] ?? array()) as $part) { $summary[] = $part['partNumber'].' '.$part['from'].' -> '.$part['to'].' '.$part['unit']; }
					foreach ((array) ($diff['problems'] ?? array()) as $problem) { $summary[] = $problem; }
				}

				$report['references'][] = array(
					'productId'    => (int) $id,
					'productTitle' => $product ? $product->title : ('#'.$id),
					'referenceId'  => (int) $referenceId,
					'title'        => $reference ? $reference->title : ('#'.$referenceId),
					'result'       => $result,
					'summary'      => $summary,
				);

				if ($result === ConfigboxModelBomReferenceConfigs::RESULT_PASS) {
					$report['passed']++;
				}
				elseif ($result === ConfigboxModelBomReferenceConfigs::RESULT_STALE) {
					$report['stale']++;
				}
				else {
					$report['failed']++;
				}

			}

		}

		return $report;

	}


	/**
	 * Imports parts from the part sources: one source (full or incremental), or every active one
	 * the way the scheduled run does it (incremental where the adapter supports it, everything once
	 * a day).
	 *
	 * @param int|null $sourceId One source, or null for the schedule
	 * @param string $mode 'full' or 'incremental', for one source
	 * @return array[] per source: id, title, status, message
	 * @throws KenedoValidationException when the one source does not exist or is not configured
	 */
	public static function syncPartSources($sourceId = null, $mode = 'full') {

		if ($sourceId) {
			$source = KenedoModel::getModel('ConfigboxModelPartSources')->getRecord((int) $sourceId);
			$run = ConfigboxPartSyncHelper::run((int) $sourceId, ($mode === 'incremental') ? ConfigboxPartSyncHelper::MODE_INCREMENTAL : ConfigboxPartSyncHelper::MODE_FULL);
			return array(array('id' => (int) $sourceId, 'title' => $source ? $source->title : ('#'.$sourceId), 'status' => $run['status'], 'message' => (string) $run['message']));
		}

		return ConfigboxPartSyncHelper::runScheduled();

	}

	// ---------------------------------------------------------------------------------------------
	// Licence (ConfigboxLicense)
	// ---------------------------------------------------------------------------------------------

	/** The exit code of a command refused for a missing add-on. */
	const EXIT_ADDON_REQUIRED = 2;

	/** The exit code of a command whose key does not hold what it needs, or that has no key that works. */
	const EXIT_KEY_REFUSED = 3;

	/**
	 * What a retired command says, for scripts and scheduled jobs that still call it. Every host's console prints the
	 * line on stderr and exits with 1; no key is asked for.
	 *
	 * @param string $command Its whole old name, with colons
	 * @return string
	 */
	public static function getRetiredCommandText($command) {
		$retired = \Rovexo\CbxCore\Framework\Console\CommandList::RETIRED;
		$new = isset($retired[$command]) ? $retired[$command] : '';
		return $command.' is now '.self::getCliInvocation($new).'. Its options have changed: see its --help.';
	}

	/**
	 * Why a command may not run with its key - the one in the environment variable CBX_KEY, else the server key -, or
	 * null when it may. Every host's console asks this before a command does anything, prints the line on stderr and
	 * exits with EXIT_KEY_REFUSED. From here on the command acts as the key.
	 *
	 * @param string $command Its whole name, with colons: 'configbox:cache:clear'
	 * @return string|null
	 */
	public static function getKeyRefusal($command) {
		return Cbx::get(\Rovexo\CbxCore\Api\Keys\CommandGate::class)->getRefusal((string) $command, self::getGivenKey());
	}

	/**
	 * Why the MCP server may not start: an AI needs a key of its own in CBX_KEY.
	 *
	 * @return string|null
	 */
	public static function getAssistantKeyRefusal() {
		return Cbx::get(\Rovexo\CbxCore\Api\Keys\CommandGate::class)->getRefusalOfAssistant(self::getGivenKey());
	}

	/**
	 * What an AI started on the server may do: what its key holds, and of that only what the command line leaves.
	 *
	 * @param string[] $narrowTo Permissions named on the command line; empty for no narrowing
	 * @return string[]
	 */
	public static function getAssistantGrant(array $narrowTo = array()) {
		$held = Cbx::get(\Rovexo\CbxCore\Access\AccessCheck::class)->getSet();
		return ($narrowTo ? $held->intersect(new \Rovexo\CbxCore\Access\PermissionSet($narrowTo)) : $held)->toList();
	}

	/**
	 * @return string The key in the environment variable CBX_KEY; '' for none
	 */
	protected static function getGivenKey() {
		return trim((string) getenv(\Rovexo\CbxCore\Api\Keys\ServerKey::VARIABLE));
	}

	/**
	 * The one line a command prints (on stderr) when its add-on is not licensed, or null when it may
	 * run. Every host's console wrapper asks this before running a command and exits 2 on a line.
	 *
	 * @param string $command Canonical colon form, e.g. 'configbox:materials:sync'
	 * @return string|null
	 */
	public static function getAddonRefusal($command) {

		$entry = Cbx::get(\Rovexo\CbxCore\Framework\Console\CommandList::class)->get((string) $command);
		$addon = ($entry === null) ? '' : $entry->description->getAddon();

		return ($addon === '' || ConfigboxLicense::has($addon)) ? null : self::describeAddonRequired($addon);

	}

	/**
	 * `addon_required: bom — Bill of materials is not part of this CBX licence. Order it at <link>.`
	 *
	 * @param string $addon
	 * @return string
	 */
	public static function describeAddonRequired($addon) {

		$line = 'addon_required: '.$addon.' — '.ConfigboxLicense::getAddonName($addon).' is not part of this CBX licence.';
		$url = ConfigboxLicense::getOrderUrl($addon, 'order');

		return $line.($url !== '' ? ' Order it at '.$url.'.' : ' See the Licence screen in the back office.');
	}

	/**
	 * `configbox:licence:status`.
	 *
	 * @return string[]
	 */
	public static function getLicenceStatus() {

		$lines = array();
		$entitlement = ConfigboxLicense::getEntitlement();
		$identity = ConfigboxLicense::getIdentity();

		$lines[] = sprintf('%-14s: %s', 'State', ConfigboxLicense::getState());
		$lines[] = sprintf('%-14s: %s', 'Enforced', ConfigboxLicense::isEnforced() ? 'yes' : 'no - no licence server configured, every add-on available');
		$lines[] = sprintf('%-14s: %s', 'Server', ConfigboxLicense::getServerUrl() !== '' ? ConfigboxLicense::getServerUrl() : '-');
		$lines[] = sprintf('%-14s: %s', 'Site', ((string) parse_url($identity['siteUrl'], PHP_URL_HOST) !== '') ? $identity['siteUrl'] : '- (none recorded yet)');
		$lines[] = sprintf('%-14s: %s', 'Identity', $identity['identity']);
		$lines[] = sprintf('%-14s: %s', 'Domain role', ConfigboxLicense::getDomainRole());
		$lines[] = sprintf('%-14s: %s', 'Dev mode', ConfigboxLicense::isDevModeOn() ? 'on (test key accepted)' : 'off');
		$lines[] = sprintf('%-14s: %s', 'Catalog', ConfigboxLicense::isCatalogLocked() ? 'locked - products can no longer be changed (expired past grace, or suspended)' : 'editable');

		if ($entitlement !== null) {
			$licence = isset($entitlement['licence']) ? $entitlement['licence'] : array();
			$lines[] = sprintf('%-14s: %s, term %s to %s', 'Licence', $licence['status'] ?? '-', $licence['termStart'] ?? '-', $licence['termEnd'] ?? '-');
			$lines[] = sprintf('%-14s: %s', 'Token expires', gmdate('Y-m-d H:i', (int) ($entitlement['exp'] ?? 0)).' UTC');
			if (!empty($entitlement['denial'])) {
				$lines[] = sprintf('%-14s: %s', 'Denial', (string) $entitlement['denial']);
			}
		}
		elseif (ConfigboxLicense::getStoredError() !== '') {
			$lines[] = sprintf('%-14s: %s', 'Stored token', 'refused - '.ConfigboxLicense::getStoredError());
		}

		$graceEnd = ConfigboxLicense::getGraceEnd();
		if ($graceEnd > 0) {
			$lines[] = sprintf('%-14s: %s', 'Grace until', gmdate('Y-m-d H:i', $graceEnd).' UTC - the add-ons last verified stay on while the token is replaced');
		}

		foreach (ConfigboxLicense::ADDONS as $addon) {
			$item = ConfigboxLicense::getListedAddon($addon);
			$detail = ConfigboxLicense::has($addon) ? 'licensed' : 'not licensed';
			if ($item !== null) {
				$detail .= ' ('.$item['source'].($item['endsAt'] !== '' ? ', until '.$item['endsAt'] : '').')';
			}
			$lines[] = sprintf('%-14s: %s', 'Add-on '.$addon, $detail);
		}

		$lastSuccess = (int) ConfigboxLicense::getVar(ConfigboxLicense::VAR_LAST_SUCCESS);
		$lines[] = sprintf('%-14s: %s', 'Last check', $lastSuccess > 0 ? gmdate('Y-m-d H:i', $lastSuccess).' UTC' : 'never');

		$error = (string) ConfigboxLicense::getVar(ConfigboxLicense::VAR_LAST_ERROR);
		if ($error !== '') {
			$lines[] = sprintf('%-14s: %s', 'Last error', $error);
		}

		$notReady = (ConfigboxLicense::getServerUrl() !== '') ? ConfigboxLicense::getNotReady() : null;
		if ($notReady !== null) {
			$lines[] = sprintf('%-14s: %s', 'Next check', 'NOT_READY - '.$notReady['message']);
		}

		return $lines;
	}

	/**
	 * `configbox:licence:refresh` (and the scheduled job licence_refresh): the day's check when it is
	 * due, or with $force a check now. NOT_READY (ok true, nothing failed) when there is nothing to check with yet -
	 * no site address recorded or no licence key (ConfigboxLicense::getNotReady()): not a failure,
	 * nothing is sent or recorded.
	 *
	 * @param bool $force
	 * @return array{ok: bool, code: string, message: string}
	 */
	public static function refreshLicence($force = false) {

		// Not ready (no site address, no key): said so, and nothing is sent - before isDue(), which
		// would only answer "not due". ok true: no failed check, so every platform's wrapper (WP-CLI,
		// Magento) exits 0 on an hourly cron of a fresh install; the code says what happened.
		if (ConfigboxLicense::getServerUrl() !== '') {
			$notReady = ConfigboxLicense::getNotReady();
			if ($notReady !== null) {
				return array('ok' => true) + $notReady;
			}
		}

		if (!$force && !ConfigboxLicense::isDue()) {
			return array('ok' => true, 'code' => 'NOT_DUE', 'message' => 'The licence was already checked today, or no licence server is configured.');
		}

		return $force ? ConfigboxLicense::checkNow('daily') : ConfigboxLicense::refresh('daily');
	}

}
