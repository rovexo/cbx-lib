<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What an earlier turn of a conversation asked the visitor or filed, read from the journal's events: the wishes
 * already noted, the cart lines offered to choose from, the removal and the changes awaiting the visitor's yes.
 *
 * Only the LAST turn counts for what is pending: a question the visitor has since talked past is stale.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\PendingQuestions`.
 */
class PendingQuestions
{
    public function __construct(protected Database $database, protected RuntimeApi $runtimeApi)
    {
    }

    /**
     * @return list<string> The wishes filed in the conversation so far, each as '- title (category)'
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getFiledWishSummaries')]
    public function getFiledWishSummaries(int $conversationId): array
    {
        if (!$conversationId) {
            return [];
        }

        $wishes = $this->database->getRows(
            "SELECT `detail`, `category` FROM `#__cbx_chat_events`
			WHERE `conversation_id` = :conversationId AND `event_type` = 'wish'
			ORDER BY `id` ASC",
            ['conversationId' => $conversationId]
        );

        $lines = [];

        foreach ($wishes as $wish) {
            $category = $wish['category'] ?? null;
            $lines[] = '- ' . ($wish['detail'] ?? '') . (($category !== null && $category !== '') ? ' (' . $category . ')' : '');
        }

        return $lines;
    }

    /**
     * @return array<array-key, mixed> The cart lines the last turn offered the visitor to choose from
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getOfferedCartChoices')]
    public function getOfferedCartChoices(int $conversationId): array
    {
        $lastTurnId = $this->getLastTurnId($conversationId);

        if (!$lastTurnId) {
            return [];
        }

        $payload = \json_decode((string) $this->database->getValue(
            "SELECT `payload` FROM `#__cbx_chat_events`
			WHERE `turn_id` = :turnId
				AND `event_type` = 'ask_which_cart_line'
			ORDER BY `id` DESC LIMIT 1",
            ['turnId' => $lastTurnId]
        ), true);

        $choices = TraceValues::at($payload, 'choices');

        return \is_array($choices) ? $choices : [];
    }

    /**
     * @return int The cart line whose removal the last turn asked the visitor about, 0 for none
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getPendingRemovalPosition')]
    public function getPendingRemovalPosition(int $conversationId): int
    {
        $lastTurnId = $this->getLastTurnId($conversationId);

        if (!$lastTurnId) {
            return 0;
        }

        return (int) $this->database->getValue(
            "SELECT `selection` FROM `#__cbx_chat_events`
			WHERE `turn_id` = :turnId
				AND `event_type` = 'remove_cart_line'
				AND `outcome` = 'needs-confirmation'
			ORDER BY `id` DESC LIMIT 1",
            ['turnId' => $lastTurnId]
        );
    }

    /**
     * @param string $action  The action's name, as its event is stored (remove_cart_line ...)
     * @param string $subject What it is about, as its event names it (a cart line's id ...)
     * @return bool Whether the last turn asked the visitor to confirm this action for this subject
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::hasPendingActionConfirmation')]
    public function hasPendingActionConfirmation(int $conversationId, string $action, string $subject): bool
    {
        $lastTurnId = $this->getLastTurnId($conversationId);

        if (!$lastTurnId) {
            return false;
        }

        return ((int) $this->database->getValue(
            "SELECT COUNT(*) FROM `#__cbx_chat_events`
			WHERE `turn_id` = :turnId
				AND `event_type` = :action
				AND `outcome` = 'needs-confirmation'
				AND `selection` = :subject",
            ['turnId' => $lastTurnId, 'action' => $action, 'subject' => $subject]
        ) > 0);
    }

    /**
     * @return bool Whether the last turn presented this selection of this question to the visitor for a yes
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::hasPendingConfirmation')]
    public function hasPendingConfirmation(int $conversationId, int $questionId, string $selection): bool
    {
        $lastTurnId = $this->getLastTurnId($conversationId);

        if (!$lastTurnId) {
            return false;
        }

        // Selections are matched through the question's type, not in SQL: the model may write the same value
        // differently between the turn that asks and the turn that confirms (the order of JSON keys, white
        // space), and a match by bytes would drop the confirmed flag for any type that normalizes.
        $pending = $this->database->getColumn(
            "SELECT `selection` FROM `#__cbx_chat_events`
			WHERE `turn_id` = :turnId
				AND `event_type` = 'set_selection'
				AND `outcome` = 'needs-confirmation'
				AND `question_id` = :questionId",
            ['turnId' => $lastTurnId, 'questionId' => $questionId]
        );

        foreach ($pending as $pendingSelection) {
            if ($this->runtimeApi->selectionsMatch($questionId, $selection, (string) $pendingSelection)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return int The conversation's last turn, 0 when it has none (or there is no conversation)
     */
    protected function getLastTurnId(int $conversationId): int
    {
        if (!$conversationId) {
            return 0;
        }

        return (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_chat_turns`
			WHERE `conversation_id` = :conversationId
			ORDER BY `ordering` DESC, `id` DESC LIMIT 1',
            ['conversationId' => $conversationId]
        );
    }
}
