<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Turns an Insights report into per-stakeholder outreach: the findings that belong to one
 * audience, the person configured to receive them, and an email that asks them to act.
 *
 * The Insights report already writes each section FOR a specific reader
 * (ConfigboxChatInsightsHelper::SECTIONS and the prompt behind them). What it did not have was a
 * way OUT of the admin: a shop manager had to read all five sections and forward the relevant one
 * by hand, which meant in practice nobody outside the admin ever saw a finding. This helper is
 * that last step - one screen per audience, one configured contact, one email.
 *
 * The email is written by the analysis model rather than templated, because the job is to get a
 * busy colleague to act. A template can list findings; it cannot say why THIS product manager
 * should care about THESE three items this week. The findings themselves are passed verbatim, so
 * the model frames and prioritises but does not invent - and the composed text is shown for review
 * before anything is sent.
 *
 * @see ConfigboxChatInsightsHelper The analysis that produces the findings
 * @see docs/technical/com_configbox_chat_advisor.md
 */
class ConfigboxChatOutreachHelper {

	/**
	 * The stakeholder registry: who gets recommendations, and from which report section.
	 *
	 * Keyed by stakeholder; `section` is the ConfigboxChatInsightsHelper section it reads. The
	 * mapping is 1:1 today - the sections were written per audience in the first place - but the
	 * indirection is what lets a stakeholder later draw on more than one section without changing
	 * every call site.
	 *
	 * `settingSuffix` names the two config columns (ai_contact_<suffix>_name / _email).
	 */
	const STAKEHOLDERS = array(
		'catalog' => array(
			'section'       => 'product-explanation',
			'settingSuffix' => 'catalog',
		),
		'product-owner' => array(
			'section'       => 'unfulfilled',
			'settingSuffix' => 'product_owner',
		),
		'developers' => array(
			'section'       => 'bug',
			'settingSuffix' => 'developers',
		),
		'vendor' => array(
			'section'       => 'proposal',
			'settingSuffix' => 'vendor',
		),
		'team' => array(
			'section'       => 'frustration',
			'settingSuffix' => 'team',
		),
	);

	/**
	 * The stakeholders with their translated labels, in display order.
	 *
	 * Wording is deliberately the same as the Insights sections' own headings - the two screens
	 * show the same findings, and a reader who learned "Product explanation gaps" there must not
	 * have to map it onto a different name here.
	 *
	 * @return array<string, array{key: string, section: string, title: string, audience: string, intro: string, settingSuffix: string}>
	 */
	public static function getStakeholders() {

		$labels = array(
			'catalog' => array(
				KText::_('Catalog & marketing'),
				KText::_('Product explanation gaps'),
				KText::_('What visitors asked about the products and the catalog could not answer. These close by writing content.'),
			),
			'product-owner' => array(
				KText::_('Product owner'),
				KText::_('Requests we could not fulfil'),
				KText::_('Legitimate, product-related things visitors asked for and did not get. Recurring ones are measured demand.'),
			),
			'developers' => array(
				KText::_('Developers'),
				KText::_('Likely bugs'),
				KText::_('Behaviour that looks broken rather than missing. Each finding carries a ready-made brief.'),
			),
			'vendor' => array(
				KText::_('Software vendor'),
				KText::_('Feature proposals'),
				KText::_('Capabilities the assistant lacked that would have served these visitors better.'),
			),
			'team' => array(
				KText::_('The whole team'),
				KText::_('Frustrated visitors'),
				KText::_('Conversations where a visitor was clearly unhappy, one finding per distinct cause.'),
			),
		);

		$out = array();

		foreach (self::STAKEHOLDERS as $key => $definition) {
			$out[$key] = array(
				'key'           => $key,
				'section'       => $definition['section'],
				'settingSuffix' => $definition['settingSuffix'],
				'title'         => $labels[$key][0],
				'audience'      => $labels[$key][1],
				'intro'         => $labels[$key][2],
			);
		}

		return $out;

	}

	/**
	 * @param string $key
	 * @return bool Whether $key names a stakeholder
	 */
	public static function isStakeholder($key) {
		return isset(self::STAKEHOLDERS[(string) $key]);
	}

	/**
	 * The AI settings row - the contacts live beside the rest of the feature's settings.
	 *
	 * Through ConfigboxChatAdvisorHelper::getConfigRow() rather than reading the table again: one
	 * reader for both, so they can never disagree about where the AI settings live. That method is
	 * itself a projection of CbSettings, which reads `storeExternally` tables now - it did not when
	 * this comment first said "deliberately NOT CbSettings", and the exception no longer applies.
	 *
	 * That last claim is PINNED, not merely asserted: tests/specs/api/agent-storefront-settings.spec.ts
	 * flips settings that live in such a table and requires the surface to change. If CbSettings ever
	 * stops reading them, those reads fall back to their defaults, the switches stop biting, and that
	 * spec fails - which is what the previous version of this comment lacked, and why it was able to
	 * go quietly wrong.
	 *
	 * @return object
	 */
	protected static function getSettingsRecord() {
		return ConfigboxChatAdvisorHelper::getConfigRow();
	}

	/**
	 * The configured contact for one stakeholder.
	 *
	 * `complete` is what the UI gates the send button on: a name alone cannot be written to, and an
	 * address alone still sends (the name is cosmetic), so only the address is actually required.
	 *
	 * @param string $stakeholderKey
	 * @return array{name: string, email: string, complete: bool}
	 */
	public static function getContact($stakeholderKey) {

		if (!self::isStakeholder($stakeholderKey)) {
			throw new Exception('Unknown stakeholder "'.$stakeholderKey.'".');
		}

		// Since 3.8.290 the people of an audience are user accounts (ConfigboxRecommendationWorkflow);
		// the software vendor has none - it is the Insights Hub relay.
		$names = array();
		$emails = array();

		foreach (ConfigboxRecommendationWorkflow::getRecipientIds($stakeholderKey) as $userId) {
			$account = ConfigboxBackOfficeAccounts::getAccount($userId);
			if ($account && !$account->blocked && $account->email !== '') {
				$names[] = ($account->name !== '') ? $account->name : $account->email;
				$emails[] = $account->email;
			}
		}

		return array(
			'name'     => implode(', ', $names),
			'email'    => implode(', ', $emails),
			'emails'   => $emails,
			'complete' => (count($emails) > 0),
		);

	}

	/** The statuses that mean "there is something for this stakeholder to act on". */
	const ACTIVE_STATUSES = ConfigboxRecommendationWorkflow::ACTIVE_STATUSES;

	/**
	 * One stakeholder's recommendations from the backlog, active ones ranked by payoff.
	 *
	 * @param string $stakeholderKey
	 * @param bool $activeOnly true for open/in progress/ready for review; false for the completed and dismissed
	 * @return object[] Each with its evidence rows attached as ->evidence
	 */
	public static function getRecommendations($stakeholderKey, $activeOnly = true, $source = 'both') {

		if (!self::isStakeholder($stakeholderKey)) {
			throw new Exception('Unknown stakeholder "'.$stakeholderKey.'".');
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		SELECT *
		FROM `#__configbox_chat_recommendations`
		WHERE `stakeholder` = :stakeholder
			AND `status` ".($activeOnly ? 'IN' : 'NOT IN')." (:statuses)
			AND ".ConfigboxAgentJournalHelper::getRecommendationCondition($source)."
		ORDER BY `ratio` DESC, `effect` DESC, `id` ASC", array(
			'stakeholder' => $stakeholderKey,
			'statuses' => self::ACTIVE_STATUSES,
		));

		$recommendations = (array) $db->loadObjectList();

		if (!count($recommendations)) {
			return array();
		}

		$ids = array();
		foreach ($recommendations as $recommendation) {
			$recommendation->evidence = array();
			$ids[(int) $recommendation->id] = $recommendation;
		}

		$db->setPreparedQuery("
		SELECT * FROM `#__configbox_chat_recommendation_evidence`
		WHERE `recommendation_id` IN (?) ORDER BY `created_at` ASC, `id` ASC", array(array_keys($ids)));

		foreach ((array) $db->loadObjectList() as $evidence) {
			$ids[(int) $evidence->recommendation_id]->evidence[] = $evidence;
		}

		return $recommendations;

	}

	/**
	 * Sets one recommendation's status, from the admin screen or an agent.
	 *
	 * The reconciler is the only writer allowed to set `regressed`; humans and agents move between
	 * open, done and dismissed (and back to open to reopen).
	 *
	 * @param int $recommendationId
	 * @param string $status open|done|dismissed
	 * @param string $note
	 * @param string $source admin|agent
	 * @return object The updated row
	 * @throws Exception on an unknown recommendation or a status outside the allowed set
	 */
	public static function setStatus($recommendationId, $status, $note = '', $source = 'admin') {

		// The words of before: done is completed now (3.8.290).
		if ($status === 'done') {
			$status = ConfigboxRecommendationWorkflow::STATUS_COMPLETED;
		}

		return ConfigboxRecommendationWorkflow::setStatus($recommendationId, $status, $note, $source);

	}

	/**
	 * Assigns a recommendation to a team member (or clears the assignment with user id 0).
	 *
	 * The display name is denormalized onto the row on purpose: platform accounts get deleted,
	 * and "who owned this" should survive that the way evidence quotes survive conversation
	 * pruning. Assignment is workflow, not access control - anyone who can see the backlog can
	 * assign, exactly like a shared kanban board.
	 *
	 * @param int $recommendationId
	 * @param int $userId Platform user id; 0 clears the assignment
	 * @return object The updated row
	 * @throws Exception on an unknown recommendation
	 */
	public static function assign($recommendationId, $userId) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => (int) $recommendationId));

		if (!$db->loadResult()) {
			throw new Exception('Recommendation #'.(int) $recommendationId.' does not exist.');
		}

		$userName = '';

		if ((int) $userId !== 0) {
			$userName = trim((string) KenedoPlatform::p()->getUserFullName((int) $userId));
			if ($userName === '') {
				$userName = '#'.(int) $userId;
			}
		}

		$db->setPreparedQuery("
		UPDATE `#__configbox_chat_recommendations` SET
			`assigned_to_id` = :userId,
			`assigned_to_name` = :userName,
			`updated_at` = NOW()
		WHERE `id` = :id", array(
			'userId' => ((int) $userId !== 0) ? (int) $userId : null,
			'userName' => $userName,
			'id' => (int) $recommendationId,
		));
		$db->query();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => (int) $recommendationId));

		return $db->loadObject();

	}

	/**
	 * Appends a note to a recommendation's thread, stamped with the current platform user.
	 *
	 * The thread is where the team's discussion of an item lives ("waiting on the factory",
	 * "duplicate of the spec-sheet work") - on the record, next to the evidence, instead of in a
	 * chat channel where the context dies. The status_note stays what it always was: the reason
	 * attached to a status CHANGE.
	 *
	 * @param int $recommendationId
	 * @param string $note
	 * @return object The stored note row
	 * @throws Exception on an unknown recommendation or an empty note
	 */
	public static function addNote($recommendationId, $note) {

		$note = trim((string) $note);

		if ($note === '') {
			throw new Exception('The note is empty.');
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => (int) $recommendationId));

		if (!$db->loadResult()) {
			throw new Exception('Recommendation #'.(int) $recommendationId.' does not exist.');
		}

		$userId = (int) KenedoPlatform::p()->getUserId();
		$userName = trim((string) KenedoPlatform::p()->getUserFullName($userId));

		$db->setPreparedQuery("
		INSERT INTO `#__configbox_chat_recommendation_notes`
		(`recommendation_id`, `user_id`, `user_name`, `note`, `created_at`)
		VALUES (:recommendationId, :userId, :userName, :note, NOW())", array(
			'recommendationId' => (int) $recommendationId,
			'userId' => $userId,
			'userName' => ($userName !== '') ? $userName : '#'.$userId,
			'note' => $note,
		));
		$db->query();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_notes` WHERE `id` = :id", array('id' => (int) $db->insertid()));

		return $db->loadObject();

	}

	/**
	 * The note threads for a set of recommendations, oldest first, keyed by recommendation id.
	 *
	 * @param int[] $recommendationIds
	 * @return array<int, object[]>
	 */
	public static function getNotes(array $recommendationIds) {

		$recommendationIds = array_values(array_filter(array_map('intval', $recommendationIds)));

		if (!count($recommendationIds)) {
			return array();
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		SELECT * FROM `#__configbox_chat_recommendation_notes`
		WHERE `recommendation_id` IN (?) ORDER BY `created_at` ASC, `id` ASC", array($recommendationIds));

		$out = array();

		foreach ((array) $db->loadObjectList() as $note) {
			$out[(int) $note->recommendation_id][] = $note;
		}

		return $out;

	}

	/**
	 * The team members a recommendation can be assigned to.
	 *
	 * The backlog's audience is whoever may view the journal (Super Users on Joomla,
	 * administrators on WordPress - @see ConfigboxChatAdvisorHelper::currentUserMayViewJournal()),
	 * so the assignable set is the same circle. On Joomla that is enumerable: active accounts,
	 * filtered by the same super-user check the gate uses. On other platforms there is no cheap
	 * portable enumeration, so the list degrades to the current user - "take it yourself" still
	 * works everywhere.
	 *
	 * @return array<array{id: int, name: string}>
	 */
	public static function getAssignableUsers() {

		$platform = KenedoPlatform::getName();
		$db = KenedoPlatform::getDb();

		if ($platform == 'joomla') {

			// Candidate pool first (one query), the authorisation check per id after - the check
			// walks Joomla's group rules, which SQL alone cannot answer faithfully.
			//
			// The pool is the members of the groups that hold `core.admin`, NOT "the first 200
			// accounts by name": a shop has thousands of customer accounts, every one of them a
			// Joomla user, and a cap applied before the filter cut the administrators out of their
			// own list as soon as 200 customers sorted before them.
			$adminGroupIds = array();

			$db->setQuery("SELECT `id` FROM `#__usergroups`");

			foreach ((array) $db->loadResultList() as $groupId) {
				if (\Joomla\CMS\Access\Access::checkGroup((int) $groupId, 'core.admin')) {
					$adminGroupIds[] = (int) $groupId;
				}
			}

			if (!$adminGroupIds) {
				return array();
			}

			$db->setQuery("SELECT DISTINCT u.`id`, u.`name` FROM `#__users` AS u
				JOIN `#__user_usergroup_map` AS m ON m.`user_id` = u.`id`
				WHERE u.`block` = 0 AND m.`group_id` IN (".implode(',', $adminGroupIds).")
				ORDER BY u.`name` LIMIT 200");

			$users = array();

			foreach ((array) $db->loadObjectList() as $user) {
				if (KenedoPlatform::p()->platformUserIsSuperUser((int) $user->id)) {
					$users[] = array('id' => (int) $user->id, 'name' => (string) $user->name);
				}
			}

			return $users;

		}

		$userId = (int) KenedoPlatform::p()->getUserId();
		$userName = trim((string) KenedoPlatform::p()->getUserFullName($userId));

		return array(array('id' => $userId, 'name' => ($userName !== '') ? $userName : '#'.$userId));

	}

	/**
	 * Writes the outreach email for one stakeholder - subject and body, nothing sent.
	 *
	 * Reads the stakeholder's ACTIONABLE backlog (open and regressed - `sent` items were already
	 * mailed and are only re-raised once something changes about them). Everything the model may
	 * say comes from the recommendations and their evidence quotes; it decides the framing, the
	 * order and what to leave out.
	 *
	 * @param string $stakeholderKey
	 * @return array{subject: string, body: string, findingCount: int, recommendationIds: int[], truncated: bool}
	 * @throws Exception when unconfigured, when nothing is actionable, or on API failure
	 */
	public static function composeEmail($stakeholderKey) {

		$settings = ConfigboxChatAdvisorHelper::getSettings();

		if (!ConfigboxAiGateway::isUsable($settings['analysisModel'])) {
			throw new Exception('The model chosen for the journal analysis has no key for its provider, so no email can be written.');
		}

		$stakeholders = self::getStakeholders();

		if (!isset($stakeholders[$stakeholderKey])) {
			throw new Exception('Unknown stakeholder "'.$stakeholderKey.'".');
		}

		$stakeholder = $stakeholders[$stakeholderKey];

		$findings = array_values(array_filter(self::getRecommendations($stakeholderKey), function ($recommendation) {
			return $recommendation->status === ConfigboxRecommendationWorkflow::STATUS_OPEN;
		}));

		if (!count($findings)) {
			throw new Exception('Nothing is waiting for '.$stakeholder['title'].' right now, so there is nothing to write about.');
		}

		$contact = self::getContact($stakeholderKey);
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$shopName = ($shopData && $shopData->shopname !== null) ? (string) $shopData->shopname : '';

		// The recommendations as the model sees them: the same fields the card shows, plus the
		// evidence quotes - the email can never contain a claim the reader cannot verify on the
		// Recommendations screen.
		$lines = array();
		$recommendationIds = array();

		foreach ($findings as $index => $finding) {

			$recommendationIds[] = (int) $finding->id;

			$lines[] = ($index + 1).'. '.$finding->title
				.(!empty($finding->reopened_at) ? ' (CAME BACK - was completed, visitors hit it again)' : '');
			$lines[] = '   '.$finding->body;
			$lines[] = '   effect '.(int) $finding->effect.'/5, effort '.(int) $finding->effort.'/5'
				.($finding->occurrences > 1 ? ', seen in '.(int) $finding->occurrences.' conversations' : '')
				.($finding->blocks_purchase == '1' ? ', BLOCKS A PURCHASE' : '')
				.($finding->severity !== null ? ', severity '.$finding->severity : '');

			foreach ($finding->evidence as $evidence) {
				if ($evidence->quote !== null && $evidence->quote !== '') {
					$lines[] = '   a visitor actually asked: "'.$evidence->quote.'"';
				}
			}

			$lines[] = '';

		}

		$system = 'You write one short internal email on behalf of a web shop\'s team, asking a colleague to act on '
			.'findings produced by the shop\'s AI product assistant. The assistant talks to real visitors while they '
			."configure products; these findings are what it learned.\n\n"
			.'The recipient is: '.$stakeholder['title'].' - '.$stakeholder['intro']."\n\n"
			."Your job is to get a busy person to DO something this week. That means:\n"
			."- Open with the concrete stake for THIS reader, not a summary of the system that produced the data.\n"
			."- Name the one or two items worth doing first and say why those. Do not restate every finding - the "
			."full list is linked; an email that repeats it gets skimmed and closed.\n"
			."- Use the visitor quotes where you have them. A real customer sentence persuades where a metric does not.\n"
			."- Be specific about what acting looks like for this reader (write a paragraph of product copy, file a "
			."ticket, put it on the roadmap).\n"
			."- No hype, no guilt, no deadline you were not given. Warm, direct, collegial - a colleague asking a "
			."colleague, not marketing copy.\n"
			."- 150-200 words of body. Plain text, no markdown, no bullet characters other than '-'.\n"
			// A composed "[Your name]" is worse than no sign-off: it is the one thing a hurried
			// sender ships verbatim, and it arrives looking like an unfinished template.
			."- End after the last point, or with a short thanks. Do NOT write a signature block and "
			."never emit a placeholder like '[Your name]' - a real person signs this in their mail client.\n\n"
			.'IMPORTANT: every factual claim must come from the findings given to you. Do not invent numbers, '
			."customers, deadlines or consequences. If a finding is thin, say less about it.\n\n"
			."Write for a NON-TECHNICAL reader unless the recipient is Developers or Software vendor.\n\n"
			."Answer in exactly this shape, nothing else:\n"
			."SUBJECT: <one line, concrete, no more than 70 characters>\n"
			."\n"
			."<the body>";

		$user = 'Shop: '.($shopName !== '' ? $shopName : 'this shop')."\n"
			.'Recipient: '.($contact['name'] !== '' ? $contact['name'] : $stakeholder['title'])."\n"
			.'Findings ('.count($findings)." in total, best value first):\n\n"
			.implode("\n", $lines);

		$payload = array(
			'model' => $settings['analysisModel'],
			// Same reasoning as the other two analysis calls: max_tokens caps THINKING PLUS TEXT on
			// the Claude 5 family, and a 200-word email behind a long hidden reasoning pass needs
			// far more headroom than its visible length suggests.
			'max_tokens' => 2000,
			'system' => array(array('type' => 'text', 'text' => $system)),
			'messages' => array(array('role' => 'user', 'content' => $user)),
		);

		$response = ConfigboxAiGateway::send($payload, 300);

		$text = '';

		foreach ((isset($response['content']) && is_array($response['content']) ? $response['content'] : array()) as $block) {
			if (isset($block['type']) && $block['type'] === 'text') {
				$text .= $block['text'];
			}
		}

		$text = trim($text);

		if ($text === '') {
			throw new Exception('The model returned no text for this email.');
		}

		$truncated = (isset($response['stop_reason']) && $response['stop_reason'] === 'max_tokens');

		// The subject leads the answer and is stored apart, exactly like the satisfaction verdict
		// in the lessons analysis - one shape, one parser, one failure mode.
		$subject = KText::sprintf('%s: what the AI assistant learned from your visitors', $stakeholder['audience']);

		if (preg_match('/^\s*SUBJECT:\s*(.+)$/mi', $text, $match)) {
			$candidate = trim($match[1]);
			if ($candidate !== '') {
				$subject = $candidate;
			}
			$text = trim(str_replace($match[0], '', $text));
		}

		return array(
			'subject'           => $subject,
			'body'              => $text,
			'findingCount'      => count($findings),
			'recommendationIds' => $recommendationIds,
			'truncated'         => $truncated,
		);

	}

	/**
	 * Sends a composed email to the stakeholder's configured contact.
	 *
	 * Takes the subject and body as given rather than composing again: what the sender approved on
	 * screen is what goes out, including any edit they made to it. Re-composing here would send
	 * text nobody reviewed.
	 *
	 * Sending is RECORDED: an outreach row keeps the recipient, the exact text and the
	 * recommendations covered, and each covered open/regressed recommendation flips to `sent` -
	 * "what did we tell whom, and when" is a query, not a log grep.
	 *
	 * @param string $stakeholderKey
	 * @param string $subject
	 * @param string $body Plain text
	 * @param int[] $recommendationIds The recommendations this email covers
	 * @return bool
	 * @throws Exception when the contact is unset, the text is empty, or the platform refuses
	 */
	public static function sendToContact($stakeholderKey, $subject, $body, array $recommendationIds = array()) {

		$stakeholders = self::getStakeholders();

		if (!isset($stakeholders[$stakeholderKey])) {
			throw new Exception('Unknown stakeholder "'.$stakeholderKey.'".');
		}

		$contact = self::getContact($stakeholderKey);

		if (!$contact['complete']) {
			throw new Exception('No contact email is configured for '.$stakeholders[$stakeholderKey]['title'].'.');
		}

		$subject = trim((string) $subject);
		$body = trim((string) $body);

		if ($subject === '' || $body === '') {
			throw new Exception('The email needs a subject and a body.');
		}

		// Same sender resolution the registration and invoice mails use: the store's own sales
		// address when it has one, the platform mailer otherwise.
		$shopData = ConfigboxStoreHelper::getStoreRecord();

		$fromEmail = ($shopData && !empty($shopData->shopemailsales)) ? $shopData->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
		$fromName = ($shopData && !empty($shopData->shopname)) ? $shopData->shopname : KenedoPlatform::p()->getMailerFromName();

		if (empty($fromEmail)) {
			throw new Exception('This site has no sender address configured, so no email can be sent.');
		}

		$sent = false;
		foreach ($contact['emails'] as $address) {
			$sent = KenedoPlatform::p()->sendEmail($fromEmail, $fromName, $address, $subject, $body, false) || $sent;
		}

		if (!$sent) {
			// The platform logs the mailer's own error; this is the part the admin can act on.
			throw new Exception('The site\'s mailer refused to send. Check the mail settings and the log.');
		}

		// The audit trail: what went out, to whom, covering which recommendations.
		$db = KenedoPlatform::getDb();

		$outreach = new stdClass();
		$outreach->stakeholder = $stakeholderKey;
		$outreach->sent_to = $contact['email'];
		$outreach->sent_to_name = $contact['name'];
		$outreach->subject = substr($subject, 0, 255);
		$outreach->body = $body;
		$outreach->sent_at = KenedoTimeHelper::nowUtc();

		$db->insertObject('#__configbox_chat_outreach', $outreach, 'id');

		$recommendationIds = array_values(array_filter(array_map('intval', $recommendationIds)));

		foreach ($recommendationIds as $recommendationId) {
			$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_chat_outreach_recommendations`
				(`outreach_id`, `recommendation_id`) VALUES (:outreachId, :recommendationId)",
				array('outreachId' => (int) $outreach->id, 'recommendationId' => $recommendationId));
			$db->query();
		}

		// The covered items keep their status (3.8.290: being e-mailed is no step of the workflow);
		// their history says they were.
		foreach ($recommendationIds as $recommendationId) {
			ConfigboxRecommendationWorkflow::addHistory($recommendationId, 'emailed', null, $contact['email'], '');
		}

		KLog::log('Chat recommendations for "'.$stakeholderKey.'" emailed to '.$contact['email']
			.' (outreach #'.(int) $outreach->id.', '.count($recommendationIds).' recommendation(s)).', 'info');

		return true;

	}

}
