<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Models;

use ConfigboxAgentJournalHelper;
use ConfigboxChatAdvisorHelper;
use ConfigboxChatOutcomeHelper;
use ConfigboxChatReviewAttemptsHelper;
use ConfigboxPeriodPickerHelper;
use ConfigboxRecordChatConversation;
use ConfigboxWriteChatConversation;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;
use stdClass;

use function array_diff_key;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_slice;
use function array_sum;
use function array_values;
use function count;
use function implode;
use function is_array;
use function json_decode;
use function max;
use function mb_strtolower;
use function min;
use function round;
use function time;
use function trim;
use function uasort;

/**
 * The chat advisor's diagnostic journal: one record per conversation.
 *
 * WRITTEN BY THE ADVISOR, READ BY HUMANS AND AGENTS. ConfigboxChatAdvisorHelper creates and
 * updates these rows around every turn (see persistTurn()); the admin journal UI
 * (adminchatconversations) lists and renders them; the lessons-learned analysis annotates them;
 * and a future analysis agent reads them through the MCP server - which is why this model opts
 * into the type system. The `reference` (CADV-…) is the conversation's public id, made for other
 * logs to point at.
 *
 * The counters (turns, tokens, selections, refusals, wishes, errors) are AGGREGATES the advisor
 * maintains on write - they exist so the journal LIST can show what needs attention without
 * touching the turns table.
 *
 * @method ConfigboxRecordChatConversation|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordChatConversation[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteChatConversation getDataFromRequest()
 */
#[LegacyName('ConfigboxModelChatConversations')]
class ChatConversationsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'chatconversations';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'chat-conversation';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_chat_conversations';
    }

    /**
     * @return string Name of the table's primary key
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'positionForm' => 100,
        ];

        $propDefs['reference'] = [
            'name' => 'reference',
            'label' => KText::_('Reference'),
            'type' => 'string',
            'required' => 1,
            'tooltip' => KText::_('The conversation\'s public id (CADV-…). Other logs point at conversations with it.'),
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminchatconversations',
            'positionForm' => 200,
            'apiTitle' => 'Reference',
            'apiDescription' => 'Public identifier for the conversation, in the form `CADV-…`. Made for other logs to point at.',
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('Product'),
            'type' => 'join',
            'modelClass' => 'ConfigboxModelProducts',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'addForeignKey' => false,
            'positionList' => 30,
            'positionForm' => 300,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product being configured while the conversation ran.',
        ];

        $propDefs['cart_position_id'] = [
            'name' => 'cart_position_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('Cart Position'),
            'type' => 'number',
            'positionForm' => 310,
            'apiTitle' => 'Configuration',
            'apiDescription' => 'The cart position the conversation was advising on.',
        ];

        $propDefs['user_id'] = [
            'name' => 'user_id', 'dataType' => 'int unsigned', 'nullable' => true,
            'label' => KText::_('User'),
            'type' => 'number',
            'positionForm' => 320,
            'apiTitle' => 'Customer',
            'apiDescription' => 'The logged-in customer, when there was one.',
        ];

        $propDefs['page_url'] = [
            'name' => 'page_url', 'dataType' => 'varchar(1024)',
            'label' => KText::_('Page URL'),
            'type' => 'string',
            'positionForm' => 330,
            'apiTitle' => 'Page',
            'apiDescription' => 'URL the conversation took place on.',
        ];

        $propDefs['persona'] = [
            'name' => 'persona', 'dataType' => 'varchar(20)',
            'label' => KText::_('Persona'),
            'type' => 'string',
            'positionForm' => 340,
            'apiTitle' => 'Persona',
            'apiDescription' => 'Which advisor persona answered.',
        ];

        $propDefs['model'] = [
            'name' => 'model', 'dataType' => 'varchar(64)',
            'label' => KText::_('Model'),
            'type' => 'string',
            'positionForm' => 350,
            'apiTitle' => 'Model',
            'apiDescription' => 'Language model that generated the replies.',
        ];

        $propDefs['turn_count'] = [
            'name' => 'turn_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Turns'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 40,
            'positionForm' => 400,
            'apiTitle' => 'Turns',
            'apiDescription' => 'Number of exchanges in the conversation.',
        ];

        $propDefs['tokens_in'] = [
            'name' => 'tokens_in', 'dataType' => 'int unsigned',
            'label' => KText::_('Tokens In'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 410,
            'apiTitle' => 'Input tokens',
            'apiDescription' => 'Tokens sent to the model across the conversation.',
        ];

        $propDefs['tokens_out'] = [
            'name' => 'tokens_out', 'dataType' => 'int unsigned',
            'label' => KText::_('Tokens Out'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 420,
            'apiTitle' => 'Output tokens',
            'apiDescription' => 'Tokens returned by the model across the conversation.',
        ];

        $propDefs['selection_count'] = [
            'name' => 'selection_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Selections'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 50,
            'positionForm' => 430,
            'apiTitle' => 'Selections made',
            'apiDescription' => 'Configuration changes the advisor made on the customer\'s behalf.',
        ];

        $propDefs['refusal_count'] = [
            'name' => 'refusal_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Refusals'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 60,
            'positionForm' => 440,
            'tooltip' => KText::_('Selection attempts the API refused (unknown answer, rule-disabled answer, validation).'),
            'apiTitle' => 'Refusals',
            'apiDescription' => 'Times the advisor declined to do something it was asked.',
        ];

        $propDefs['stuck_count'] = [
            'name' => 'stuck_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Did not stick'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 62,
            'positionForm' => 442,
            'tooltip' => KText::_('Changes the engine accepted that the read-back afterwards did not find - the assistant was one sentence away from reporting a change that had not happened.'),
            'apiTitle' => 'Changes that did not stick',
            'apiDescription' => 'Selections the engine accepted but that were not in place when the tool read the configuration back.',
        ];

        $propDefs['unacted_cue_count'] = [
            'name' => 'unacted_cue_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Ignored a cue'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 64,
            'positionForm' => 444,
            'tooltip' => KText::_('Turns where the server had already resolved what to act on - which line the visitor named, which one they tapped, which removal was pending - and the assistant called no tool at all. Recorded from version 3.8.15 onward; older conversations show 0 because nothing recorded it.'),
            'apiTitle' => 'Ignored cues',
            'apiDescription' => 'Turns where the server resolved what to act on and the advisor did nothing with it.',
        ];

        $propDefs['finding_count'] = [
            'name' => 'finding_count', 'dataType' => 'int unsigned',
            'label' => KText::_('AGENTJOURNAL_FINDINGS', 'Check findings'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 66,
            'positionForm' => 446,
            'tooltip' => KText::_('AGENTJOURNAL_FINDINGS_TOOLTIP', 'What the store\'s own checks noticed in a session of an AI agent: answers that do not add up, answers that lack what they promise, signs the agent was lost. Recorded for agent sessions only.'),
            'apiTitle' => 'Check findings',
            'apiDescription' => 'How many things the store\'s own checks noticed in an AI agent\'s session (answers that do not add up, missing fields, signs of being lost). Zero for conversations with visitors.',
        ];

        $propDefs['wish_count'] = [
            'name' => 'wish_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Wishes'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 70,
            'positionForm' => 450,
            'tooltip' => KText::_('Capability wishes the assistant reported (missing API/tool features).'),
            'apiTitle' => 'Wishes recorded',
            'apiDescription' => 'Customer requests captured that the product could not satisfy.',
        ];

        $propDefs['unfulfilled_count'] = [
            'name' => 'unfulfilled_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Unfulfilled'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 75,
            'positionForm' => 455,
            'tooltip' => KText::_('Visitor requests within the advisor\'s role it could not fulfil.'),
            'apiTitle' => 'Unfulfilled requests',
            'apiDescription' => 'Requests the advisor could not act on.',
        ];

        $propDefs['error_count'] = [
            'name' => 'error_count', 'dataType' => 'int unsigned',
            'label' => KText::_('Errors'),
            'type' => 'number',
            'default' => 0,
            'positionList' => 80,
            'positionForm' => 460,
            'apiTitle' => 'Errors',
            'apiDescription' => 'Failures raised while answering.',
        ];

        $propDefs['in_cart_at'] = [
            'name' => 'in_cart_at', 'dataType' => 'datetime', 'nullable' => true,
            'label' => KText::_('CHAT_STAGE_CART', 'In the cart'),
            'type' => 'datetime',
            'positionForm' => 475,
            'apiTitle' => 'In the cart since',
            'apiDescription' => 'When the configuration the conversation is about entered the cart, whoever pressed the button (UTC). `added_to_cart` says that the assistant did it.',
        ];

        $propDefs['added_to_cart'] = [
            'name' => 'added_to_cart',
            'label' => KText::_('In Cart'),
            'type' => 'boolean',
            'default' => '0',
            'positionList' => 90,
            'positionForm' => 470,
            'apiTitle' => 'Reached the cart',
            'apiDescription' => 'Whether the configuration was added to the cart during or after the conversation.',
        ];

        $propDefs['lessons_learned'] = [
            'name' => 'lessons_learned', 'dataType' => 'mediumtext', 'nullable' => true,
            'label' => KText::_('Lessons Learned'),
            'type' => 'string',
            'rows' => 12,
            'positionForm' => 500,
            'tooltip' => KText::_('AI-written analysis of the conversation: what went well, what went wrong, capability wishes in context. Collected for periodic review by an analysis agent.'),
            'apiTitle' => 'Analysis',
            'apiDescription' => 'Review written by the analysis pass over this conversation.',
        ];

        $propDefs['lessons_structured'] = [
            'name' => 'lessons_structured', 'dataType' => 'mediumtext', 'nullable' => true,
            'label' => KText::_('Lessons Learned by Category'),
            'type' => 'string',
            'rows' => 8,
            'tooltip' => KText::_('The review as data: a short summary and the findings, filed under the team that can act on each.'),
            'positionForm' => 505,
            'apiTitle' => 'Lessons learned, structured',
            'apiDescription' => 'The review as a JSON document: `{"version": 1, "summary": "…", "findings": {"<category>": [{"headline": "…", "detail": "…", "quote": "…"}]}}`. The categories are the recommendation stakeholders (`catalog`, `product-owner`, `developers`, `vendor`, `team`); a category without findings is absent, `quote` is the visitor\'s own words and absent when there are none. Null on conversations analysed before 3.8.51, which carry the prose in `lessons_learned` only.',
        ];

        $propDefs['satisfaction'] = [
            'name' => 'satisfaction', 'dataType' => 'varchar(20)', 'nullable' => true,
            'label' => KText::_('Satisfaction'),
            'type' => 'string',
            'positionList' => 95,
            'positionForm' => 502,
            'tooltip' => KText::_('Inferred from the visitor\'s tone alone: positive, negative, mixed, neutral - or no-indication when the wording carries no tonal signal, which is the honest answer for most task-shaped conversations.'),
            'apiTitle' => 'Satisfaction',
            'apiDescription' => 'Rating the customer left, when they left one.',
        ];

        $propDefs['satisfaction_note'] = [
            'name' => 'satisfaction_note', 'dataType' => 'varchar(500)', 'nullable' => true,
            'label' => KText::_('Satisfaction Evidence'),
            'type' => 'string',
            'positionForm' => 504,
            'apiTitle' => 'Satisfaction note',
            'apiDescription' => 'Free-text comment left with the rating.',
        ];

        $propDefs['lessons_learned_at'] = [
            'name' => 'lessons_learned_at', 'nullable' => true,
            'label' => KText::_('Analyzed At'),
            'type' => 'datetime',
            'positionForm' => 510,
            'apiTitle' => 'Analysed on',
            'apiDescription' => 'When the analysis pass last ran over this conversation.',
        ];

        $propDefs['review_attempts'] = [
            'name' => 'review_attempts', 'dataType' => 'int unsigned',
            'label' => KText::_('CHAT_REVIEW_ATTEMPTS', 'Failed review attempts'),
            'type' => 'number',
            'default' => 0,
            'positionForm' => 512,
            'apiTitle' => 'Failed review attempts',
            'apiDescription' => 'How often the review of this conversation failed since its last turn. After a few attempts the scheduled analysis no longer tries. Zero once a review is stored.',
        ];

        $propDefs['review_failed_at'] = [
            'name' => 'review_failed_at', 'nullable' => true,
            'label' => KText::_('CHAT_REVIEW_FAILED_AT', 'Last failed review'),
            'type' => 'datetime',
            'positionForm' => 514,
            'apiTitle' => 'Last failed review',
            'apiDescription' => 'When the review last failed (UTC). Empty when the last review succeeded or none was tried. A failure from before the last activity no longer counts.',
        ];

        $propDefs['review_error'] = [
            'name' => 'review_error', 'dataType' => 'varchar(20)', 'nullable' => true,
            'label' => KText::_('CHAT_REVIEW_ERROR', 'Reason of the failed review'),
            'type' => 'string',
            'positionForm' => 516,
            'apiTitle' => 'Reason of the failed review',
            'apiDescription' => 'cut-off (the answer reached its length limit without a review), empty (the answer held no review), provider (the AI provider refused this request or sent nothing usable) or outage (the provider was down or took no requests; not counted as an attempt).',
        ];

        $propDefs['review_error_detail'] = [
            'name' => 'review_error_detail', 'dataType' => 'varchar(255)', 'nullable' => true,
            'label' => KText::_('CHAT_REVIEW_ERROR_DETAIL', 'Detail of the failed review'),
            'type' => 'string',
            'positionForm' => 518,
            'apiTitle' => 'Detail of the failed review',
            'apiDescription' => 'The provider and its answer in short, for example "Anthropic, HTTP 400".',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'nullable' => true,
            'label' => KText::_('Started'),
            'type' => 'datetime',
            'positionList' => 100,
            'positionForm' => 520,
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'nullable' => true,
            'label' => KText::_('Last Activity'),
            'type' => 'datetime',
            'positionList' => 110,
            'positionForm' => 530,
        ];

        return $propDefs;

    }

    /**
     * The journal list, newest activity first, with the product title joined in.
     *
     * The admin journal's filters are SIGNAL filters ("has errors", "has wishes") - predicates over
     * the aggregate counters, which the property-driven filter machinery does not express. A small
     * hand-built query is the honest fit for a read-only observation view.
     *
     * Each row also says how far the conversation got (`stage`, ConfigboxChatOutcomeHelper::STAGE_*) and
     * whether it `left_refused` or `went_in_circles`.
     *
     * @param array<string, int|string|bool|null> $filters product_id (int), customer_id (int, whom an AI agent acted for), stage (int: got at least
     *   that far), any of getJournalSignals() (flags: any non-empty value), match ('any': one of the
     *   flags is enough; default: all of them), search (string), period (string, see
     *   resolveJournalPeriod())
     * @param int $limit
     * @param int $offset
     * @param bool $countOnly
     * @return object[]|int
     */
    public function getJournalList(array $filters, $limit = 50, $offset = 0, $countOnly = false)
    {

        $db = KenedoPlatform::getDb();

        list($wheres, $stringsJoin) = $this->buildJournalWheres($filters);

        if ($countOnly) {
            $db->setQuery('SELECT COUNT(*) FROM `#__cbx_chat_conversations` AS c '.$stringsJoin.' WHERE '.implode(' AND ', $wheres));
            return (int) $db->loadResult();
        }

        // The product title lives in the strings table (type 1 = product title); LEFT JOIN on the
        // current language so deleted products degrade to a blank title, not a lost row.
        $db->setQuery('
		SELECT c.*, s.`text` AS product_title,
			'.ConfigboxChatOutcomeHelper::getStageSql().' AS `stage`,
			('.$this->getJournalSignals()['left_refused'].') AS `left_refused`,
			('.$this->getJournalSignals()['with_circles'].') AS `went_in_circles`
		FROM `#__cbx_chat_conversations` AS c
		'.$stringsJoin.'
		WHERE '.implode(' AND ', $wheres).'
		ORDER BY c.`updated_at` DESC, c.`id` DESC
		LIMIT '.(int) $offset.', '.(int) $limit);

        return $db->loadObjectList();

    }

    /**
     * The ids of a filtered journal in the list's order - what "3 of 133" and the way to the next one come from.
     *
     * @param array<string, int|string|bool|null> $filters
     * @return int[]
     */
    public function getJournalIds(array $filters)
    {

        $db = KenedoPlatform::getDb();
        list($wheres, $stringsJoin) = $this->buildJournalWheres($filters);

        $db->setQuery('SELECT c.`id` FROM `#__cbx_chat_conversations` AS c '.$stringsJoin.'
			WHERE '.implode(' AND ', $wheres).' ORDER BY c.`updated_at` DESC, c.`id` DESC');

        return array_map('intval', (array) $db->loadResultList());
    }

    /**
     * How many conversations got how far. Each step includes the ones after it.
     *
     * @param array<string, int|string|bool|null> $filters
     * @return int[] ConfigboxChatOutcomeHelper::STAGE_* => conversations
     */
    public function getJournalFunnel(array $filters)
    {

        $db = KenedoPlatform::getDb();
        list($wheres, $stringsJoin) = $this->buildJournalWheres($filters);

        $db->setQuery('SELECT f.`stage`, COUNT(*) AS `number` FROM (
				SELECT '.ConfigboxChatOutcomeHelper::getStageSql().' AS `stage`
				FROM `#__cbx_chat_conversations` AS c '.$stringsJoin.'
				WHERE '.implode(' AND ', $wheres).'
			) AS f GROUP BY f.`stage`');

        $exact = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        foreach ((array) $db->loadObjectList() as $row) {
            $exact[(int) $row->stage] = (int) $row->number;
        }

        $funnel = [];
        foreach (array_keys($exact) as $stage) {
            $funnel[$stage] = array_sum(array_slice($exact, $stage - 1));
        }

        return $funnel;
    }

    /**
     * How many conversations of a filtered set each signal finds - the numbers next to the ticks. The signals ticked
     * already do not count in: with any of them being enough, a tick adds to the list.
     *
     * @param array<string, int|string|bool|null> $filters
     * @param string[] $signals keys of getJournalSignals()
     * @return int[] signal => conversations
     */
    public function getJournalSignalCounts(array $filters, array $signals)
    {

        $conditions = array_intersect_key($this->getJournalSignals(), array_flip($signals));

        if (!$conditions) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        list($wheres, $stringsJoin) = $this->buildJournalWheres(array_diff_key($filters, $this->getJournalSignals()));

        $sums = [];
        foreach ($conditions as $key => $condition) {
            $sums[] = 'COALESCE(SUM('.$condition.'), 0) AS `'.$key.'`';
        }

        $db->setQuery('SELECT '.implode(', ', $sums).' FROM `#__cbx_chat_conversations` AS c '.$stringsJoin.' WHERE '.implode(' AND ', $wheres));

        return array_map('intval', (array) $db->loadAssoc());
    }

    /**
     * The first message of conversations - what the lists call them by.
     *
     * @param int[] $conversationIds
     * @return string[] conversation id => message
     */
    public function getFirstMessages(array $conversationIds)
    {

        if (!$conversationIds) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery(
            '
			SELECT t.`conversation_id`, t.`visitor_message`
			FROM `#__cbx_chat_turns` AS t
			INNER JOIN (SELECT MIN(`id`) AS `id` FROM `#__cbx_chat_turns` WHERE `conversation_id` IN (:ids) GROUP BY `conversation_id`) AS f ON f.`id` = t.`id`',
            ['ids' => array_values(array_map('intval', $conversationIds))]
        );

        $messages = [];
        foreach ((array) $db->loadObjectList() as $row) {
            $messages[(int) $row->conversation_id] = trim((string) $row->visitor_message);
        }

        return $messages;
    }

    /**
     * What stands out about a conversation, as conditions over the conversations table (alias `c`): the flags the
     * journal can be filtered by.
     *
     * @return string[] key => SQL
     */
    public function getJournalSignals()
    {

        // Refused by the shop - not held back by the assistant itself, which asks first or thinks a paid extra is not needed
        $refused = "(re.`event_type` = 'set_selection' AND re.`accepted` = '0'
				AND COALESCE(re.`outcome`, '') NOT IN ('needs-confirmation', 'did-not-stick', 'not-the-size-named') AND COALESCE(re.`outcome`, '') NOT LIKE 'not-needed%')";

        return [
            'with_errors'       => 'c.`error_count` > 0',
            'with_wishes'       => 'c.`wish_count` > 0',
            'with_unfulfilled'  => 'c.`unfulfilled_count` > 0',
            'with_refusals'     => 'c.`refusal_count` > 0',
            'with_findings'     => 'c.`finding_count` > 0',
            'with_stuck'        => 'c.`stuck_count` > 0',
            'with_unacted_cues' => 'c.`unacted_cue_count` > 0',
            'with_selections'   => 'c.`selection_count` > 0',
            'in_cart'           => ConfigboxChatOutcomeHelper::getStageCondition(ConfigboxChatOutcomeHelper::STAGE_CART),
            // Never analysed, or analysed before the conversation carried on - both mean there is no current review.
            'unanalyzed'        => '(c.`lessons_learned_at` IS NULL OR c.`lessons_learned_at` < c.`updated_at`)',
            'review_given_up'   => ConfigboxChatReviewAttemptsHelper::getGivenUpCondition('c.'),
            'unhappy'           => "COALESCE(c.`satisfaction`, '') IN ('negative', 'mixed')",
            // The last thing that happened was a no, and nothing went into the cart
            'left_refused'      => '((c.`refusal_count` > 0 OR c.`unfulfilled_count` > 0) AND NOT '.ConfigboxChatOutcomeHelper::getStageCondition(ConfigboxChatOutcomeHelper::STAGE_CART).'
				AND EXISTS (SELECT 1 FROM `#__cbx_chat_events` AS re WHERE re.`turn_id` = (SELECT MAX(rt.`id`) FROM `#__cbx_chat_turns` AS rt WHERE rt.`conversation_id` = c.`id`)
					AND ('.$refused." OR (re.`event_type` = 'wish' AND re.`outcome` IS NOT NULL))))",
            // A change that did not hold, or the same question set three times and more
            'with_circles'      => "(c.`stuck_count` > 0 OR (c.`selection_count` > 2 AND EXISTS (SELECT 1 FROM `#__cbx_chat_events` AS ce
				WHERE ce.`conversation_id` = c.`id` AND ce.`event_type` = 'set_selection' GROUP BY ce.`question_id` HAVING COUNT(*) > 2)))",
            'has_recommendation' => 'EXISTS (SELECT 1 FROM `#__cbx_chat_recommendation_evidence` AS ee WHERE ee.`conversation_id` = c.`id`)',
            'configured_left'   => '(c.`selection_count` > 0 AND NOT '.ConfigboxChatOutcomeHelper::getStageCondition(ConfigboxChatOutcomeHelper::STAGE_CART).')',
        ];
    }

    /**
     * The journal's aggregate numbers over the SAME filtered set the list shows. The stat cards
     * used to be whole-journal regardless of filters - "31 conversations" over a one-row filtered
     * list read as if the filter had failed (found in the 2026-08-15 role-played team trial).
     *
     * @param array<string, int|string|bool|null> $filters Same shape as getJournalList()
     * @return stdClass conversations, turns, tokens_in/out, selections, refusals, wishes,
     *   unfulfilled, errors, carts, unanalyzed
     */
    public function getJournalStats(array $filters)
    {

        $db = KenedoPlatform::getDb();

        list($wheres, $stringsJoin) = $this->buildJournalWheres($filters);

        $db->setQuery('
		SELECT COUNT(*) AS conversations, COALESCE(SUM(c.`turn_count`),0) AS turns,
			COALESCE(SUM(c.`tokens_in`),0) AS tokens_in, COALESCE(SUM(c.`tokens_out`),0) AS tokens_out,
			COALESCE(SUM(c.`selection_count`),0) AS selections, COALESCE(SUM(c.`refusal_count`),0) AS refusals,
			COALESCE(SUM(c.`wish_count`),0) AS wishes, COALESCE(SUM(c.`unfulfilled_count`),0) AS unfulfilled,
			COALESCE(SUM(c.`stuck_count`),0) AS stuck, COALESCE(SUM(c.`unacted_cue_count`),0) AS unactedCues,
			COALESCE(SUM(c.`error_count`),0) AS errors,
			COALESCE(SUM('.ConfigboxChatOutcomeHelper::getStageCondition(ConfigboxChatOutcomeHelper::STAGE_CART).'),0) AS carts,
			COALESCE(SUM(c.`lessons_learned_at` IS NULL),0) AS unanalyzed
		FROM `#__cbx_chat_conversations` AS c
		'.$stringsJoin.'
		WHERE '.implode(' AND ', $wheres));

        /** @var stdClass $stats A statement of sums always gives one row */
        $stats = $db->loadObject();

        return $stats;

    }

    /**
     * How the ASSISTANT is doing, per period - the scorecard the Insights screen was missing.
     *
     * That screen digests the recommendation backlog: what the conversations say the TEAM should
     * act on. Nothing said how the assistant itself is performing, so a regression in its behaviour
     * had no number anywhere and was only ever noticed by someone reading a conversation.
     *
     * Rates, not totals: totals only say how busy the shop was. Every one of these is a share of
     * the conversations in the period, so two periods are comparable however much traffic each saw.
     *
     * @param int $days How far back
     * @param int $periods How many consecutive windows of that length, most recent first
     * @param string $source both, human or agent (ConfigboxAgentJournalHelper)
     * @return array<int, array<string, mixed>>
     */
    public function getAdvisorScorecard($days = 30, $periods = 3, $source = 'both')
    {

        $db = KenedoPlatform::getDb();

        $days = max(1, (int) $days);
        $periods = max(1, min(12, (int) $periods));

        $rows = [];

        for ($period = 0; $period < $periods; $period++) {

            $from = ($period + 1) * $days;
            $to = $period * $days;

            $db->setQuery('
			SELECT
				COUNT(*) AS conversations,
				COALESCE(SUM(c.`turn_count`),0) AS turns,
				COALESCE(SUM(c.`selection_count`),0) AS selections,
				COALESCE(SUM(c.`refusal_count`),0) AS refusals,
				COALESCE(SUM(c.`stuck_count`),0) AS stuck,
				COALESCE(SUM(c.`unacted_cue_count`),0) AS unactedCues,
				COALESCE(SUM(c.`error_count`),0) AS errors,
				COALESCE(SUM(c.`wish_count`),0) AS wishes,
				COALESCE(SUM('.ConfigboxChatOutcomeHelper::getStageCondition(ConfigboxChatOutcomeHelper::STAGE_CART)."),0) AS carts,
				COALESCE(SUM(c.`satisfaction` IN ('negative','mixed')),0) AS unhappy,
				COALESCE(SUM(c.`lessons_learned_at` IS NOT NULL),0) AS analyzed
			FROM `#__cbx_chat_conversations` AS c
			WHERE c.`persona` <> '".ConfigboxChatAdvisorHelper::PERSONA_AUTHOR."'
				AND ".ConfigboxAgentJournalHelper::getPersonaCondition($source, 'c.').'
				AND c.`created_at` >= DATE_SUB(NOW(), INTERVAL '.$from.' DAY)
				AND c.`created_at` < DATE_SUB(NOW(), INTERVAL '.$to.' DAY)');

            $row = $db->loadObject();

            if (!$row) {
                continue;
            }

            $conversations = (int) $row->conversations;
            $turns = (int) $row->turns;

            $rows[] = [
                'label'         => ($period === 0)
                    ? KText::sprintf('Last %s days', $days)
                    : KText::sprintf('%s-%s days ago', $to, $from),
                'conversations' => $conversations,
                'turns'         => $turns,
                // Per CONVERSATION: did it get anywhere?
                'cartRate'      => $conversations ? round(100 * (int) $row->carts / $conversations) : null,
                'unhappyRate'   => $conversations ? round(100 * (int) $row->unhappy / $conversations) : null,
                'analyzedRate'  => $conversations ? round(100 * (int) $row->analyzed / $conversations) : null,
                // Per TURN: how did it behave while it was working?
                'refusalRate'   => $turns ? round(100 * (int) $row->refusals / $turns) : null,
                'stuckRate'     => $turns ? round(100 * (int) $row->stuck / $turns) : null,
                'cueMissRate'   => $turns ? round(100 * (int) $row->unactedCues / $turns) : null,
                'errorRate'     => $turns ? round(100 * (int) $row->errors / $turns) : null,
                'counts'        => [
                    'selections' => (int) $row->selections, 'refusals' => (int) $row->refusals,
                    'stuck' => (int) $row->stuck, 'unactedCues' => (int) $row->unactedCues,
                    'errors' => (int) $row->errors, 'wishes' => (int) $row->wishes,
                    'carts' => (int) $row->carts, 'unhappy' => (int) $row->unhappy,
                ],
            ];

        }

        return $rows;

    }

    /**
     * Does the model's read of the visitor's mood agree with what the visitor DID?
     *
     * `satisfaction` is the model judging its own transcript, which is exactly the kind of number
     * that gets quoted for years without anybody checking it against anything. The cart is the
     * check: a conversation that reached the basket is the closest thing to an outcome this data
     * has. If "positive" does not reach the cart appreciably more often than "negative", the
     * judgement is decoration.
     *
     * @param int $days
     * @param string $source both, human or agent (ConfigboxAgentJournalHelper)
     * @return array<int, array<string, mixed>>
     */
    public function getSatisfactionOutcomes($days = 90, $source = 'both')
    {

        $db = KenedoPlatform::getDb();

        $db->setQuery('
		SELECT c.`satisfaction` AS satisfaction, COUNT(*) AS conversations,
			COALESCE(SUM('.ConfigboxChatOutcomeHelper::getStageCondition(ConfigboxChatOutcomeHelper::STAGE_CART)."),0) AS carts
		FROM `#__cbx_chat_conversations` AS c
		WHERE c.`satisfaction` IS NOT NULL AND c.`satisfaction` != ''
			AND c.`persona` <> '".ConfigboxChatAdvisorHelper::PERSONA_AUTHOR."'
			AND ".ConfigboxAgentJournalHelper::getPersonaCondition($source, 'c.').'
			AND c.`created_at` >= DATE_SUB(NOW(), INTERVAL '.max(1, (int) $days).' DAY)
		GROUP BY c.`satisfaction`
		ORDER BY conversations DESC');

        $rows = [];

        foreach ((array) $db->loadObjectList() as $row) {
            $conversations = (int) $row->conversations;
            $rows[] = [
                'satisfaction'  => (string) $row->satisfaction,
                'conversations' => $conversations,
                'carts'         => (int) $row->carts,
                'cartRate'      => $conversations ? round(100 * (int) $row->carts / $conversations) : null,
            ];
        }

        return $rows;

    }

    /**
     * The journal's filter predicates, shared by the list, its count and the stat aggregate -
     * one builder so the three can never disagree about what "the filtered set" means.
     *
     * @param array<string, int|string|bool|null> $filters
     * @return array{0: string[], 1: string} [wheres, stringsJoin]
     */
    protected function buildJournalWheres(array $filters)
    {

        $db = KenedoPlatform::getDb();

        // SHOPPER CONVERSATIONS ONLY. The back-office authoring assistant writes into these same
        // three tables, and every column this journal reads is about a VISITOR - selections made,
        // refusals hit, whether a cart followed, whether they seemed happy. An authoring
        // conversation has none of that and scores zero on all of it, so listing them here both
        // buries the real ones and drags every stat card down with rows that were never shopping.
        $wheres = ["c.`persona` <> '".ConfigboxChatAdvisorHelper::PERSONA_AUTHOR."'"];

        // Humans / Agents / Both: visitors' conversations, sessions of customers' AI agents, or all.
        if (!empty($filters['source'])) {
            $wheres[] = ConfigboxAgentJournalHelper::getPersonaCondition((string) $filters['source'], 'c.');
        }

        if (!empty($filters['product_id'])) {
            $wheres[] = 'c.`product_id` = '.(int) $filters['product_id'];
        }
        if (!empty($filters['customer_id'])) {
            $wheres[] = 'c.`user_id` = '.(int) $filters['customer_id'];
        }
        if (!empty($filters['stage'])) {
            $wheres[] = ConfigboxChatOutcomeHelper::getStageCondition((int) $filters['stage']);
        }

        $signals = [];
        foreach ($this->getJournalSignals() as $key => $condition) {
            if (!empty($filters[$key])) {
                $signals[] = $condition;
            }
        }
        if ($signals) {
            $wheres[] = '('.implode((isset($filters['match']) && $filters['match'] === 'any') ? ' OR ' : ' AND ', $signals).')';
        }

        // Free-text search across the reference, the product title and everything said in the
        // conversation - the fastest way to find "that conversation about the rims".
        //
        // AND ACROSS THE EVENTS, which is what makes the mechanical questions answerable at all:
        // "every conversation where explain_question errored", "anything that touched question
        // 622992", "where did the confirmation get dropped". Those are the searches a developer
        // actually runs against this screen, and until this they meant opening a SQL client - the
        // prose search could only ever find what somebody happened to SAY about a tool.
        if (!empty($filters['search'])) {
            $term = $db->getEscaped(trim((string) $filters['search']));
            $wheres[] = "(c.`reference` LIKE '%".$term."%'
				OR s.`text` LIKE '%".$term."%'
				OR EXISTS (SELECT 1 FROM `#__cbx_chat_turns` AS t
					WHERE t.`conversation_id` = c.`id`
						AND (t.`visitor_message` LIKE '%".$term."%' OR t.`reply` LIKE '%".$term."%'))
				OR EXISTS (SELECT 1 FROM `#__cbx_chat_events` AS ev
					WHERE ev.`conversation_id` = c.`id`
						AND (ev.`tool_name` LIKE '%".$term."%' OR ev.`outcome` LIKE '%".$term."%'
							OR ev.`detail` LIKE '%".$term."%' OR ev.`event_type` LIKE '%".$term."%'))
				OR c.`lessons_learned` LIKE '%".$term."%')";
        }

        // By LAST ACTIVITY, as the list is sorted and as the retention counts: a conversation
        // somebody came back to belongs to the day of its last turn.
        if (!empty($filters['period'])) {

            $span = self::resolveJournalPeriod((string) $filters['period']);

            if ($span !== null) {
                $wheres[] = "c.`updated_at` >= '".$db->getEscaped($span['from'])."'";
                if ($span['to'] !== null) {
                    $wheres[] = "c.`updated_at` < '".$db->getEscaped($span['to'])."'";
                }
            }
        }

        // All journal queries carry the strings join: the search predicate reads the product
        // title through it, so counting or aggregating without it would fail on exactly the
        // searches that find something.
        $stringsJoin = "LEFT JOIN `#__cbx_strings` AS s
			ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = '".$db->getEscaped(KText::getLanguageTag())."'";

        return [$wheres, $stringsJoin];

    }

    /**
     * The time spans the journal's period filter offers besides a range of days: key => seconds.
     *
     * @return int[]
     */
    public static function getJournalPeriods()
    {
        return ['1d' => 86400, '7d' => 7 * 86400, '30d' => 30 * 86400];
    }

    /**
     * A period of the journal's filter as the datetimes `updated_at` is compared with - in UTC, as the
     * column is written. The days of a range are the reader's.
     *
     * @param string $key one of getJournalPeriods(), or a range of days `2026-01-01..2026-03-31` (both included)
     * @param int|null $now
     * @return array{from: string, to: string|null}|null from (inclusive), to (exclusive, null = open); null when the key names no period
     */
    public static function resolveJournalPeriod($key, $now = null)
    {

        $now = ($now === null) ? time() : (int) $now;
        $periods = self::getJournalPeriods();

        if (isset($periods[(string) $key])) {
            return ['from' => KenedoTimeHelper::nowUtc('Y-m-d H:i:s', $now - $periods[(string) $key]), 'to' => null];
        }

        $range = ConfigboxPeriodPickerHelper::parseRange($key);

        if ($range === null) {
            return null;
        }

        return [
            'from' => Cbx::get(StoreDays::class)->getStart($range[0], KenedoTimeHelper::getOutputTimeZoneName()),
            'to'   => Cbx::get(StoreDays::class)->getStartOfNext($range[1], KenedoTimeHelper::getOutputTimeZoneName()),
        ];

    }

    /**
     * The live demand ledger: what visitors ASKED FOR and did not get, from the wish events the
     * assistant filed during the conversations, and what customers' AI agents reported as problems,
     * bugs or missing features - no analysis run, no token spent. Grouped by category, then by the
     * wish title (case-normalized), so the same gap across conversations stacks up to "asked N times".
     *
     * Read by the Recommendations screen's demand section and by the MCP tool cbx_get_insights.
     *
     * @param int    $days   How far back; 0 for all time
     * @param string $source both, human or agent (ConfigboxAgentJournalHelper)
     * @return array{days: int, total: int, conversationCount: int, categories: array<int|string, mixed>}
     */
    public function getDemandLedger($days = 30, $source = 'both')
    {

        $days = max(0, (int) $days);

        $db = KenedoPlatform::getDb();

        // Events carry no timestamp of their own - the turn they belong to does. The product
        // title lives in the strings table (type 1 = product title); LEFT JOIN on the current
        // language so deleted products degrade to a blank title, not a lost row.
        $window = ($days > 0) ? ' AND t.`created_at` >= DATE_SUB(NOW(), INTERVAL '.(int) $days.' DAY)' : '';

        // What an AI agent reported is demand too: a report of a problem, a bug or a missing feature
        // stands next to a visitor's wish, in the agent's own words. Praise is not demand.
        $db->setQuery("
		SELECT e.`event_type`, e.`payload`, e.`category`, e.`detail`, e.`outcome`, e.`conversation_id`, t.`created_at`,
			c.`reference`, c.`product_id`, s.`text` AS product_title
		FROM `#__cbx_chat_events` AS e
		INNER JOIN `#__cbx_chat_turns` AS t ON t.`id` = e.`turn_id`
		INNER JOIN `#__cbx_chat_conversations` AS c ON c.`id` = e.`conversation_id`
		LEFT JOIN `#__cbx_strings` AS s
			ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = '".$db->getEscaped(KText::getLanguageTag())."'
		WHERE ((e.`event_type` = 'wish' AND e.`outcome` IS NOT NULL AND e.`outcome` != '')
				OR (e.`event_type` = 'agent_report' AND e.`category` <> 'praise'))
			AND ".ConfigboxAgentJournalHelper::getPersonaCondition($source, 'c.').$window.'
		ORDER BY t.`created_at` DESC, e.`id` DESC');

        $events = (array) $db->loadObjectList();

        // An agent's report in the ledger's terms: filed under the category its kind matches, titled
        // with what the agent was trying to do, quoted with what happened.
        $reportCategories = ['missing_feature' => 'feature-request', 'bug' => 'bug-report', 'problem' => 'ux-friction'];

        foreach ($events as $event) {

            if ($event->event_type !== 'agent_report') {
                continue;
            }

            $report = json_decode((string) $event->payload, true);
            $report = is_array($report) ? $report : [];

            $event->category = isset($reportCategories[(string) $event->category]) ? $reportCategories[(string) $event->category] : 'other';
            $tryingTo = $report['trying_to'] ?? null;
            $whatHappened = $report['what_happened'] ?? null;
            $event->detail = is_scalar($tryingTo) ? (string) $tryingTo : (string) $event->detail;
            $event->outcome = is_scalar($whatHappened) ? (string) $whatHappened : '';
        }

        $categories = [];
        $conversationIds = [];

        foreach ($events as $event) {

            $category = ($event->category !== null && $event->category !== '') ? $event->category : 'other';
            $groupKey = mb_strtolower(trim((string) $event->detail));

            if (!isset($categories[$category])) {
                $categories[$category] = ['key' => $category, 'total' => 0, 'groups' => []];
            }

            if (!isset($categories[$category]['groups'][$groupKey])) {
                $categories[$category]['groups'][$groupKey] = [
                    'title'         => (string) $event->detail,
                    'count'         => 0,
                    'quotes'        => [],
                    'products'      => [],
                    'conversations' => [],
                    'lastSeen'      => (string) $event->created_at,
                ];
            }

            $group = & $categories[$category]['groups'][$groupKey];

            $group['count']++;
            $categories[$category]['total']++;
            $conversationIds[(int) $event->conversation_id] = true;

            // The list is DESC, so the first three quotes seen are the three most recent.
            if (count($group['quotes']) < 3) {
                $group['quotes'][] = [
                    'text'      => (string) $event->outcome,
                    'reference' => (string) $event->reference,
                ];
            }

            $productTitle = ($event->product_title !== null && $event->product_title !== '') ? $event->product_title : '#'.(int) $event->product_id;
            $group['products'][$productTitle] = true;
            $group['conversations'][(string) $event->reference] = true;

            unset($group);

        }

        // Categories by volume, groups by how often the gap was hit.
        uasort($categories, function ($a, $b) {
            return $b['total'] - $a['total'];
        });

        foreach ($categories as &$category) {
            uasort($category['groups'], function ($a, $b) {
                return $b['count'] - $a['count'];
            });
        }
        unset($category);

        return [
            'days'              => $days,
            'total'             => count($events),
            'conversationCount' => count($conversationIds),
            'categories'        => $categories,
        ];

    }

    /**
     * One conversation with product title, by id - for the detail view.
     *
     * @param int $id
     * @return stdClass|null
     */
    public function getJournalConversation($id)
    {

        $db = KenedoPlatform::getDb();

        $db->setQuery('
		SELECT c.*, s.`text` AS product_title, '.ConfigboxChatOutcomeHelper::getStageSql()." AS `stage`
		FROM `#__cbx_chat_conversations` AS c
		LEFT JOIN `#__cbx_strings` AS s
			ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = '".$db->getEscaped(KText::getLanguageTag())."'
		WHERE c.`id` = ".(int) $id);

        return $db->loadObject();

    }

}
