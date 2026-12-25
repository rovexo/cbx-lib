<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Driving a multi-product import across several requests.
 * =======================================================
 *
 * Importing a product measures at about a quarter of a second, so a product fits comfortably inside
 * one request and one transaction. What does not fit is a package of forty of them: that would sit
 * on a single request long enough to meet a CDN's timeout, and a timeout mid-import is exactly the
 * thing an import must never do. So the work is broken at product boundaries and the client asks for
 * one product at a time.
 *
 * SELF-HEALING, THE SAME WAY THE CHARSET FIXER IS
 *
 * Every step derives what is left from the DATABASE, never from anything the client sent. A request
 * that times out is therefore harmless: PHP carries on server-side and finishes the product, and the
 * next poll simply sees it done and moves to the next one. The client owns nothing but the token.
 *
 * WHY THE PROGRESS UPDATE IS INSIDE THE IMPORT'S TRANSACTION
 *
 * There is one window where a retry would be dangerous: the product commits, then the process dies
 * before the job row records it as done. The next poll would import it a second time - in 'new' mode
 * that means a duplicate product, silently. So runNextStep opens a transaction around BOTH the import
 * and the progress update. KenedoDatabase nests through savepoints, so the import's own transaction
 * becomes a savepoint inside this one and the two commit together or not at all.
 *
 * @see ConfigboxProductTransferImportHelper for what one step actually does
 * @see ConfigboxControllerAdminproducttransfer for the endpoints the client polls
 */
class ConfigboxProductTransferJobHelper {

	const STATE_PENDING = 'pending';
	const STATE_RUNNING = 'running';
	const STATE_DONE    = 'done';
	const STATE_FAILED  = 'failed';

	/** Jobs older than this are removed, with their uploaded package. */
	const KEEP_JOBS_HOURS = 24;

	/** Which way a job moves products. One table, because the between-requests state is identical. */
	const DIRECTION_IMPORT = 'import';
	const DIRECTION_EXPORT = 'export';

	/**
	 * Starts a polled export and returns its token.
	 *
	 * Export is polled for the same reason import is: one product per request, so no single request
	 * approaches the 60 seconds a CDN or reverse proxy will wait. Building the whole package inside the
	 * request that asked for it worked on a small catalogue and would have failed on a real one, with
	 * nothing to show the operator but a dead connection.
	 *
	 * @param string $zipPath  where the package accumulates
	 * @param int[]  $productIds
	 * @return string the token
	 */
	public static function createExport($zipPath, array $productIds) {

		$db = KenedoPlatform::getDb();

		$job = new stdClass();
		$job->id = NULL;
		$job->token = self::makeToken();
		$job->direction = self::DIRECTION_EXPORT;
		$job->user_id = KenedoPlatform::p()->getUserId() ?: NULL;
		$job->mode = '';
		$job->state = self::STATE_PENDING;
		$job->package_path = $zipPath;
		$job->files_dir = '';
		$job->package_name = basename($zipPath);
		$job->product_ids = json_encode(array_values(array_map('intval', $productIds)));
		$job->done_ids = json_encode(array());
		$job->resolved_references = json_encode(array());
		$job->reassign_ids = json_encode(array());
		// The manifest cannot be written until every product is in, so its entries accumulate here.
		$job->results = json_encode(array('entries' => array(), 'fileCount' => 0, 'missingFiles' => array()));
		$job->error = NULL;
		$job->created = gmdate('Y-m-d H:i:s');
		$job->modified = $job->created;

		$db->insertObject('#__configbox_product_import_jobs', $job, 'id');

		return $job->token;

	}

	/**
	 * Adds the next product to an export's package, and writes the manifest once none are left.
	 *
	 * Self-healing the same way the import step is: what is left is derived from the job row, never
	 * from anything the client sent, so a request that times out is harmless - the work either landed
	 * and was recorded, or it did not and is retried.
	 *
	 * @param string $token
	 * @return array the status, as describe() renders it
	 * @throws KenedoValidationException if there is no such job
	 */
	public static function runNextExportStep($token) {

		$job = self::getByToken($token);

		if (!$job || $job->direction !== self::DIRECTION_EXPORT) {
			throw new KenedoValidationException(KText::_('That export could not be found. It may have expired.'));
		}

		if ($job->state === self::STATE_DONE || $job->state === self::STATE_FAILED) {
			return self::describe($job);
		}

		$remaining = self::getRemainingProductIds($job);

		if (!$remaining) {
			return self::describe(self::finishExport($job));
		}

		self::update($job->id, array('state' => self::STATE_RUNNING));

		$productId = (int)reset($remaining);
		$results = json_decode($job->results, true) ?: array('entries' => array(), 'fileCount' => 0, 'missingFiles' => array());

		try {
			$added = ConfigboxProductTransferHelper::addProductToPackage($job->package_path, $productId);
		}
		catch (Throwable $e) {

			$reason = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();

			ConfigboxProductTransferHelper::logProblem('Product export: job '.$job->token.' FAILED on product '
				.$productId.' after '.count(json_decode($job->done_ids, true) ?: array()).' product(s). Reason: '.$reason);

			// The half-written zip is left where it is on purpose - it has no manifest yet, so readManifest()
			// refuses it as "not a ConfigBox product package" rather than letting anybody import a package
			// missing the products the export never reached.
			self::update($job->id, array('state' => self::STATE_FAILED, 'error' => $reason));

			return self::describe(self::getByToken($token));

		}

		$doneIds = json_decode($job->done_ids, true) ?: array();
		$doneIds[] = $productId;

		$results['entries'][] = $added['entry'];
		$results['fileCount'] = (int)$results['fileCount'] + count($added['filePaths']);
		$results['missingFiles'] = array_values(array_unique(array_merge($results['missingFiles'], $added['missingFiles'])));

		self::update($job->id, array(
			'done_ids' => json_encode(array_values(array_unique(array_map('intval', $doneIds)))),
			'results'  => json_encode($results),
		));

		$job = self::getByToken($token);

		// No products left means this was the last one, so finish inside the same request rather than
		// spending another round trip on a step that only writes the manifest.
		if (!self::getRemainingProductIds($job)) {
			return self::describe(self::finishExport($job));
		}

		return self::describe($job);

	}

	/**
	 * Writes the manifest and marks the export done.
	 *
	 * @param object $job
	 * @return object the reloaded job
	 */
	protected static function finishExport($job) {

		$results = json_decode($job->results, true) ?: array('entries' => array(), 'fileCount' => 0, 'missingFiles' => array());

		try {
			ConfigboxProductTransferHelper::finishPackage(
				$job->package_path, $results['entries'], $results['fileCount'], $results['missingFiles']);
		}
		catch (Throwable $e) {

			$reason = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();

			ConfigboxProductTransferHelper::logProblem('Product export: job '.$job->token
				.' wrote every product but could not write the manifest, so the package is unusable. Reason: '.$reason);

			self::update($job->id, array('state' => self::STATE_FAILED, 'error' => $reason));

			return self::getByToken($job->token);

		}

		ConfigboxProductTransferHelper::trace('Product export: job '.$job->token.' finished - manifest written for '
			.count($results['entries']).' product(s), '.$results['fileCount'].' file(s).');

		self::update($job->id, array('state' => self::STATE_DONE));

		return self::getByToken($job->token);

	}

	/**
	 * Records a job and returns the token the client polls with.
	 *
	 * @param string $packagePath
	 * @param string $filesDir
	 * @param string $packageName Original file name, for the progress screen
	 * @param string $mode
	 * @param int[]  $productIds Source product IDs, in the order they should be imported
	 * @param array  $resolvedReferences From validation
	 * @param array  $reassignIds From validation
	 * @param bool   $isHidden Keep the products hidden, as work in progress of the product builder
	 * @return string The token
	 * @throws KenedoSystemException
	 */
	public static function create($packagePath, $filesDir, $packageName, $mode, array $productIds, array $resolvedReferences, array $reassignIds = array(), $isHidden = false) {

		$db = KenedoPlatform::getDb();

		$job = new stdClass();
		$job->id = NULL;
		$job->token = self::makeToken();
		$job->direction = self::DIRECTION_IMPORT;
		$job->user_id = KenedoPlatform::p()->getUserId() ?: NULL;
		$job->mode = $mode;
		$job->state = self::STATE_PENDING;
		$job->package_path = $packagePath;
		$job->files_dir = $filesDir;
		$job->package_name = $packageName;
		$job->product_ids = json_encode(array_values(array_map('intval', $productIds)));
		$job->done_ids = json_encode(array());
		$job->resolved_references = json_encode($resolvedReferences);
		// The operator's answer to "these IDs belong to other products - renumber those records?", kept
		// with the job because the import spans requests and the client must not get to re-decide it.
		$job->reassign_ids = json_encode($reassignIds);
		$job->is_hidden = $isHidden ? 1 : 0;
		$job->results = json_encode(array());
		$job->error = NULL;
		// UTC, via gmdate, for created/modified and for the cleanup cutoff alike. These are machine
		// timestamps compared only against each other; KenedoTimeHelper::getFormatted() would render
		// them in the acting user's timezone, so a job created by an administrator in one timezone
		// would age differently from one created in another.
		$job->created = gmdate('Y-m-d H:i:s');
		$job->modified = $job->created;

		$db->insertObject('#__configbox_product_import_jobs', $job, 'id');

		return $job->token;

	}

	/**
	 * An unguessable handle. The token travels in URLs and is the only thing identifying a job, so a
	 * sequential ID would let one administrator poll - or advance - another's import.
	 *
	 * @return string
	 * @throws KenedoSystemException if the platform has no source of cryptographic randomness
	 */
	protected static function makeToken() {

		try {
			return bin2hex(random_bytes(24));
		}
		catch (Throwable $e) {
			throw KenedoSystemException::fromException($e, 'generating a product import job token');
		}

	}

	/**
	 * @param string $token
	 * @return object|null
	 */
	public static function getByToken($token) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery(
			"SELECT * FROM `#__configbox_product_import_jobs` WHERE `token` = :token",
			array('token' => (string)$token)
		);

		return $db->loadObject() ?: NULL;

	}

	/**
	 * Imports the next product that is not done yet.
	 *
	 * Safe to call again after a timeout, and safe to call on a finished job - it reports the state
	 * rather than doing anything.
	 *
	 * @param string $token
	 * @return array The status, as getStatus() returns it
	 * @throws KenedoValidationException if there is no such job
	 */
	public static function runNextStep($token) {

		$job = self::getByToken($token);

		if (!$job) {
			throw new KenedoValidationException(KText::_('This import job no longer exists. It may have been cleaned up - start the import again.'));
		}

		if ($job->state === self::STATE_DONE || $job->state === self::STATE_FAILED) {
			return self::describe($job);
		}

		$remaining = self::getRemainingProductIds($job);

		if (!$remaining) {
			self::finish($job);
			return self::describe(self::getByToken($token));
		}

		$productId = (int)$remaining[0];

		// How many products of this package are already committed. Read BEFORE the attempt, because it is
		// what a failure has to report: each product is its own transaction, so the ones before this one
		// are staying whatever happens to this one.
		$alreadyDone = count(json_decode($job->done_ids, true) ?: array());

		self::traceStep($job, $productId, $alreadyDone);

		$db = KenedoPlatform::getDb();

		// One transaction around the import AND the bookkeeping. @see the class docblock for why.
		$db->startTransaction();

		try {

			$package = ConfigboxProductTransferHelper::readProductPackage($job->package_path, $productId);

			$resolvedReferences = json_decode($job->resolved_references, true) ?: array();
			$reassignIds = json_decode($job->reassign_ids ?? '', true) ?: array();

			$result = !empty($job->is_hidden)
				? ConfigboxBuilderImport::importProduct($package, $job->files_dir, $job->mode, $resolvedReferences, $reassignIds, (int) $job->user_id)
				: ConfigboxProductTransferImportHelper::importProduct($package, $job->files_dir, $job->mode, $resolvedReferences, $reassignIds);

			$doneIds = json_decode($job->done_ids, true) ?: array();
			$doneIds[] = $productId;

			$results = json_decode($job->results, true) ?: array();
			$results[] = array(
				'sourceProductId' => $productId,
				'productId'       => $result['productId'],
				'label'           => trim($package['title'].' '.($package['sku'] !== '' ? '('.$package['sku'].')' : '')),
				'pruned'          => $result['pruned'],
				// What became of its tax class ('' when it came with one) - the screen shows it under the product
				'taxNote'         => (string) ($result['taxClass']['note'] ?? ''),
				'taxState'        => (string) ($result['taxClass']['state'] ?? ''),
			);

			self::update($job->id, array(
				'state'    => self::STATE_RUNNING,
				'done_ids' => json_encode($doneIds),
				'results'  => json_encode($results),
			));

			$db->commitTransaction();

		}
		catch (Throwable $e) {

			$db->rollbackTransaction();

			// The job is failed, not retried. An import that threw did so for a reason retrying will
			// not change - a package that does not fit this install, a record that will not store - and
			// a poller that retried would sit in a loop reporting the same failure.
			//
			// getContextualMessage(), not getMessage(): every level of the import named itself on the way
			// up, and that trail is the difference between "a system error occurred" and "page 3, question
			// 41, answer 118". Throwing it away here is throwing away the only thing that locates it.
			$message = ($e instanceof KenedoException)
				? $e->getContextualMessage()
				: KText::_('The import failed. See the ConfigBox error log for details.');

			// Logged for EVERY failure kind, not just the ones nothing else logs. A system exception
			// already wrote its query and trace to the error log, but the transfer log is where somebody
			// looks to ask what this feature did, and a refusal that appears in neither place is a
			// support case with nothing to go on.
			ConfigboxProductTransferHelper::logProblem('Product import: job '.$job->token.' FAILED on product '
				.$productId.' ('.($alreadyDone ? $alreadyDone.' product(s) already imported before it and kept' : 'the first product of the job')
				.'). Reason: '.($e instanceof KenedoException ? $e->getContextualMessage() : $e->getMessage()));

			// A MULTI-PRODUCT PACKAGE FAILS HALF-WAY AND THE OPERATOR HAS TO KNOW. Each product is its own
			// transaction, so the ones before this one are committed and are staying. Saying so is the
			// difference between an install somebody understands and one they have to go and audit.
			$error = KText::sprintf('Product %s could not be imported: %s', $productId, $message);

			if ($alreadyDone) {
				$error .= ' '.KText::sprintf('%s product(s) imported before it were kept - this install now holds part of the package.', $alreadyDone);
			}
			else {
				$error .= ' '.KText::_('Nothing was imported.');
			}

			self::update($job->id, array(
				'state' => self::STATE_FAILED,
				'error' => $error,
			));

			return self::describe(self::getByToken($token));

		}

		$job = self::getByToken($token);

		if (!self::getRemainingProductIds($job)) {
			self::finish($job);
			$job = self::getByToken($token);
		}

		return self::describe($job);

	}

	/**
	 * Notes which step of a job is starting, and what state it starts from.
	 *
	 * The job table holds progress but nothing holds the SEQUENCE, and the sequence is what a polled
	 * feature gets asked about: which step was running when the browser was closed, whether a step ran
	 * twice, whether the files were still there. One line per step answers all three.
	 *
	 * @param object $job
	 * @param int    $productId
	 * @param int    $alreadyDone
	 * @return void
	 */
	protected static function traceStep($job, $productId, $alreadyDone) {

		$filesDir = (string) $job->files_dir;

		ConfigboxProductTransferHelper::trace('Product import: job '.$job->token.' step - product '.$productId
			.', '.$alreadyDone.' already done, mode '.$job->mode
			.', package '.$job->package_path.' ('.(is_file($job->package_path) ? filesize($job->package_path).' bytes' : 'MISSING').')'
			.', files dir '.($filesDir === '' ? 'none' : $filesDir.' ('.(is_dir($filesDir) ? 'present' : 'MISSING').')').'.');

	}

	/**
	 * @param string $token
	 * @return array
	 * @throws KenedoValidationException
	 */
	public static function getStatus($token) {

		$job = self::getByToken($token);

		if (!$job) {
			throw new KenedoValidationException(KText::_('This import job no longer exists.'));
		}

		return self::describe($job);

	}

	/**
	 * What is left to do, worked out from the job row rather than from anything the client holds.
	 *
	 * @param object $job
	 * @return int[]
	 */
	protected static function getRemainingProductIds($job) {

		$all = json_decode($job->product_ids, true) ?: array();
		$done = json_decode($job->done_ids, true) ?: array();

		return array_values(array_diff(array_map('intval', $all), array_map('intval', $done)));

	}

	/**
	 * @param object $job
	 * @return void
	 */
	protected static function finish($job) {

		self::update($job->id, array('state' => self::STATE_DONE));

		// The package and its extracted files have done their job. Leaving them would keep an uploaded
		// archive of someone's catalogue lying about in the data store.
		self::removeJobFiles($job);

	}

	/**
	 * The shape the client polls for.
	 *
	 * `total` and `done` are counts of PRODUCTS, which is what the progress bar measures, because a
	 * product is the unit a step advances by.
	 *
	 * @param object $job
	 * @return array
	 */
	protected static function describe($job) {

		$all = json_decode($job->product_ids, true) ?: array();
		$done = json_decode($job->done_ids, true) ?: array();
		$results = json_decode($job->results, true) ?: array();

		$remaining = self::getRemainingProductIds($job);

		return array(
			'token'     => $job->token,
			'state'     => $job->state,
			'mode'      => $job->mode,
			'isHidden'  => !empty($job->is_hidden),
			'finished'  => ($job->state === self::STATE_DONE || $job->state === self::STATE_FAILED),
			'failed'    => ($job->state === self::STATE_FAILED),
			'total'     => count($all),
			'done'      => count($done),
			'remaining' => count($remaining),
			'next'      => $remaining ? (int)$remaining[0] : NULL,
			'results'   => $results,
			'error'     => $job->error,
		);

	}

	/**
	 * @param int   $jobId
	 * @param array $values column => value
	 * @return void
	 */
	protected static function update($jobId, array $values) {

		$db = KenedoPlatform::getDb();

		$values['modified'] = gmdate('Y-m-d H:i:s');

		$sets = array();
		$params = array('jobId' => (int)$jobId);

		foreach ($values as $column => $value) {
			$sets[] = "`".$column."` = :val_".$column;
			$params['val_'.$column] = $value;
		}

		$db->setPreparedQuery(
			"UPDATE `#__configbox_product_import_jobs` SET ".implode(', ', $sets)." WHERE `id` = :jobId",
			$params
		);

		$db->query();

	}

	// ---------------------------------------------------------------------------------------------
	// Housekeeping
	// ---------------------------------------------------------------------------------------------

	/**
	 * The directory a job's uploaded package and extracted files live in.
	 *
	 * Under the data store rather than the system temp directory: the files have to survive between
	 * requests, and a shared /tmp is not somewhere to leave a copy of a shop's catalogue.
	 *
	 * @param string $token
	 * @return string
	 */
	public static function getJobDir($token) {
		return KenedoPlatform::p()->getDirDataStore().'/product_transfer/'.preg_replace('/[^a-f0-9]/', '', $token);
	}

	/**
	 * Removes finished and abandoned jobs, and the uploaded packages that go with them.
	 *
	 * Called opportunistically when the import screen is opened rather than on a schedule - CBX has no
	 * cron of its own, and an import screen is exactly where a leftover from last week is cheap to
	 * clear.
	 *
	 * @return int Number of jobs removed
	 */
	public static function cleanUp() {

		$db = KenedoPlatform::getDb();

		// Same clock as `created` is written in. @see create()
		$cutoff = gmdate('Y-m-d H:i:s', time() - (self::KEEP_JOBS_HOURS * 3600));

		$db->setPreparedQuery(
			"SELECT * FROM `#__configbox_product_import_jobs` WHERE `created` < :cutoff",
			array('cutoff' => $cutoff)
		);

		$stale = $db->loadObjectList();

		foreach ($stale as $job) {
			self::removeJobFiles($job);
		}

		if ($stale) {
			$db->setPreparedQuery(
				"DELETE FROM `#__configbox_product_import_jobs` WHERE `created` < :cutoff",
				array('cutoff' => $cutoff)
			);
			$db->query();
		}

		return count($stale);

	}

	/**
	 * @param object $job
	 * @return void
	 */
	protected static function removeJobFiles($job) {

		// DERIVED FROM package_path, NOT from the job's token. The upload lands in a directory named
		// after the token checkPackage minted, and create() then mints its OWN token for the job - so
		// getJobDir($job->token) names a directory that never existed, the is_dir() guard below sends
		// it home, and every uploaded package survives its job. It did: two finished jobs left both
		// their packages in the data store. package_path is the only record of where the bytes are.
		if (empty($job->package_path)) {
			return;
		}

		$dir = dirname($job->package_path);

		// Only ever inside the data store's own product_transfer directory - a recursive delete driven
		// by a stored string is worth pinning down.
		$expectedBase = KenedoPlatform::p()->getDirDataStore().'/product_transfer/';

		if (strpos($dir, $expectedBase) !== 0 || !is_dir($dir)) {
			return;
		}

		self::removeDirectory($dir);

	}

	/**
	 * @param string $dir
	 * @return void
	 */
	public static function removeDirectory($dir) {

		$items = @scandir($dir);

		if ($items === false) {
			return;
		}

		foreach ($items as $item) {

			if ($item === '.' || $item === '..') {
				continue;
			}

			$path = $dir.'/'.$item;

			// Not followed: a symlink inside the job directory would otherwise let a crafted package
			// walk the delete out of the data store.
			if (is_link($path)) {
				@unlink($path);
			}
			elseif (is_dir($path)) {
				self::removeDirectory($path);
			}
			else {
				@unlink($path);
			}

		}

		@rmdir($dir);

	}

}
