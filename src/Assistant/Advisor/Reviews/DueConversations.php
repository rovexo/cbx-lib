<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use Rovexo\CbxCore\Assistant\Advisor\Journal\JournalRetention;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which conversations are due for their review: never reviewed or reviewed before the last turn, a shopper's, and
 * quiet for a while - and not waiting after a failed review, or given up.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\DueConversations`.
 */
class DueConversations
{
    public function __construct(protected Database $database, protected ReviewNeighbours $neighbours)
    {
    }

    /**
     * @param string $source      both, human or agent
     * @param bool   $withGivenUp Leaves out that a failed review waits or was given up
     * @return string SQL condition over #__cbx_chat_conversations
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getDueConversationsCondition')]
    public function getCondition(int $idleMinutes, string $source = 'both', bool $withGivenUp = false): string
    {
        // Unreviewed OR STALE. A review written while the visitor was still typing describes a conversation that
        // no longer exists - measured: one such review concluded "the visitor never followed up" about a
        // conversation that went on for three more turns. A later turn makes the review void, so it is done again.
        //
        // AN AGENT SESSION IS DUE ONLY WHEN IT HAS SOMETHING TO SAY: a refusal, a failure, a dead end, a report,
        // feedback, something it put into the cart - or a FINDING of the store's own checks, whatever the agent
        // said about its session. A session that read three products and left costs a review and teaches
        // nothing - and agents make many of those.
        $agent = $this->neighbours->getAgentPersona();

        return "(`lessons_learned_at` IS NULL OR `lessons_learned_at` < `updated_at`)
			AND `turn_count` > 0
			AND `persona` <> '" . JournalRetention::PERSONA_AUTHOR . "'
			AND " . $this->neighbours->getPersonaCondition($source) . "
			AND (`persona` <> '" . $agent . "'
				OR `refusal_count` > 0 OR `error_count` > 0 OR `stuck_count` > 0 OR `wish_count` > 0
				OR `finding_count` > 0 OR `added_to_cart` = '1'
				OR EXISTS (SELECT 1 FROM `#__cbx_chat_events` AS due_e
					WHERE due_e.`conversation_id` = `#__cbx_chat_conversations`.`id` AND due_e.`event_type` IN ('agent_feedback', 'agent_report')))
			AND `updated_at` < '" . \gmdate('Y-m-d H:i:s', $this->time() - $idleMinutes * 60) . "'"
            . ($withGivenUp ? '' : ' AND ' . $this->neighbours->getMayTryCondition());
    }

    /**
     * @return bool Whether this conversation (or agent session) waits for its review right now, leaving the idle
     *              time aside
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::isConversationDue')]
    public function isDue(int $conversationId): bool
    {
        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_chat_conversations` WHERE `id` = ' . $conversationId . ' AND ' . $this->getCondition(-1)) > 0;
    }

    /**
     * @return int How many conversations wait for their review
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::countIdleConversationsDue')]
    public function countDue(int $idleMinutes = 30, string $source = 'both'): int
    {
        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_chat_conversations` WHERE ' . $this->getCondition($idleMinutes, $source));
    }

    protected function time(): int
    {
        return \time();
    }
}
