<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The reconciler: folds newly analysed conversations into the recommendation backlog.
 *
 * This replaced the snapshot Insights report as the corpus analysis. Where generateReport()
 * re-derived every finding from up to 300 conversations on every run, the reconciler processes
 * ONLY conversations analysed since its last visit (the `reconciled_at` watermark), against a
 * compact summary of the existing backlog, and emits structured mutations: attach evidence to a
 * known recommendation, open a new one, or rescore. Cost is O(new conversations), the backlog is
 * always current, and findings keep their identity across time.
 *
 * Invariants enforced here in code, not hoped for in the prompt:
 * - A new recommendation must cite at least one conversation OF THIS BATCH as evidence, with the
 *   quote captured - no evidence, no row.
 * - Evidence is deduplicated per (recommendation, conversation reference).
 * - New evidence on a `completed` recommendation reopens it (`reopened_at`; the fix did not hold);
 *   a `dismissed` recommendation accumulates evidence silently but stays dismissed - a human said
 *   no, and the reconciler does not overrule humans.
 * - A batch that fails (API error, unparseable answer) stamps nothing, so the next run retries it.
 *
 * @see docs/internal/specs/com_configbox_chat_recommendation_backlog_proposal.md
 * @see ConfigboxChatOutreachHelper the read side (screen + email)
 */
class ConfigboxChatReconcilerHelper {

	/**
	 * Conversations per model call. Five, not more: the ANSWER grows with the batch (every open
	 * mutation carries body, brief and quoted evidence), and on the Claude 5 family max_tokens caps
	 * hidden thinking PLUS visible text - a 10-conversation batch starved the JSON mid-object in
	 * the very first real run.
	 */
	const BATCH_SIZE = 5;

	/**
	 * Processes every analysed-but-unreconciled conversation, in batches.
	 *
	 * @param int $maxConversations Per run, a lid on API spend
	 * @return array{processed: int, opened: int, attached: int, regressed: int, failed: int}
	 * @throws Exception when the advisor is unconfigured
	 */
	public static function reconcile($maxConversations = 50) {

		$settings = ConfigboxChatAdvisorHelper::getSettings();

		if (!ConfigboxAiGateway::isUsable($settings['analysisModel'])) {
			throw new Exception('The model chosen for the journal analysis has no key for its provider, so the backlog cannot be reconciled.');
		}

		$db = KenedoPlatform::getDb();
		$summary = array('processed' => 0, 'opened' => 0, 'attached' => 0, 'regressed' => 0, 'failed' => 0);

		while ($summary['processed'] + $summary['failed'] < $maxConversations) {

			// Re-analysis produces a fresh lessons text, so "reconciled before the lessons changed"
			// counts as due again; the evidence dedup keeps that from double-attaching.
			$db->setPreparedQuery("
			SELECT c.*, s.`text` AS product_title
			FROM `#__configbox_chat_conversations` AS c
			LEFT JOIN `#__configbox_strings` AS s
				ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = :languageTag
			WHERE c.`lessons_learned` IS NOT NULL
				AND c.`persona` <> :authorPersona
				AND (c.`reconciled_at` IS NULL OR c.`reconciled_at` < c.`lessons_learned_at`)
			ORDER BY c.`updated_at` ASC
			LIMIT ".self::BATCH_SIZE, array(
				'languageTag'   => KText::getLanguageTag(),
				// Belt and braces behind analyzeIdleConversations(), which already refuses to write
				// lessons for one: a back-office authoring conversation must never become a
				// recommendation, and this is the last query before it could.
				'authorPersona' => ConfigboxChatAdvisorHelper::PERSONA_AUTHOR,
			));

			$batch = (array) $db->loadObjectList();

			if (!count($batch)) {
				break;
			}

			try {
				$applied = self::reconcileBatch($batch, $settings);
				$summary['processed'] += count($batch);
				$summary['opened'] += $applied['opened'];
				$summary['attached'] += $applied['attached'];
				$summary['regressed'] += $applied['regressed'];
			}
			catch (Exception $e) {
				// Nothing was stamped, so the batch is retried next run. Stop rather than loop on
				// the same failure within one run.
				KLog::log('Backlog reconciliation failed: '.$e->getMessage(), 'error');
				$summary['failed'] += count($batch);
				break;
			}

		}

		if ($summary['processed'] > 0) {
			KLog::log('Backlog reconciliation: '.$summary['processed'].' conversation(s) -> '
				.$summary['opened'].' opened, '.$summary['attached'].' evidence attached, '
				.$summary['regressed'].' regressed.', 'info');
		}

		return $summary;

	}

	/**
	 * FOR THE TEST SUITE: one conversation run through the reconciler's own steps with the model
	 * left out - the prompt the model would be given is returned, and the answer handed in is
	 * applied exactly as a model's would be. It is what lets a test say "a review still reaches
	 * the backlog" without a model call. Nothing in the product calls it.
	 *
	 * @param int $conversationId
	 * @param string|null $answerText What the model would have answered; null only builds the prompt
	 * @return array{prompt: string, applied: array|null}
	 * @throws Exception when the conversation has no review, or the answer does not parse
	 */
	public static function reconcileOneWithAnswer($conversationId, $answerText = null) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT c.*, s.`text` AS product_title
			FROM `#__configbox_chat_conversations` AS c
			LEFT JOIN `#__configbox_strings` AS s
				ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = :languageTag
			WHERE c.`id` = :id AND c.`lessons_learned` IS NOT NULL", array(
				'languageTag' => KText::getLanguageTag(),
				'id' => (int) $conversationId,
			));
		$conversation = $db->loadObject();

		if (!$conversation) {
			throw new Exception('Conversation '.(int) $conversationId.' has no review to fold in.');
		}

		$batch = array($conversation);

		return array(
			'prompt' => self::buildUserPrompt($batch),
			'applied' => ($answerText !== null) ? self::applyAnswer($batch, (string) $answerText) : null,
		);

	}

	/**
	 * One batch, one model call, mutations applied, watermarks stamped.
	 *
	 * @param object[] $batch Conversation rows (with product_title)
	 * @param array $settings
	 * @return array{opened: int, attached: int, regressed: int}
	 * @throws Exception on API failure or an unparseable answer (nothing stamped then)
	 */
	protected static function reconcileBatch(array $batch, array $settings) {

		$db = KenedoPlatform::getDb();

		// The refs the model may cite. Anything else it invents is dropped on apply.
		$validRefs = array();
		foreach ($batch as $conversation) {
			$validRefs[$conversation->reference] = (int) $conversation->id;
		}

		$response = ConfigboxAiGateway::send(array(
			'model'      => $settings['analysisModel'],
			// max_tokens caps hidden thinking PLUS visible text on the Claude 5 family, and this
			// call both reasons over the whole backlog and emits sizeable JSON. 6000 starved the
			// answer mid-object on the first real run; the batch size above bounds the output, this
			// bounds nothing but failure.
			'max_tokens' => 16000,
			'system'     => array(array('type' => 'text', 'text' => self::buildSystemPrompt())),
			'messages'   => array(array('role' => 'user', 'content' => self::buildUserPrompt($batch))),
		), 300);

		// A capped answer is almost certainly cut mid-JSON - name the real cause instead of
		// letting the parse error below suggest the model misbehaved.
		if (isset($response['stop_reason']) && $response['stop_reason'] === 'max_tokens') {
			throw new Exception('The reconciliation answer hit max_tokens and is truncated - the batch retries next run.');
		}

		$text = '';
		foreach ((isset($response['content']) && is_array($response['content']) ? $response['content'] : array()) as $block) {
			if (isset($block['type']) && $block['type'] === 'text') {
				$text .= $block['text'];
			}
		}

		return self::applyAnswer($batch, $text);

	}

	/**
	 * The second half of a batch: the model's answer parsed, its mutations applied, the batch
	 * stamped as folded in.
	 *
	 * @param object[] $batch Conversation rows
	 * @param string $text The answer's text
	 * @return array{opened: int, attached: int, regressed: int}
	 * @throws Exception on an unparseable answer (nothing stamped then)
	 */
	protected static function applyAnswer(array $batch, $text) {

		$db = KenedoPlatform::getDb();

		$validRefs = array();
		foreach ($batch as $conversation) {
			$validRefs[$conversation->reference] = (int) $conversation->id;
		}

		// The model may fence the JSON; take the outermost object.
		$start = strpos($text, '{');
		$end = strrpos($text, '}');

		if ($start === false || $end === false || $end <= $start) {
			throw new Exception('The reconciliation answer contained no JSON object.');
		}

		$decoded = json_decode(substr($text, $start, $end - $start + 1), true);

		if (!is_array($decoded) || !isset($decoded['mutations']) || !is_array($decoded['mutations'])) {
			throw new Exception('The reconciliation answer did not parse into {mutations: [...]}.');
		}

		$applied = self::applyMutations($decoded['mutations'], $validRefs);

		// Only now, with every mutation applied: the batch is folded in.
		$db->setPreparedQuery("UPDATE `#__configbox_chat_conversations` SET `reconciled_at` = NOW() WHERE `id` IN (?)",
			array(array_values($validRefs)));
		$db->query();

		return $applied;

	}

	/**
	 * Validates and applies the model's mutations. Everything invalid is dropped and logged, never
	 * guessed at - a wrong recommendation is worse than a missed one.
	 *
	 * @param array $mutations
	 * @param array<string, int> $validRefs reference => conversation id, THIS batch only
	 * @return array{opened: int, attached: int, regressed: int}
	 */
	protected static function applyMutations(array $mutations, array $validRefs) {

		$db = KenedoPlatform::getDb();
		$applied = array('opened' => 0, 'attached' => 0, 'regressed' => 0);
		$stakeholders = array_keys(ConfigboxChatOutreachHelper::STAKEHOLDERS);

		foreach ($mutations as $mutation) {

			if (!is_array($mutation) || empty($mutation['op'])) {
				continue;
			}

			switch ($mutation['op']) {

				case 'attach':

					$recId = isset($mutation['recommendationId']) ? (int) $mutation['recommendationId'] : 0;
					$ref = isset($mutation['ref']) ? (string) $mutation['ref'] : '';

					if (!$recId || !isset($validRefs[$ref])) {
						KLog::log('Reconciler dropped an attach mutation (unknown recommendation or reference): '.json_encode($mutation), 'warning');
						break;
					}

					$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => $recId));
					$rec = $db->loadObject();

					if (!$rec) {
						KLog::log('Reconciler dropped an attach to recommendation #'.$recId.' - no such row.', 'warning');
						break;
					}

					if (self::attachEvidence($recId, $ref, $validRefs[$ref], $mutation)) {

						$applied['attached']++;

						// The fix did not hold: evidence arriving on a completed recommendation reopens
						// it (`reopened_at`, a history row - ConfigboxRecommendationWorkflow). A dismissed
						// one stays dismissed - a human said no.
						if ($rec->status === ConfigboxRecommendationWorkflow::STATUS_COMPLETED) {
							ConfigboxRecommendationWorkflow::reopenFromEvidence($recId, 'New evidence ('.$ref.') arrived after this was completed.');
							$applied['regressed']++;
						}

					}

					break;

				case 'open':

					$stakeholder = isset($mutation['stakeholder']) ? (string) $mutation['stakeholder'] : '';
					$title = isset($mutation['title']) ? trim((string) $mutation['title']) : '';
					$evidence = (isset($mutation['evidence']) && is_array($mutation['evidence'])) ? $mutation['evidence'] : array();

					// Only evidence citing THIS batch counts; a recommendation with none left is
					// refused outright - no evidence, no row.
					$evidence = array_values(array_filter($evidence, function ($entry) use ($validRefs) {
						return is_array($entry) && isset($entry['ref']) && isset($validRefs[$entry['ref']]);
					}));

					if (!in_array($stakeholder, $stakeholders, true) || $title === '' || !count($evidence)) {
						KLog::log('Reconciler dropped an open mutation (bad stakeholder, empty title, or no valid evidence): '.json_encode($mutation), 'warning');
						break;
					}

					$effect = isset($mutation['effect']) ? max(0, min(5, (int) $mutation['effect'])) : 0;
					$effort = isset($mutation['effort']) ? max(0, min(5, (int) $mutation['effort'])) : 0;

					$rec = new stdClass();
					$rec->stakeholder = $stakeholder;
					$rec->root_cause = !empty($mutation['rootCause']) ? substr((string) $mutation['rootCause'], 0, 64) : null;
					$rec->title = substr($title, 0, 255);
					$rec->body = isset($mutation['body']) ? (string) $mutation['body'] : null;
					$rec->customer_question = !empty($mutation['customerQuestion']) ? substr((string) $mutation['customerQuestion'], 0, 500) : null;
					$rec->dev_brief = !empty($mutation['devBrief']) ? (string) $mutation['devBrief'] : null;
					$rec->tag = !empty($mutation['tag']) ? substr((string) $mutation['tag'], 0, 32) : null;
					$rec->severity = !empty($mutation['severity']) ? substr((string) $mutation['severity'], 0, 20) : null;
					$rec->fix_complexity = !empty($mutation['fixComplexity']) ? substr((string) $mutation['fixComplexity'], 0, 32) : null;
					$rec->effect = $effect;
					$rec->effort = $effort;
					$rec->ratio = $effort > 0 ? round($effect / $effort, 2) : $effect;
					$rec->blocks_purchase = !empty($mutation['blocksPurchase']) ? '1' : '0';
					$rec->status = 'open';
					$rec->status_source = 'reconciler';
					$rec->occurrences = count($evidence);
					$rec->first_seen_at = KenedoTimeHelper::nowUtc();
					$rec->last_evidenced_at = KenedoTimeHelper::nowUtc();
					$rec->created_at = KenedoTimeHelper::nowUtc();
					$rec->updated_at = KenedoTimeHelper::nowUtc();

					$db->insertObject('#__configbox_chat_recommendations', $rec, 'id');

					foreach ($evidence as $entry) {
						self::attachEvidence((int) $rec->id, (string) $entry['ref'], $validRefs[$entry['ref']], $entry);
					}

					$applied['opened']++;
					break;

				case 'rescore':

					$recId = isset($mutation['recommendationId']) ? (int) $mutation['recommendationId'] : 0;

					if (!$recId) {
						break;
					}

					$effect = isset($mutation['effect']) ? max(0, min(5, (int) $mutation['effect'])) : null;
					$effort = isset($mutation['effort']) ? max(0, min(5, (int) $mutation['effort'])) : null;

					if ($effect === null && $effort === null) {
						break;
					}

					$db->setPreparedQuery("SELECT `effect`, `effort` FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => $recId));
					$current = $db->loadObject();

					if (!$current) {
						break;
					}

					$newEffect = ($effect !== null) ? $effect : (int) $current->effect;
					$newEffort = ($effort !== null) ? $effort : (int) $current->effort;

					$db->setPreparedQuery("
					UPDATE `#__configbox_chat_recommendations` SET
						`effect` = :effect, `effort` = :effort, `ratio` = :ratio, `updated_at` = NOW()
					WHERE `id` = :id", array(
						'effect' => $newEffect,
						'effort' => $newEffort,
						'ratio' => $newEffort > 0 ? round($newEffect / $newEffort, 2) : $newEffect,
						'id' => $recId,
					));
					$db->query();
					break;

				default:
					KLog::log('Reconciler dropped a mutation with unknown op "'.$mutation['op'].'".', 'warning');

			}

		}

		return $applied;

	}

	/**
	 * Inserts one evidence row, deduplicated per (recommendation, reference), and maintains the
	 * recommendation's occurrence counters.
	 *
	 * @param int $recId
	 * @param string $ref
	 * @param int $conversationId
	 * @param array $data quote/note holder
	 * @return bool false when it was a duplicate
	 */
	protected static function attachEvidence($recId, $ref, $conversationId, array $data) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendation_evidence`
			WHERE `recommendation_id` = :recId AND `conversation_ref` = :ref", array('recId' => $recId, 'ref' => $ref));

		if ((int) $db->loadResult() > 0) {
			return false;
		}

		$evidence = new stdClass();
		$evidence->recommendation_id = $recId;
		$evidence->conversation_ref = $ref;
		$evidence->conversation_id = $conversationId ? $conversationId : null;
		$evidence->quote = !empty($data['quote']) ? substr((string) $data['quote'], 0, 2000) : null;
		$evidence->note = !empty($data['note']) ? substr((string) $data['note'], 0, 2000) : null;
		$evidence->created_at = KenedoTimeHelper::nowUtc();

		// Whose words these are: a visitor's, or an AI agent's about its own session.
		$evidence->source = ConfigboxAgentJournalHelper::SOURCE_HUMAN;

		if ($conversationId) {
			$db->setPreparedQuery("SELECT `persona` FROM `#__configbox_chat_conversations` WHERE `id` = ?", array((int) $conversationId));
			$evidence->source = ConfigboxAgentJournalHelper::getSourceOfPersona((string) $db->loadResult());
		}

		$db->insertObject('#__configbox_chat_recommendation_evidence', $evidence, 'id');

		$db->setPreparedQuery("
		UPDATE `#__configbox_chat_recommendations` SET
			`occurrences` = (SELECT COUNT(DISTINCT `conversation_ref`) FROM `#__configbox_chat_recommendation_evidence` WHERE `recommendation_id` = :recId1),
			`last_evidenced_at` = NOW(),
			`updated_at` = NOW()
		WHERE `id` = :recId2", array('recId1' => $recId, 'recId2' => $recId));
		$db->query();

		// human, agent or both - what the Humans / Agents / Both switch filters by.
		ConfigboxAgentJournalHelper::refreshRecommendationSource($recId);

		return true;

	}

	/**
	 * @return string
	 */
	protected static function buildSystemPrompt() {

		return "You maintain the recommendation backlog of a web shop's AI product assistant. The backlog holds "
			."durable, deduplicated recommendations for the shop's team, each owned by one stakeholder:\n"
			."- catalog: missing/unclear product information (for content managers - plain language, no tool or API names)\n"
			."- product-owner: legitimate visitor requests the shop could not fulfil\n"
			."- developers: likely defects (carry a self-contained devBrief)\n"
			."- vendor: missing assistant/tool/API capabilities\n"
			."- team: conversations where a visitor was clearly unhappy, one per distinct cause\n\n"
			."You receive the CURRENT BACKLOG (id, stakeholder, status, cause slug, title) and a batch of NEWLY "
			."ANALYSED conversations (reference, product, satisfaction, lessons review, notable events).\n\n"
			."For each conversation, decide what it evidences. STRONGLY PREFER attaching evidence to an existing "
			."recommendation over opening a near-duplicate - reuse existing cause slugs. Open a new recommendation "
			."only for a genuinely new problem. Ignore chatter that evidences nothing. Do not re-file DISMISSED "
			."recommendations as new ones - attach evidence to the dismissed row if the same issue truly reappears.\n\n"
			."ONE CAUSE, ONE RECOMMENDATION: several conversations showing the same problem are one recommendation "
			."with several evidence entries, never one each.\n\n"
			."Every factual claim must come from the material given. quote fields carry the VISITOR'S OWN WORDS "
			."(near-verbatim, from the lessons or events), never your paraphrase; when there is no usable visitor "
			."wording, leave quote empty and put your observation in note.\n\n"
			."Some entries of the batch are marked SOURCE: AI AGENT - sessions of customers' own AI agents (references "
			."AGNT-...). Treat them like conversations: the same stakeholders, the same backlog, and the SAME "
			."recommendation when an agent and a visitor ran into the same cause. Their quote is the agent's own words "
			."from its feedback or report. Gaps in the shop's tools for agents (a missing tool, a refusal that does not "
			."say what to do, an answer that is too large) are `vendor`; unclear product data is `catalog`.\n\n"
			."Answer with ONLY a JSON object, no prose around it:\n"
			.'{"mutations": ['."\n"
			.'  {"op": "attach", "recommendationId": <int>, "ref": "CADV-...", "quote": "...", "note": "..."},'."\n"
			.'  {"op": "open", "stakeholder": "catalog|product-owner|developers|vendor|team", "rootCause": "slug", '
			.'"title": "...", "body": "...", "customerQuestion": "...", "devBrief": "...", "tag": "prompt|tools|api|ui|catalog", '
			.'"severity": "low|medium|high", "fixComplexity": "config|catalog-content|prompt|tool|api|major", '
			.'"effect": 1-5, "effort": 1-5, "blocksPurchase": true|false, '
			.'"evidence": [{"ref": "CADV-...", "quote": "...", "note": "..."}]},'."\n"
			.'  {"op": "rescore", "recommendationId": <int>, "effect": 1-5, "effort": 1-5}'."\n"
			.']}'."\n\n"
			."Only cite conversation references from THIS batch (CADV-... or AGNT-...). An empty mutations array is a valid answer.";

	}

	/**
	 * @param object[] $batch
	 * @return string
	 */
	protected static function buildUserPrompt(array $batch) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `stakeholder`, `status`, `root_cause`, `title`
			FROM `#__configbox_chat_recommendations` ORDER BY `stakeholder`, `id`");
		$backlog = (array) $db->loadObjectList();

		$lines = array('CURRENT BACKLOG ('.count($backlog).' recommendations):');

		if (!count($backlog)) {
			$lines[] = '(empty - every recommendation you open is new)';
		}

		foreach ($backlog as $rec) {
			$lines[] = '#'.$rec->id.' ['.$rec->stakeholder.'] ['.$rec->status.']'
				.($rec->root_cause !== null ? ' cause:'.$rec->root_cause : '').' '.$rec->title;
		}

		$lines[] = '';
		$lines[] = 'NEWLY ANALYSED CONVERSATIONS:';

		$ids = array();
		foreach ($batch as $conversation) {
			$ids[] = (int) $conversation->id;
		}

		// The same notable events the snapshot corpus used: refusals, wishes, errors, dropped
		// confirmations - the demand and defect signals.
		$db->setPreparedQuery("
		SELECT `conversation_id`, `event_type`, `category`, `detail`, `outcome`
		FROM `#__configbox_chat_events`
		WHERE `conversation_id` IN (?)
			AND (`event_type` IN ('unfulfilled', 'wish', 'error', 'dropped_confirmation', 'agent_feedback', 'agent_report', 'agent_failure', 'agent_repeat', 'agent_finding')
				OR (`event_type` = 'set_selection' AND `accepted` = '0'))
		ORDER BY `id`", array($ids));

		$eventsByConversation = array();
		foreach ((array) $db->loadObjectList() as $event) {
			$eventsByConversation[(int) $event->conversation_id][] = trim($event->event_type
				.($event->category ? ' ['.$event->category.']' : '').': '.(string) $event->detail
				.($event->outcome ? ' - '.$event->outcome : ''));
		}

		foreach ($batch as $conversation) {

			$lines[] = '';
			$lines[] = '--- '.$conversation->reference.' ---';

			if ((string) $conversation->persona === ConfigboxAgentJournalHelper::PERSONA) {
				$lines[] = 'SOURCE: a session of a customer\'s own AI AGENT working the shop through its tools - not a visitor chatting. '
					.'"Turns" are tool calls; its quotes are the AGENT\'S OWN WORDS from its feedback and reports.';
			}
			$lines[] = 'Product: '.($conversation->product_title !== null ? $conversation->product_title : '#'.$conversation->product_id)
				.' | Turns: '.(int) $conversation->turn_count
				.' | Reached cart: '.($conversation->added_to_cart == '1' ? 'yes' : 'no')
				.' | Satisfaction: '.$conversation->satisfaction
				.($conversation->satisfaction_note !== null && $conversation->satisfaction_note !== '' ? ' ('.$conversation->satisfaction_note.')' : '');

			foreach ((isset($eventsByConversation[(int) $conversation->id]) ? $eventsByConversation[(int) $conversation->id] : array()) as $eventLine) {
				$lines[] = 'EVENT: '.$eventLine;
			}

			$lines[] = 'LESSONS REVIEW:';
			$lines[] = (string) $conversation->lessons_learned;

		}

		return implode("\n", $lines);

	}

}
