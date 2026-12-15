<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The sync: drives a part source adapter page by page and lands what it delivers in the catalogue.
 *
 * TWO RHYTHMS, because an incremental run is blind to disappearance. A "modified since" filter
 * returns what changed, never what was deleted - and some sources have no such field at all. So a
 * source has a frequent INCREMENTAL run (where the adapter supports it) and a periodic FULL run,
 * and only a full run that read the whole catalogue marks the parts it did not see obsolete. A run
 * that failed half-way obsoletes nothing: a half-read catalogue must not obsolete the other half.
 *
 * RESUMABLE. Each run has a log row that carries the adapter's resume state; runPage() reads one
 * page, lands it, saves the state, and says whether there is more. A caller with a request budget
 * (an admin polling a "Sync now" button, a cron tick) calls it until `done`; a caller with none
 * (the CLI) loops. A run interrupted by a timeout is continued by the next call rather than started
 * over.
 *
 * ADOPTION. A part typed by hand is provisional; when a sync delivers the same part number, the
 * hand-made row is adopted - source, external id, the ERP's title and unit, status active - keeping
 * its id, so every materials row that pointed at it still does.
 *
 * Parts are NEVER deleted by a sync. Materials rows hold foreign keys to them.
 *
 * @see ConfigboxPartSource
 */
class ConfigboxPartSyncHelper {

	const MODE_FULL = 'full';
	const MODE_INCREMENTAL = 'incremental';

	const STATUS_RUNNING = 'running';
	const STATUS_OK = 'ok';
	const STATUS_FAILED = 'failed';
	/** Not a run: the source had nothing to read (a drop folder between drops). Never logged. */
	const STATUS_SKIPPED = 'skipped';

	/** How many parts one landing transaction takes. */
	const CHUNK = 200;

	/**
	 * Starts a run for a source, or continues the one still running, and reads pages until the
	 * source is exhausted or $maxPages is reached.
	 *
	 * @param int $sourceId
	 * @param string $mode self::MODE_FULL or self::MODE_INCREMENTAL
	 * @param int $maxPages 0 for all
	 * @return array The log row as an array, plus `done` (bool)
	 * @throws KenedoValidationException when the source does not exist or is not configured
	 */
	public static function run($sourceId, $mode = self::MODE_FULL, $maxPages = 0) {

		$run = self::startOrContinue($sourceId, $mode);
		$pages = 0;

		// Nothing to read right now (a drop folder between drops): not a run at all.
		if ($run['done']) {
			return $run;
		}

		do {
			$run = self::runPage($run['id']);
			$pages++;
		}
		while (!$run['done'] && (!$maxPages || $pages < $maxPages));

		return $run;

	}

	/**
	 * The run to continue: the source's still-running one, or a new one.
	 *
	 * @param int $sourceId
	 * @param string $mode
	 * @return array The log row
	 * @throws KenedoValidationException
	 */
	public static function startOrContinue($sourceId, $mode = self::MODE_FULL) {

		$source = self::getSourceRecord($sourceId);
		$adapter = self::getAdapter($source);
		$settings = ConfigboxProviderSettings::readBlob((string) $source->settings);

		if ($adapter->isPushed()) {
			throw new KenedoValidationException(KText::sprintf('Part source %s is filled through the API - there is nothing to import from it.', $source->title));
		}

		if (!$adapter->isConfigured($settings)) {
			throw new KenedoValidationException(KText::sprintf('Part source %s is not configured - %s', $source->title, $adapter->getConfigurationProblem($settings)));
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_part_sync_log` WHERE `source_id` = ".intval($sourceId)." AND `status` = '".self::STATUS_RUNNING."' ORDER BY `id` DESC LIMIT 1");
		$running = $db->loadAssoc();

		if ($running) {
			$running['done'] = false;
			return $running;
		}

		$nothing = $adapter->getNothingToImportReason($settings);

		if ($nothing !== '') {
			return array(
				'id' => 0, 'source_id' => (int) $sourceId, 'mode' => $mode, 'status' => self::STATUS_SKIPPED,
				'started_at' => KenedoTimeHelper::getNormalizedTime('now', 'datetime'), 'finished_at' => NULL,
				'seen_count' => 0, 'created_count' => 0, 'updated_count' => 0, 'adopted_count' => 0, 'obsoleted_count' => 0,
				'state' => '', 'message' => $nothing, 'done' => true,
			);
		}

		if ($mode === self::MODE_INCREMENTAL && !$adapter->supportsIncremental($settings)) {
			$mode = self::MODE_FULL;
		}

		// A source whose deliveries are partial by nature never says what is gone: its runs are
		// recorded as incremental whatever was asked for, so a complete run obsoletes nothing.
		if (!$adapter->deliversWholeCatalogue($settings)) {
			$mode = self::MODE_INCREMENTAL;
		}

		$state = array('cursor' => array(), 'since' => null, 'pages' => 0);

		if ($mode === self::MODE_INCREMENTAL && $adapter->supportsIncremental($settings)) {
			$db->setQuery("SELECT `started_at` FROM `#__configbox_part_sync_log` WHERE `source_id` = ".intval($sourceId)." AND `status` = '".self::STATUS_OK."' ORDER BY `id` DESC LIMIT 1");
			$state['since'] = $db->loadResult() ?: null;
			if ($state['since'] === null) {
				$mode = self::MODE_FULL;
			}
		}

		$row = new stdClass();
		$row->source_id = (int) $sourceId;
		$row->mode = $mode;
		$row->started_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$row->finished_at = NULL;
		$row->status = self::STATUS_RUNNING;
		$row->seen_count = 0;
		$row->created_count = 0;
		$row->updated_count = 0;
		$row->adopted_count = 0;
		$row->obsoleted_count = 0;
		$row->state = json_encode($state);
		$row->message = NULL;

		$db->insertObject('#__configbox_part_sync_log', $row, 'id');

		$log = (array) $row;
		$log['done'] = false;

		return $log;

	}

	/**
	 * Reads and lands ONE page of a running run.
	 *
	 * @param int $runId
	 * @return array The log row, plus `done`
	 */
	public static function runPage($runId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_part_sync_log` WHERE `id` = ".intval($runId));
		$run = $db->loadAssoc();

		if (!$run) {
			throw new KenedoValidationException(KText::sprintf('There is no sync run with ID %s.', intval($runId)));
		}

		if ($run['status'] !== self::STATUS_RUNNING) {
			$run['done'] = true;
			return $run;
		}

		$state = json_decode((string) $run['state'], true);
		$state = is_array($state) ? $state : array('cursor' => array(), 'since' => null, 'pages' => 0);

		try {

			$source = self::getSourceRecord((int) $run['source_id']);
			$adapter = self::getAdapter($source);
			$settings = ConfigboxProviderSettings::readBlob((string) $source->settings);

			$page = $adapter->fetchPage($settings, new ConfigboxPartSyncState((array) $state['cursor'], $state['since'], (int) $state['pages']));

			$counts = self::landParts((int) $run['source_id'], $page->parts, (int) $run['id']);

			$state['cursor'] = $page->next;
			$state['pages'] = (int) $state['pages'] + 1;

			$update = new stdClass();
			$update->id = (int) $run['id'];
			$update->seen_count = (int) $run['seen_count'] + count($page->parts);
			$update->created_count = (int) $run['created_count'] + $counts['created'];
			$update->updated_count = (int) $run['updated_count'] + $counts['updated'];
			$update->adopted_count = (int) $run['adopted_count'] + $counts['adopted'];
			$update->state = json_encode($state);

			if ($page->done) {

				$obsoleted = 0;

				// Only a COMPLETE full run may say what is gone.
				if ($run['mode'] === self::MODE_FULL) {
					$obsoleted = self::obsoleteUnseen((int) $run['source_id'], (int) $run['id']);
				}

				$update->obsoleted_count = (int) $run['obsoleted_count'] + $obsoleted;
				$update->status = self::STATUS_OK;
				$update->finished_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
				$update->message = KText::sprintf('%s parts seen, %s created, %s updated, %s adopted, %s obsoleted', $update->seen_count, $update->created_count, $update->updated_count, $update->adopted_count, $update->obsoleted_count);

				self::noteOnSource((int) $run['source_id'], self::STATUS_OK, $update->message);

			}

			$db->updateObject('#__configbox_part_sync_log', $update, 'id');

		}
		catch (Throwable $e) {

			KLog::log('Parts: sync run '.intval($run['id']).' of source '.intval($run['source_id']).' failed: '.$e->getMessage(), ConfigboxBomHelper::LOG_CHANNEL);

			$update = new stdClass();
			$update->id = (int) $run['id'];
			$update->status = self::STATUS_FAILED;
			$update->finished_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
			$update->message = mb_substr($e->getMessage(), 0, 2000);
			$db->updateObject('#__configbox_part_sync_log', $update, 'id');

			self::noteOnSource((int) $run['source_id'], self::STATUS_FAILED, mb_substr($e->getMessage(), 0, 500));

		}

		$db->setQuery("SELECT * FROM `#__configbox_part_sync_log` WHERE `id` = ".intval($runId));
		$run = $db->loadAssoc();
		$run['done'] = ($run['status'] !== self::STATUS_RUNNING);

		if ($run['done'] && isset($adapter, $settings)) {
			try {
				$adapter->afterRun($settings, $run);
			}
			catch (Throwable $e) {
				KLog::log('Parts: after-run of source '.intval($run['source_id']).' failed: '.$e->getMessage(), ConfigboxBomHelper::LOG_CHANNEL);
			}
		}

		// The webhooks hear of a finished run - ok or failed, with the counts.
		if ($run['done'] && isset($source)) {
			ConfigboxWebhookEvents::emit(
				ConfigboxWebhookEvents::MATERIALS_IMPORT_FINISHED,
				(int) $source->id,
				array(),
				array(
					'run' => array(
						'id' => (int) $run['id'], 'mode' => (string) $run['mode'], 'status' => (string) $run['status'], 'message' => (string) $run['message'],
						'startedAt' => ConfigboxApiRepresentation::dateTime($run['started_at']), 'finishedAt' => ConfigboxApiRepresentation::dateTime($run['finished_at']),
						'seen' => (int) $run['seen_count'], 'created' => (int) $run['created_count'], 'updated' => (int) $run['updated_count'], 'adopted' => (int) $run['adopted_count'], 'obsoleted' => (int) $run['obsoleted_count'],
					),
				),
				(string) (int) $run['id']
			);
		}

		return $run;

	}

	/**
	 * Lands parts an outside caller pushed in (POST /cbx-api/v1/materials/parts): a run of its own
	 * per batch, with the same landing, adoption and obsoleting as a fetched run. `complete` on a
	 * batch says the caller has now sent its whole catalogue since the run started - only then are
	 * the parts not seen since marked obsolete. A caller sending several batches starts the run
	 * with the first and says complete on the last; a run stays open until then.
	 *
	 * @param int $sourceId A source whose adapter is `push`
	 * @param ConfigboxPartData[] $parts
	 * @param bool $complete
	 * @return array The log row
	 * @throws KenedoValidationException
	 */
	public static function landPushed($sourceId, array $parts, $complete) {

		$source = self::getSourceRecord($sourceId);

		if ((string) $source->source_key !== 'push') {
			throw new KenedoValidationException(KText::sprintf('Part source %s is not a pushed source - parts can only be posted to a source whose adapter is Pushed in through the API.', $source->title));
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_part_sync_log` WHERE `source_id` = ".intval($sourceId)." AND `status` = '".self::STATUS_RUNNING."' ORDER BY `id` DESC LIMIT 1");
		$run = $db->loadAssoc();

		if (!$run) {
			$row = new stdClass();
			$row->source_id = (int) $sourceId;
			$row->mode = self::MODE_FULL;
			$row->started_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
			$row->finished_at = NULL;
			$row->status = self::STATUS_RUNNING;
			$row->seen_count = 0;
			$row->created_count = 0;
			$row->updated_count = 0;
			$row->adopted_count = 0;
			$row->obsoleted_count = 0;
			$row->state = json_encode(array('pushed' => true));
			$row->message = NULL;
			$db->insertObject('#__configbox_part_sync_log', $row, 'id');
			$run = (array) $row;
		}

		$counts = self::landParts((int) $sourceId, $parts, (int) $run['id']);

		$update = new stdClass();
		$update->id = (int) $run['id'];
		$update->seen_count = (int) $run['seen_count'] + count($parts);
		$update->created_count = (int) $run['created_count'] + $counts['created'];
		$update->updated_count = (int) $run['updated_count'] + $counts['updated'];
		$update->adopted_count = (int) $run['adopted_count'] + $counts['adopted'];

		if ($complete) {
			$update->obsoleted_count = (int) $run['obsoleted_count'] + self::obsoleteUnseen((int) $sourceId, (int) $run['id']);
			$update->status = self::STATUS_OK;
			$update->finished_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
			$update->message = KText::sprintf('%s parts seen, %s created, %s updated, %s adopted, %s obsoleted', $update->seen_count, $update->created_count, $update->updated_count, $update->adopted_count, $update->obsoleted_count);
			self::noteOnSource((int) $sourceId, self::STATUS_OK, $update->message);
		}

		$db->updateObject('#__configbox_part_sync_log', $update, 'id');

		$db->setQuery("SELECT * FROM `#__configbox_part_sync_log` WHERE `id` = ".intval($run['id']));
		$run = $db->loadAssoc();
		$run['done'] = ($run['status'] !== self::STATUS_RUNNING);
		$run['batch'] = $counts;

		return $run;

	}

	/**
	 * Lands one page of parts: upsert on (source, external id), adopt hand-made parts with the same
	 * number, mark every part seen in this run.
	 *
	 * @param int $sourceId
	 * @param ConfigboxPartData[] $parts
	 * @param int $runId
	 * @return array {created, updated, adopted}
	 */
	protected static function landParts($sourceId, array $parts, $runId) {

		$counts = array('created' => 0, 'updated' => 0, 'adopted' => 0);

		if (!count($parts)) {
			return $counts;
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getNormalizedTime('now', 'datetime');

		foreach (array_chunk($parts, self::CHUNK) as $chunk) {

			$db->startTransaction();

			try {

				foreach ($chunk as $part) {

					$partNumber = trim((string) $part->partNumber);
					$externalId = trim((string) $part->externalId);

					if ($partNumber === '') {
						continue;
					}

					if ($externalId === '') {
						$externalId = $partNumber;
					}

					$values = array(
						'title'          => mb_substr(trim((string) $part->title), 0, 255),
						'description'    => ($part->description === null || $part->description === '') ? NULL : (string) $part->description,
						'unit'           => mb_substr(trim((string) $part->unit) !== '' ? trim((string) $part->unit) : 'pc', 0, 20),
						'pack_size'      => ($part->packSize === null || $part->packSize === '') ? NULL : (float) $part->packSize,
						'weight'         => ($part->weight === null || $part->weight === '') ? NULL : (float) $part->weight,
						'unit_cost'      => ($part->unitCost === null || $part->unitCost === '') ? NULL : (float) $part->unitCost,
						'revision'       => mb_substr((string) $part->revision, 0, 40),
						'status'         => $part->isActive ? ConfigboxModelParts::STATUS_ACTIVE : ConfigboxModelParts::STATUS_OBSOLETE,
						'source_id'      => (int) $sourceId,
						'external_id'    => mb_substr($externalId, 0, 190),
						'source_payload' => count($part->raw) ? json_encode($part->raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : NULL,
						'last_synced_at' => $now,
						'last_sync_run_id' => (int) $runId,
						'updated_at'     => $now,
					);

					// This source's own record, by external id.
					$db->setPreparedQuery("SELECT `id`, `part_number` FROM `#__configbox_parts` WHERE `source_id` = :source AND `external_id` = :external", array('source' => (int) $sourceId, 'external' => $values['external_id']));
					$own = $db->loadAssoc();

					if ($own) {

						// The number may have changed in the ERP; it must not collide with another part.
						if ($own['part_number'] !== $partNumber) {
							$db->setPreparedQuery("SELECT `id` FROM `#__configbox_parts` WHERE `part_number` = :number AND `id` <> :id", array('number' => $partNumber, 'id' => (int) $own['id']));
							if ($db->loadResult()) {
								KLog::log('Parts: source '.intval($sourceId).' renamed part '.intval($own['id']).' to "'.$partNumber.'", which another part already carries; the number was kept.', ConfigboxBomHelper::LOG_CHANNEL);
							}
							else {
								$values['part_number'] = mb_substr($partNumber, 0, 100);
							}
						}

						$update = (object) $values;
						$update->id = (int) $own['id'];
						$db->updateObject('#__configbox_parts', $update, 'id');
						$counts['updated']++;
						continue;

					}

					// A part with this number from somewhere else: hand-made and provisional gets
					// ADOPTED; another source's is a configuration error, reported and skipped.
					$db->setPreparedQuery("SELECT `id`, `source_id`, `status` FROM `#__configbox_parts` WHERE `part_number` = :number", array('number' => $partNumber));
					$other = $db->loadAssoc();

					if ($other) {

						if ((int) $other['source_id'] === 0 || (int) $other['source_id'] === (int) $sourceId) {
							$update = (object) $values;
							$update->id = (int) $other['id'];
							$db->updateObject('#__configbox_parts', $update, 'id');
							$counts['adopted']++;
						}
						else {
							KLog::log('Parts: source '.intval($sourceId).' delivers part number "'.$partNumber.'", which source '.intval($other['source_id']).' already owns. Skipped - two sources delivering one number is a configuration error.', ConfigboxBomHelper::LOG_CHANNEL);
						}

						continue;

					}

					$insert = (object) $values;
					$insert->part_number = mb_substr($partNumber, 0, 100);
					$insert->created_at = $now;
					$db->insertObject('#__configbox_parts', $insert, 'id');
					$counts['created']++;

				}

				$db->commitTransaction();

			}
			catch (Throwable $e) {
				$db->rollbackTransaction();
				throw $e;
			}

		}

		KenedoModel::getModel('ConfigboxModelParts')->forgetRecords();

		return $counts;

	}

	/**
	 * After a COMPLETE full run: every active part of this source the run did not touch is gone
	 * from the source, and becomes obsolete. "Touched" is the run id stamped on the part when it
	 * landed (`last_sync_run_id`), not a timestamp: two runs inside one second - pushed batches, a
	 * retry right after a failure - would look like one run to a time comparison.
	 *
	 * @param int $sourceId
	 * @param int $runId
	 * @return int
	 */
	protected static function obsoleteUnseen($sourceId, $runId) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("UPDATE `#__configbox_parts` SET `status` = :obsolete, `updated_at` = :now WHERE `source_id` = :source AND `status` = :active AND (`last_sync_run_id` IS NULL OR `last_sync_run_id` <> :run)", array(
			'obsolete' => ConfigboxModelParts::STATUS_OBSOLETE,
			'now'      => KenedoTimeHelper::getNormalizedTime('now', 'datetime'),
			'source'   => (int) $sourceId,
			'active'   => ConfigboxModelParts::STATUS_ACTIVE,
			'run'      => (int) $runId,
		));
		$db->query();

		$obsoleted = (int) $db->getAffectedRows();

		if ($obsoleted) {
			KenedoModel::getModel('ConfigboxModelParts')->forgetRecords();
		}

		return $obsoleted;

	}

	/**
	 * @param int $sourceId
	 * @param string $status
	 * @param string $message
	 * @return void
	 */
	protected static function noteOnSource($sourceId, $status, $message) {

		$db = KenedoPlatform::getDb();
		$update = new stdClass();
		$update->id = (int) $sourceId;
		$update->last_sync_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$update->last_sync_status = $status;
		$update->last_sync_message = mb_substr((string) $message, 0, 500);
		$db->updateObject('#__configbox_part_sources', $update, 'id');

		KenedoModel::getModel('ConfigboxModelPartSources')->forgetRecord($sourceId);

	}

	/**
	 * Runs the sources the schedule includes: every active source, incrementally where the adapter
	 * supports it, with a full run on the first tick of a day (UTC) - the maintenance job's call.
	 *
	 * Every call leaves a run record (ConfigboxScheduledJobsHelper), which is how the back office
	 * tells whether the import is on a schedule: the console command and a platform's own
	 * scheduler count, the maintenance job and a click do not.
	 *
	 * @param string|null $trigger ConfigboxScheduledJobsHelper::TRIGGER_*; default: console on the command line, manual otherwise
	 * @return array[] per source: id, title, status, message
	 */
	public static function runScheduled($trigger = null) {

		$startedAt = ConfigboxScheduledJobsHelper::recordStart(ConfigboxScheduledJobsHelper::JOB_MATERIALS_SYNC, $trigger);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title`, `source_key`, `last_sync_at` FROM `#__configbox_part_sources` WHERE `is_active` = 1 ORDER BY `ordering`, `id`");
		$report = array();

		foreach ($db->loadAssocList() ?: array() as $source) {

			// A pushed source is filled from outside; the schedule has nothing to fetch.
			if (ConfigboxPartSourceRegistry::hasSource((string) $source['source_key']) && ConfigboxPartSourceRegistry::getSource((string) $source['source_key'])->isPushed()) {
				continue;
			}

			$db->setQuery("SELECT `started_at` FROM `#__configbox_part_sync_log` WHERE `source_id` = ".intval($source['id'])." AND `mode` = '".self::MODE_FULL."' AND `status` = '".self::STATUS_OK."' ORDER BY `id` DESC LIMIT 1");
			$lastFull = (string) $db->loadResult();

			$mode = ($lastFull === '' || substr($lastFull, 0, 10) !== KenedoTimeHelper::getNormalizedTime('now', 'Y-m-d')) ? self::MODE_FULL : self::MODE_INCREMENTAL;

			try {
				$run = self::run((int) $source['id'], $mode);
				$report[] = array('id' => (int) $source['id'], 'title' => $source['title'], 'status' => $run['status'], 'message' => (string) $run['message']);
			}
			catch (Throwable $e) {
				$report[] = array('id' => (int) $source['id'], 'title' => $source['title'], 'status' => self::STATUS_FAILED, 'message' => $e->getMessage());
			}

		}

		$failed = count(array_filter($report, function ($entry) { return $entry['status'] === self::STATUS_FAILED; }));

		ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_MATERIALS_SYNC, $trigger, $startedAt, $failed ? 'failed' : 'done', array(
			'sources' => count($report),
			'failed'  => $failed,
		));

		return $report;

	}

	/**
	 * @param int $sourceId
	 * @return object
	 * @throws KenedoValidationException
	 */
	protected static function getSourceRecord($sourceId) {

		$model = KenedoModel::getModel('ConfigboxModelPartSources');
		$model->forgetRecord($sourceId);
		$source = $model->getRecord((int) $sourceId);

		if (!$source) {
			throw new KenedoValidationException(KText::sprintf('There is no part source with ID %s.', intval($sourceId)));
		}

		return $source;

	}

	/**
	 * @param object $source
	 * @return ConfigboxPartSource
	 * @throws KenedoValidationException
	 */
	protected static function getAdapter($source) {

		if (!ConfigboxPartSourceRegistry::hasSource((string) $source->source_key)) {
			throw new KenedoValidationException(KText::sprintf('Part source %s names an adapter this install does not have - %s', $source->title, $source->source_key));
		}

		return ConfigboxPartSourceRegistry::getSource((string) $source->source_key);

	}

	/**
	 * The last runs of a source, newest first.
	 *
	 * @param int $sourceId
	 * @param int $limit
	 * @return array[]
	 */
	public static function getRuns($sourceId, $limit = 20) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_part_sync_log` WHERE `source_id` = ".intval($sourceId)." ORDER BY `id` DESC", 0, max(1, (int) $limit));
		return $db->loadAssocList() ?: array();
	}

}
