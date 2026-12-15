<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The vendor relay: sends the backlog's vendor-stakeholder recommendations to the software
 * vendor's collection endpoint (the CBX Insights Hub).
 *
 * The backlog routes each recommendation to who can act on it; the `vendor` ones are, by
 * definition, addressed to the software vendor - feature proposals and capability gaps, each
 * backed by real visitors' verbatim words. This relay is the automated path for them:
 * strictly OPT-IN (`ai_vendor_relay`, off by default - the payload quotes conversations),
 * fail-soft (a down endpoint must never break the analysis sweep), and incremental
 * (`relayed_at` is the watermark: sent once, sent again only when the row changed).
 *
 * WIRE FORMAT: the versioned envelope the hub documents in its docs/API.md - `schemaVersion`
 * SCHEMA_VERSION, install identity (a hash of the licence key, NOT the key itself), and the
 * recommendations with their evidence. Additive envelope changes keep the version; changes to
 * meaning or requiredness bump it IN LOCKSTEP with the hub's known-versions list.
 *
 * @see docs/technical/com_configbox_chat_advisor.md §9
 */
class ConfigboxChatVendorRelayHelper {

	/** The wire format version this sender speaks. */
	const SCHEMA_VERSION = 1;

	/** Recommendations per POST at most - the hub's batch cap. */
	const MAX_PER_BATCH = 200;

	/**
	 * The size one request aims to stay under. The hub (and the proxy in front of it) refuse a body
	 * over 1 MiB; batches are cut by their encoded size, with headroom for the envelope.
	 */
	const MAX_BATCH_BYTES = 800000;

	/**
	 * Evidence entries per recommendation: the NEWEST ones. The hub keeps 50 and trims the rest
	 * itself; cutting here keeps one heavily evidenced recommendation from bloating a request.
	 */
	const MAX_EVIDENCE = 50;

	/**
	 * Requests in one run at most. A store with a long backlog drains it over a few sweeps instead
	 * of hammering the endpoint (the hub allows 30 requests a minute per install).
	 */
	const MAX_REQUESTS_PER_RUN = 10;

	/** Seconds to wait after a temporary refusal that named no Retry-After, and the most to wait. */
	const DEFAULT_BACKOFF = 900;
	const MAX_BACKOFF = 21600;

	/**
	 * Whether the operator has switched the relay on and given it somewhere to send to.
	 *
	 * @return bool
	 */
	public static function isEnabled() {

		$config = ConfigboxChatAdvisorHelper::getConfigRow();

		return !empty($config->ai_vendor_relay) && $config->ai_vendor_relay == '1'
			&& !empty($config->ai_vendor_relay_url);

	}

	/**
	 * Whether the visitors' own words go with the recommendations.
	 *
	 * An install sitting between updates has no column yet; that reads as ON, because turning the
	 * relay on has always meant sending the quotes and an absent column must not silently change
	 * what a consenting install does.
	 *
	 * @return bool
	 */
	public static function sendsVerbatim() {

		$config = ConfigboxChatAdvisorHelper::getConfigRow();

		return !isset($config->ai_vendor_relay_verbatim) || $config->ai_vendor_relay_verbatim == '1';

	}

	/**
	 * The one definition of "due", shared by the relay, the admin's pending count and the preview.
	 *
	 * Due is: never sent, changed since it was sent, OR last delivered under the other setting of
	 * the quotes switch. The last clause is what makes turning quotes OFF reach the vendor: the hub
	 * replaces what it holds with every resend, so resending with nulls erases the wording there.
	 * (Turning them back on resends with the quotes, which is what the switch then says.)
	 * Rows the vendor REJECTED are not re-offered until they change - sending the same row again
	 * would only be rejected again.
	 *
	 * `verbatim_sent` changes only when a send settles (stored or rejected), never on a failed
	 * attempt - so a resend that fails keeps the row due until it actually goes through.
	 *
	 * Expects `r` = the recommendations table and `l` = the relay log, LEFT JOINed on the row id.
	 *
	 * @return string
	 */
	protected static function dueCondition() {

		// After an identity change everything is due (see identityChanged); the stamps are only
		// cleared when a real run adopts the new identity, so a preview changes nothing.
		if (self::identityChanged()) {
			return "r.`stakeholder` = 'vendor'";
		}

		$verbatim = self::sendsVerbatim() ? '1' : '0';

		return "r.`stakeholder` = 'vendor'
			AND (r.`relayed_at` IS NULL OR r.`relayed_at` < r.`updated_at`
				OR (l.`sent_at` IS NOT NULL AND l.`verbatim_sent` <> '".$verbatim."'))";

	}

	/**
	 * How many vendor recommendations the next runs would send.
	 *
	 * @return int
	 */
	public static function countDue() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT COUNT(*) FROM `#__configbox_chat_recommendations` r
		LEFT JOIN `#__configbox_chat_recommendation_relays` l ON l.`recommendation_id` = r.`id`
		WHERE ".self::dueCondition());

		return (int) $db->loadResult();

	}

	/**
	 * Sends every vendor recommendation that is due, in size-bounded batches.
	 *
	 * Outcomes are PER ROW, read from the hub's answer: a stored row is stamped (and keeps the hub's
	 * id), a row the hub rejected is stamped too and logged with the hub's reason - it is not
	 * offered again until it changes, so one bad row can no longer hold back the rest. A temporary
	 * refusal (429, 5xx, a timeout) stamps nothing, ends the run and waits: the hub's Retry-After,
	 * else DEFAULT_BACKOFF. A permanent refusal of the whole request (a 400, a redirect, a 401)
	 * stamps nothing and ends the run; it is a configuration problem the admin sees.
	 *
	 * @param bool $dryRun true collects the FIRST request's payload WITHOUT sending or stamping, for
	 *                     people to read: the licence proof in it is shortened
	 * @return array{due: int, sent: int, rejected: int, payload: array|null, error: string|null, deferredUntil: string|null}
	 */
	public static function relayPending($dryRun = false) {

		$result = array('due' => self::countDue(), 'sent' => 0, 'rejected' => 0, 'payload' => null, 'error' => null, 'deferredUntil' => null);

		if ($result['due'] === 0) {
			return $result;
		}

		$config = ConfigboxChatAdvisorHelper::getConfigRow();
		$url = rtrim((string) $config->ai_vendor_relay_url, '/').'/v1/recommendations';

		if (!$dryRun) {

			// The hub asked us to wait (or did not answer): a sweep in the meantime sends nothing.
			$deferredUntil = (string) ConfigboxSystemVars::getVar('vendor_relay_retry_after');
			if ($deferredUntil !== '' && $deferredUntil > gmdate('Y-m-d H:i:s')) {
				$result['deferredUntil'] = $deferredUntil;
				return $result;
			}

			$urlProblem = self::checkUrl((string) $config->ai_vendor_relay_url);
			if ($urlProblem !== null) {
				self::finishRun(0, $urlProblem, null);
				$result['error'] = $urlProblem;
				return $result;
			}

			self::adoptIdentity();

		}

		$includeVerbatim = self::sendsVerbatim();
		$install = self::getInstallEnvelopePart();

		$requests = 0;
		$afterId = 0;

		while (true) {

			$rows = self::loadDue($afterId, self::MAX_PER_BATCH);

			if (!count($rows)) {
				break;
			}

			$afterId = (int) end($rows)->id;

			foreach (self::cutBatches($rows, $includeVerbatim, $install) as $batch) {

				if ($dryRun) {
					// For people to read (the admin preview, the CLI's --dry-run): the licence
					// proof is a credential - whoever holds it can send as this store - so it is
					// shown shortened, and a pasted preview or a screenshot does not hand it out.
					$shown = $install;
					if (isset($shown['proof'])) {
						$shown['proof'] = substr($shown['proof'], 0, 8).'…';
					}
					$result['payload'] = self::envelope($shown, $batch['records']);
					return $result;
				}

				$outcome = self::sendBatch($url, $install, $batch, $includeVerbatim);

				$requests += $outcome['requests'];
				$result['sent'] += $outcome['sent'];
				$result['rejected'] += $outcome['rejected'];

				if ($outcome['error'] !== null) {
					$result['error'] = $outcome['error'];
					self::finishRun($result['sent'], $outcome['error'], $outcome['retryAfter']);
					return $result;
				}

				if ($requests >= self::MAX_REQUESTS_PER_RUN) {
					break 2;
				}

			}

		}

		self::finishRun($result['sent'], null, null);

		return $result;

	}

	/**
	 * The transparency ledger: when the relay last ran and what happened. Continuous visibility is
	 * what makes an opt-in trustworthy - the admin surfaces these.
	 *
	 * @param int $sent
	 * @param string|null $error
	 * @param int|null $retryAfter seconds to wait before the next attempt, null for no wait
	 */
	protected static function finishRun($sent, $error, $retryAfter) {

		ConfigboxSystemVars::setVar('vendor_relay_last_at', gmdate('Y-m-d H:i:s'));
		ConfigboxSystemVars::setVar('vendor_relay_last_error', ($error !== null) ? $error : '');
		ConfigboxSystemVars::setVar('vendor_relay_retry_after', ($retryAfter !== null) ? gmdate('Y-m-d H:i:s', time() + $retryAfter) : '');

		if ($error === null || $sent > 0) {
			ConfigboxSystemVars::setVar('vendor_relay_last_count', (string) $sent);
		}

		if ($error !== null) {
			KLog::log('Vendor relay failed: '.$error, 'error');
		}

	}

	/**
	 * Plain https only, so that nothing - the quotes least of all - crosses the network in clear.
	 * A dev or test site may point at a local hub over http: local host names are allowed.
	 *
	 * @param string $url
	 * @return string|null what is wrong with it, or null
	 */
	public static function checkUrl($url) {

		$parts = parse_url(trim($url));
		$scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
		$host = isset($parts['host']) ? strtolower(trim($parts['host'], '[]')) : '';

		if ($host === '') {
			return 'The vendor endpoint URL is not a valid address: '.$url;
		}

		if ($scheme === 'https') {
			return null;
		}

		$local = in_array($host, array('localhost', '127.0.0.1', '::1', 'host.docker.internal'), true)
			|| preg_match('/\.(localhost|test|local|internal|ddev\.site)$/', $host);

		if ($scheme === 'http' && $local) {
			return null;
		}

		return 'The vendor endpoint must use https:// - '.$url.' was not used.';

	}

	/**
	 * The next due rows after a given id, with their evidence (newest MAX_EVIDENCE, oldest first)
	 * and the number of distinct visitors behind each.
	 *
	 * @param int $afterId
	 * @param int $limit
	 * @return object[]
	 */
	protected static function loadDue($afterId, $limit) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("
		SELECT r.* FROM `#__configbox_chat_recommendations` r
		LEFT JOIN `#__configbox_chat_recommendation_relays` l ON l.`recommendation_id` = r.`id`
		WHERE ".self::dueCondition()." AND r.`id` > ".(int) $afterId."
		ORDER BY r.`id` ASC
		LIMIT ".(int) $limit);

		$due = (array) $db->loadObjectList();

		if (!count($due)) {
			return array();
		}

		$ids = array();
		foreach ($due as $recommendation) {
			$recommendation->evidence = array();
			$ids[(int) $recommendation->id] = $recommendation;
		}

		$db->setPreparedQuery("
		SELECT * FROM `#__configbox_chat_recommendation_evidence`
		WHERE `recommendation_id` IN (?) ORDER BY `created_at` ASC, `id` ASC", array(array_keys($ids)));

		foreach ((array) $db->loadObjectList() as $evidence) {
			$ids[(int) $evidence->recommendation_id]->evidence[] = $evidence;
		}

		// How many DISTINCT visitors each recommendation actually hit: the evidencing
		// conversations' user counts (guests get user rows too, so this is people, not
		// page views). Only conversations that still exist can be counted - a fully
		// retention-pruned evidence set yields no row here, and the field stays null:
		// unknown is unknown, the reader falls back to `occurrences`.
		$db->setPreparedQuery("
		SELECT e.`recommendation_id`, COUNT(DISTINCT c.`user_id`) AS visitors
		FROM `#__configbox_chat_recommendation_evidence` e
		INNER JOIN `#__configbox_chat_conversations` c ON c.`id` = e.`conversation_id`
		WHERE e.`recommendation_id` IN (?)
		GROUP BY e.`recommendation_id`", array(array_keys($ids)));

		foreach ((array) $db->loadObjectList() as $count) {
			$ids[(int) $count->recommendation_id]->impactedVisitors = (int) $count->visitors;
		}

		return $due;

	}

	/**
	 * Cuts rows into request-sized batches: at most MAX_PER_BATCH records and MAX_BATCH_BYTES of
	 * JSON each. A single record bigger than the budget still goes alone - the hub decides (413
	 * for that one row, which then is recorded as rejected) rather than this side guessing.
	 *
	 * @param object[] $rows
	 * @param bool $includeVerbatim
	 * @param array $install
	 * @return array[] each {records: array[], rows: object[], bytes: int}
	 */
	protected static function cutBatches(array $rows, $includeVerbatim, array $install) {

		$overhead = strlen(self::encode(self::envelope($install, array())));

		$batches = array();
		$current = array('records' => array(), 'rows' => array(), 'bytes' => $overhead);

		foreach ($rows as $row) {

			$record = self::buildRecord($row, $includeVerbatim);
			$bytes = strlen(self::encode($record)) + 1;

			if (count($current['records']) && ($current['bytes'] + $bytes > self::MAX_BATCH_BYTES || count($current['records']) >= self::MAX_PER_BATCH)) {
				$batches[] = $current;
				$current = array('records' => array(), 'rows' => array(), 'bytes' => $overhead);
			}

			$current['records'][] = $record;
			$current['rows'][] = $row;
			$current['bytes'] += $bytes;

		}

		if (count($current['records'])) {
			$batches[] = $current;
		}

		return $batches;

	}

	/**
	 * Sends one batch and records what became of each row in it.
	 *
	 * @param string $url
	 * @param array $install
	 * @param array $batch {records, rows}
	 * @param bool $includeVerbatim
	 * @return array{sent: int, rejected: int, requests: int, error: string|null, retryAfter: int|null}
	 */
	protected static function sendBatch($url, array $install, array $batch, $includeVerbatim) {

		$outcome = array('sent' => 0, 'rejected' => 0, 'requests' => 1, 'error' => null, 'retryAfter' => null);

		$response = self::post($url, self::envelope($install, $batch['records']));
		$status = $response['status'];
		$body = $response['body'];

		// Too large for the hub: halve and try each half; a single row that is still too large is
		// rejected for good (until it changes) instead of blocking every later row.
		if ($status === 413) {

			if (count($batch['rows']) > 1) {

				$half = (int) ceil(count($batch['rows']) / 2);

				foreach (array(0, $half) as $offset) {

					$part = array(
						'records' => array_slice($batch['records'], $offset, $half),
						'rows' => array_slice($batch['rows'], $offset, $half),
					);

					$sub = self::sendBatch($url, $install, $part, $includeVerbatim);

					$outcome['sent'] += $sub['sent'];
					$outcome['rejected'] += $sub['rejected'];
					$outcome['requests'] += $sub['requests'];

					if ($sub['error'] !== null) {
						$outcome['error'] = $sub['error'];
						$outcome['retryAfter'] = $sub['retryAfter'];
						return $outcome;
					}

				}

				return $outcome;

			}

			self::recordOutcome($batch['rows'][0], 'rejected', 'too-large: the hub refused this recommendation as too large', $includeVerbatim, null, true);
			$outcome['rejected'] = 1;

			return $outcome;

		}

		// Per-item answers: a 2xx with at least one row stored, or the hub's 422 "all-rejected"
		// problem, which carries the same `results` list.
		$hasResults = is_array($body) && isset($body['results']) && is_array($body['results']);

		if (($status >= 200 && $status <= 299) || ($status === 422 && $hasResults)) {

			if (!$hasResults) {

				// An answer without per-item results (a hub before results existed): the request
				// as a whole was accepted, so every row in it was.
				foreach ($batch['rows'] as $row) {
					self::recordOutcome($row, 'sent', null, $includeVerbatim, null, true);
				}

				$outcome['sent'] = count($batch['rows']);

				return $outcome;

			}

			foreach ($batch['rows'] as $index => $row) {

				$item = self::findResult($body['results'], $index, (int) $row->id);

				if ($item !== null && isset($item['status']) && $item['status'] === 'rejected') {
					$reason = (isset($item['code']) ? (string) $item['code'] : 'rejected').(isset($item['detail']) ? ': '.(string) $item['detail'] : '');
					self::recordOutcome($row, 'rejected', $reason, $includeVerbatim, null, true);
					$outcome['rejected']++;
				}
				elseif ($item !== null) {
					self::recordOutcome($row, 'sent', null, $includeVerbatim, isset($item['id']) ? (int) $item['id'] : null, true);
					$outcome['sent']++;
				}
				else {
					// The hub did not mention it. Not stamped: it goes again next run.
					self::recordOutcome($row, 'failed', 'no result for this recommendation in the hub\'s answer', $includeVerbatim, null, false);
				}

			}

			return $outcome;

		}

		// The request as a whole failed. Nothing is stamped; every row stays due.
		$outcome['error'] = self::describeFailure($response);

		// Temporary: the hub is busy, closed or down, or the network is. Wait before trying again.
		if ($status === 0 || $status === 429 || $status >= 500) {
			$outcome['retryAfter'] = ($response['retryAfter'] !== null)
				? max(60, min(self::MAX_BACKOFF, $response['retryAfter']))
				: self::DEFAULT_BACKOFF;
		}

		foreach ($batch['rows'] as $row) {
			self::recordOutcome($row, 'failed', $outcome['error'], $includeVerbatim, null, false);
		}

		return $outcome;

	}

	/**
	 * The hub's answer for one submitted record: by position (the hub answers in request order),
	 * checked against the externalId or the `index` rejected entries carry, else looked up by
	 * externalId.
	 *
	 * @param array $results
	 * @param int $index
	 * @param int $externalId
	 * @return array|null
	 */
	protected static function findResult(array $results, $index, $externalId) {

		if (isset($results[$index]) && is_array($results[$index])
			&& ((isset($results[$index]['externalId']) && (int) $results[$index]['externalId'] === $externalId)
				|| (isset($results[$index]['index']) && (int) $results[$index]['index'] === $index))) {
			return $results[$index];
		}

		foreach ($results as $item) {
			if (is_array($item) && isset($item['externalId']) && (int) $item['externalId'] === $externalId) {
				return $item;
			}
		}

		return null;

	}

	/**
	 * A one-line account of a failed request, for the log and the admin.
	 *
	 * @param array $response from post()
	 * @return string
	 */
	protected static function describeFailure(array $response) {

		if ($response['transportError'] !== null) {
			return 'transport: '.$response['transportError'];
		}

		$status = $response['status'];

		if ($status >= 300 && $status <= 399) {
			return 'HTTP '.$status.': the endpoint redirects'.($response['location'] !== null ? ' to '.$response['location'] : '')
				.' - set the final https:// address as the vendor endpoint URL';
		}

		$body = $response['body'];

		if (is_array($body) && (isset($body['code']) || isset($body['detail']))) {
			return 'HTTP '.$status.': '.(isset($body['code']) ? (string) $body['code'] : '')
				.(isset($body['detail']) ? ' - '.(string) $body['detail'] : '');
		}

		return 'HTTP '.$status.': '.substr($response['raw'], 0, 300);

	}

	/**
	 * Identity and usage, built once per run.
	 *
	 * @return array
	 */
	protected static function getInstallEnvelopePart() {

		$install = self::getInstallIdentity();

		// The usage picture that sizes the impact: current running totals + a ~30-day-old
		// snapshot. Fail-soft - an install where the stats table is missing still relays.
		try {
			$install['usage'] = ConfigboxUsageStatsHelper::getUsageForRelay();
		}
		catch (Exception $e) {
			KLog::log('Usage stats unavailable for the vendor relay: '.$e->getMessage(), 'error');
		}

		return $install;

	}

	/**
	 * @param array $install
	 * @param array[] $records
	 * @return array
	 */
	protected static function envelope(array $install, array $records) {

		return array(
			'schemaVersion' => self::SCHEMA_VERSION,
			'sentAt' => gmdate('Y-m-d\TH:i:s\Z'),
			'install' => $install,
			'recommendations' => $records,
		);

	}

	/**
	 * @param array $data
	 * @return string
	 */
	protected static function encode(array $data) {
		return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 * The versioned envelope for a set of recommendation rows (evidence attached).
	 *
	 * @param object[] $recommendations
	 * @param bool $includeVerbatim false strips the visitors' own words, keeping everything else
	 * @return array
	 */
	public static function buildEnvelope(array $recommendations, $includeVerbatim = true) {

		$records = array();

		foreach ($recommendations as $row) {
			$records[] = self::buildRecord($row, $includeVerbatim);
		}

		return self::envelope(self::getInstallEnvelopePart(), $records);

	}

	/**
	 * One recommendation as the wire format has it.
	 *
	 * @param object $row with ->evidence (oldest first) and optionally ->impactedVisitors
	 * @param bool $includeVerbatim false strips the visitors' own words, keeping everything else
	 * @return array
	 */
	public static function buildRecord($row, $includeVerbatim = true) {

		$evidence = array();

		// The newest entries: the list is oldest first, so the tail.
		foreach (array_slice((array) $row->evidence, -self::MAX_EVIDENCE) as $entry) {
			$evidence[] = array(
				'conversationRef' => (string) $entry->conversation_ref,
				// The quote is the one evidence field that carries a customer's own wording.
				// Nulled rather than dropped: `quote` is a known field of the v1 envelope, and
				// the hub reads a null as "not shared", not as a malformed entry. The note stays
				// - it is the analysis's own summary, not the visitor speaking.
				'quote' => ($includeVerbatim && $entry->quote !== null) ? (string) $entry->quote : null,
				'note' => ($entry->note !== null) ? (string) $entry->note : null,
				// Whose words: a visitor's ("human") or an AI agent's about its own session ("agent",
				// with the session's AGNT-... reference in conversationRef). Additive in the hub's v1.
				'source' => (isset($entry->source) && (string) $entry->source === 'agent') ? 'agent' : 'human',
			);
		}

		return array(
			'externalId' => (int) $row->id,
			'stakeholder' => (string) $row->stakeholder,
			'rootCause' => ($row->root_cause !== null) ? (string) $row->root_cause : null,
			'title' => (string) $row->title,
			'body' => ($row->body !== null) ? (string) $row->body : null,
			// The representative question can be a visitor's wording too, so it follows the
			// quotes switch.
			'customerQuestion' => ($includeVerbatim && $row->customer_question !== null) ? (string) $row->customer_question : null,
			'devBrief' => ($row->dev_brief !== null) ? (string) $row->dev_brief : null,
			'tag' => ($row->tag !== null) ? (string) $row->tag : null,
			'severity' => ($row->severity !== null) ? (string) $row->severity : null,
			'fixComplexity' => ($row->fix_complexity !== null) ? (string) $row->fix_complexity : null,
			'effect' => (int) $row->effect,
			'effort' => (int) $row->effort,
			'ratio' => (float) $row->ratio,
			'blocksPurchase' => ($row->blocks_purchase == '1'),
			'status' => (string) $row->status,
			'occurrences' => (int) $row->occurrences,
			'impactedVisitors' => isset($row->impactedVisitors) ? (int) $row->impactedVisitors : null,
			'firstSeenAt' => ($row->first_seen_at !== null) ? (string) $row->first_seen_at : null,
			'lastEvidencedAt' => ($row->last_evidenced_at !== null) ? (string) $row->last_evidenced_at : null,
			// Where it came from: human, agent or both. A change of it comes with new evidence, which
			// bumps updated_at - so the recommendation is sent again like any changed one.
			'source' => (isset($row->source) && in_array((string) $row->source, array('agent', 'both'), true)) ? (string) $row->source : 'human',
			'evidence' => $evidence,
		);

	}

	/**
	 * Who this install is, without giving anything away.
	 *
	 * The IDENTITY names this one installation; the licence key only PROVES it. Several stores can
	 * share a licence key (and every dev site of a vendor does), so the key alone must not name a
	 * store - the hub would pour their records into one bucket. So:
	 *
	 *   proof    = sha256("cbx-insights-proof|v1|" . licence key)            sent, never shown in full
	 *   identity = "cbx-" . first 40 hex of sha256(proof . "|" . siteUrl)
	 *
	 * The hub recomputes the identity from the proof and the envelope's siteUrl, so nobody can post
	 * as this store without its key, and neither hash can be turned back into the key. A store that
	 * moves to another address or key becomes a new store at the hub; relayPending() notices the
	 * changed identity and sends everything again under the new one.
	 *
	 * The siteUrl must therefore be STABLE across web requests and scheduled runs: the platform's
	 * base URL; under the Joomla console (no request, a joomla.invalid placeholder) the HTTP_HOST the
	 * scheduled scripts pass, else the store website from the shop data. Always https, lowercased, no
	 * trailing slash. An unlicensed install sends a hash of that URL and no proof (unverified at the hub).
	 *
	 * @return array{identity: string, siteUrl: string, platform: string, cbxVersion: string, phpVersion: string, language: string, proof?: string}
	 */
	public static function getInstallIdentity() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `product_key` FROM `#__configbox_config` LIMIT 1");
		$productKey = trim((string) $db->loadResult());

		$siteUrl = self::getStableSiteUrl();

		$install = array(
			'identity' => 'site-'.substr(hash('sha256', $siteUrl), 0, 40),
			'siteUrl' => $siteUrl,
			'platform' => (string) KenedoPlatform::getName(),
			'cbxVersion' => (string) KenedoPlatform::p()->getApplicationVersion(),
			'phpVersion' => PHP_VERSION,
			// The store's languages: quotes arrive in whatever language its visitors write.
			'language' => self::getLanguageTags(),
		);

		if ($productKey !== '') {
			$proof = hash('sha256', 'cbx-insights-proof|v1|'.$productKey);
			$install['identity'] = 'cbx-'.substr(hash('sha256', $proof.'|'.$siteUrl), 0, 40);
			$install['proof'] = $proof;
		}

		return $install;

	}

	/**
	 * The site's base URL, the same in a web request and a scheduled run (see getInstallIdentity).
	 *
	 * @return string
	 */
	protected static function getStableSiteUrl() {

		$siteUrl = (string) KenedoPlatform::p()->getUrlBase();

		// The Joomla console application bootstraps with a joomla.invalid placeholder URL. The
		// scheduled scripts pass HTTP_HOST for exactly this class of problem (see the api:export
		// precedent) - honor it here too. getenv, not $_SERVER: the CLI's variables_order does not
		// put environment into $_SERVER. Without it, the store website from the shop data.
		if ($siteUrl === '' || strpos($siteUrl, 'joomla.invalid') !== false) {

			$envHost = (string) getenv('HTTP_HOST');

			if ($envHost !== '') {
				$siteUrl = 'https://'.$envHost;
			}
			else {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `shopwebsite` FROM `#__configbox_shopdata` LIMIT 1");
				$website = trim((string) $db->loadResult());
				if ($website !== '') {
					$siteUrl = (preg_match('#^https?://#i', $website) === 1) ? $website : 'https://'.$website;
				}
			}

		}

		// One scheme, always: a platform can answer http in one context and https in another
		// (Magento's getBaseUrl() follows the CURRENT request, and cron has none, so it reads
		// web/unsecure/base_url; WordPress can mix them too). The identity hashes this URL, so a
		// scheme that differs between cron and the admin would flip it on every run.
		return 'https://'.rtrim(strtolower((string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $siteUrl)), '/');

	}

	/**
	 * The store's language tags, comma-separated (e.g. "de-DE,en-GB").
	 *
	 * @return string
	 */
	protected static function getLanguageTags() {

		try {
			$tags = array_keys((array) KenedoPlatform::p()->getLanguages());
		}
		catch (Exception $e) {
			$tags = array();
		}

		$tags = array_values(array_filter(array_map('strval', $tags), function ($tag) {
			return preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $tag) === 1;
		}));
		sort($tags);

		return substr(implode(',', $tags), 0, 200);

	}

	/**
	 * Whether this install's identity changed since the last send - a new address or licence key,
	 * or the first send after the identity scheme itself changed (2026-12; the identity used to be
	 * the key's hash alone). The hub holds what was sent under the OLD identity as another store,
	 * so everything is due again. Only counts when something was ever sent: a store that never
	 * relayed simply adopts its identity.
	 *
	 * @return bool
	 */
	protected static function identityChanged() {

		if (self::$identityChanged !== null) {
			return self::$identityChanged;
		}

		$current = self::getInstallIdentity()['identity'];
		$stored = (string) ConfigboxSystemVars::getVar('vendor_relay_identity');

		if ($stored === $current) {
			return self::$identityChanged = false;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT
			(SELECT COUNT(*) FROM `#__configbox_chat_recommendation_relays`)
			+ (SELECT COUNT(*) FROM `#__configbox_chat_recommendations` WHERE `stakeholder` = 'vendor' AND `relayed_at` IS NOT NULL)");

		return self::$identityChanged = ((int) $db->loadResult() > 0);

	}

	/** @var bool|null per-request cache of identityChanged() */
	protected static $identityChanged = null;

	/**
	 * Makes everything due again under the current identity (see identityChanged): the stamps and
	 * the log describe what the hub holds under the OLD identity, which is another store now.
	 */
	protected static function adoptIdentity() {

		if (self::identityChanged()) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("UPDATE `#__configbox_chat_recommendations` SET `relayed_at` = NULL WHERE `stakeholder` = 'vendor'");
			$db->query();
			$db->setQuery("DELETE FROM `#__configbox_chat_recommendation_relays`");
			$db->query();
			KLog::log('Vendor relay: the install identity changed, so every vendor recommendation is sent again under the new one.', 'warning');
		}

		ConfigboxSystemVars::setVar('vendor_relay_identity', self::getInstallIdentity()['identity']);
		self::$identityChanged = false;

	}

	/**
	 * Writes what became of one recommendation, and stamps it when it is settled.
	 *
	 * INSERT .. ON DUPLICATE KEY so an overlapping manual run and scheduled sweep cannot leave two
	 * log rows for one recommendation - the unique key is the guard, and racing to write is normal.
	 * `attempts` accumulates across sends; every other column describes the latest one. A failure
	 * leaves `sent_at`, `hub_id` and `verbatim_sent` alone: they record the last time the row
	 * actually reached the vendor and how, and a bad minute since does not undo that (nor may it
	 * cancel a pending resend after the quotes switch was flipped).
	 *
	 * THE STAMP is the row's own `updated_at` as it was read, not a clock reading: the reconciler
	 * writes `updated_at` from both PHP's and the database's clocks, and comparing a stamp from one
	 * against a change time from the other can hide a change made right after a send. Stamped with
	 * the version that was sent, a later change - whichever clock wrote it - is strictly newer.
	 *
	 * Fail-soft like the rest of the relay: a log that cannot be written must not turn a delivered
	 * batch into a failure the caller reports.
	 *
	 * @param object $row the recommendation as loaded for this send
	 * @param string $status sent|rejected|failed
	 * @param string|null $error
	 * @param bool $verbatimSent What actually left, NOT what the setting currently says
	 * @param int|null $hubId the hub's id for it, when the hub said
	 * @param bool $stamp whether this outcome settles the current version of the row
	 */
	protected static function recordOutcome($row, $status, $error, $verbatimSent, $hubId, $stamp) {

		$db = KenedoPlatform::getDb();

		$isSent = ($status === 'sent');

		try {

			$db->setPreparedQuery("
			INSERT INTO `#__configbox_chat_recommendation_relays`
				(`recommendation_id`, `status`, `attempts`, `verbatim_sent`, `last_error`, `hub_id`, `sent_at`, `created_at`)
			VALUES
				(:id, :status, 1, :verbatim, :error, :hub_id, ".($isSent ? 'NOW()' : 'NULL').", NOW())
			ON DUPLICATE KEY UPDATE
				`status` = VALUES(`status`),
				`attempts` = `attempts` + 1,
				`verbatim_sent` = IF(VALUES(`status`) = 'failed', `verbatim_sent`, VALUES(`verbatim_sent`)),
				`last_error` = VALUES(`last_error`),
				`hub_id` = COALESCE(VALUES(`hub_id`), `hub_id`)".($isSent ? ",\n\t\t\t\t`sent_at` = NOW()" : ''), array(
				'id' => (int) $row->id,
				'status' => (string) $status,
				'verbatim' => $verbatimSent ? '1' : '0',
				// The column is VARCHAR(255) and a transport error can be far longer; an
				// over-length value would abort the write and lose the whole outcome.
				'error' => ($error !== null) ? mb_substr((string) $error, 0, 255) : null,
				'hub_id' => ($hubId !== null) ? (int) $hubId : null,
			));

			$db->query();

		}
		catch (Exception $e) {
			KLog::log('The vendor relay log could not be written: '.$e->getMessage(), 'error');
		}

		if ($stamp) {
			$db->setPreparedQuery("
			UPDATE `#__configbox_chat_recommendations` SET `relayed_at` = COALESCE(:version, NOW()) WHERE `id` = :id", array(
				'version' => ($row->updated_at !== null) ? (string) $row->updated_at : null,
				'id' => (int) $row->id,
			));
			$db->query();
		}

	}

	/**
	 * How many recommendations are sitting on a failed last attempt.
	 *
	 * The one number that turns the aggregate "the last run failed" into something actionable.
	 * Fail-soft: an install that has not run the update yet has no table, and no news is zero.
	 *
	 * @return int
	 */
	public static function countFailed() {

		try {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendation_relays` WHERE `status` = 'failed'");
			return (int) $db->loadResult();
		}
		catch (Exception $e) {
			return 0;
		}

	}

	/**
	 * How many recommendations the vendor's endpoint refused for good (until they change).
	 *
	 * @return int
	 */
	public static function countRejected() {

		try {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendation_relays` WHERE `status` = 'rejected'");
			return (int) $db->loadResult();
		}
		catch (Exception $e) {
			return 0;
		}

	}

	/**
	 * One POST, curl, fail-soft. Redirects are NOT followed: curl repeats a redirected POST as a
	 * GET, and the admin would see the target's answer to the wrong request.
	 *
	 * @param string $url
	 * @param array $payload
	 * @return array{status: int, body: array|null, raw: string, transportError: string|null, retryAfter: int|null, location: string|null}
	 */
	protected static function post($url, array $payload) {

		$headers = array();

		$handle = curl_init($url);

		curl_setopt_array($handle, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => self::encode($payload),
			CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json'),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$headers) {
				$parts = explode(':', $line, 2);
				if (count($parts) === 2) {
					$headers[strtolower(trim($parts[0]))] = trim($parts[1]);
				}
				return strlen($line);
			},
		));

		$raw = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$curlError = curl_error($handle);

		curl_close($handle);

		$retryAfter = null;
		if (isset($headers['retry-after'])) {
			$value = $headers['retry-after'];
			if (ctype_digit($value)) {
				$retryAfter = (int) $value;
			}
			elseif (($time = strtotime($value)) !== false) {
				$retryAfter = max(0, $time - time());
			}
		}

		$body = is_string($raw) ? json_decode($raw, true) : null;

		return array(
			'status' => ($raw === false) ? 0 : $status,
			'body' => is_array($body) ? $body : null,
			'raw' => is_string($raw) ? $raw : '',
			'transportError' => ($raw === false) ? $curlError : null,
			'retryAfter' => $retryAfter,
			'location' => isset($headers['location']) ? $headers['location'] : null,
		);

	}

}
