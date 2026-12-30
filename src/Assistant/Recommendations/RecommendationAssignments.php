<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoNotFoundException;
use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Who works on a recommendation, and until when: handing one to an account and setting its deadline.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationAssignments`.
 */
class RecommendationAssignments
{
    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationPermissions $permissions,
        protected RecommendationChangeChecks $checks,
        protected RecommendationHistory $history,
        protected RecommendationActor $actor,
        protected RecommendationPeople $people,
        protected StaffAccounts $accounts,
        protected RecommendationDeadlines $deadlines,
        protected RecommendationMails $mails,
        protected RecommendationWebhooks $webhooks,
        protected RecommendationTimes $times
    ) {
    }

    /**
     * Hands a recommendation to an account, optionally with a deadline and a note for them. The assignee is told
     * by mail unless they took it themselves.
     *
     * Taking it yourself is working on it; giving it to somebody else is managing it. In direct mode a recipient
     * of the audience takes it.
     *
     * @param int         $userId   The account; 0 takes it from who has it
     * @param string|null $deadline Y-m-d; '' for none; null leaves the deadline as it is
     * @return KenedoObject The recommendation as it is now
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::assign')]
    public function assign(int $id, int $userId, ?string $deadline = null, string $note = ''): KenedoObject
    {
        $rec = $this->checks->requireVisible($id);
        $was = new Row(get_object_vars($rec));
        $recId = $was->int('id');
        $actor = $this->actor->getUserId();

        $may = ($userId === $actor && $userId > 0) ? $this->permissions->mayWork($rec) || $this->permissions->mayManage($rec) : $this->permissions->mayManage($rec);

        if (!$may && $userId === $actor && !$this->people->isSupervised() && \in_array($was->string('stakeholder'), $this->people->getAudiencesOf($actor), true)) {
            $may = true;
        }

        if (!$may) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_ASSIGN_NOT_YOURS', 'You cannot hand out this recommendation.'));
        }

        $account = null;

        if ($userId) {
            $account = Row::of($this->accounts->get($userId));
            if ($account === null || $account->raw('blocked')) {
                throw $this->checks->refuse('assigned_to_id', (string) KText::_('RECOMMENDATION_ASSIGN_UNKNOWN', 'That account does not exist or is blocked.'));
            }
        }

        // Everything is checked before the first write, or a wrong date would leave the person changed
        $problem = ($deadline !== null) ? $this->deadlines->getProblem($deadline, $was->string('deadline')) : '';

        $this->checks->check(
            'assign',
            $rec,
            ['assigned_to_id' => $userId, 'deadline' => $deadline, 'note' => $note],
            ($problem !== '') ? [['field' => 'deadline', 'label' => '', 'message' => $problem]] : []
        );

        $changed = false;

        if ($was->int('assigned_to_id') !== $userId) {
            $name = ($account !== null) ? (($account->string('name') !== '') ? $account->string('name') : $account->string('email')) : '';

            $this->database->run(
                'UPDATE `#__cbx_chat_recommendations` SET `assigned_to_id` = :u, `assigned_to_name` = :n, `last_reminded_at` = NULL, `updated_at` = :now WHERE `id` = :id',
                ['u' => $userId ?: null, 'n' => $name, 'now' => $this->times->now(), 'id' => $recId]
            );

            $this->history->add($recId, 'assigned', $was->string('assigned_to_name'), $name, $note);
            $changed = true;
        }

        if ($deadline !== null) {
            $this->writeDeadline($rec, $deadline);
        }

        $after = $this->recommendations->get($recId) ?? $rec;

        if ($changed && $userId && $userId !== $actor) {
            $this->mails->tellAssigned($after, $note);
        }

        if ($changed) {
            $this->webhooks->emit($rec, $after, 'assigned');
        }

        return $after;
    }

    /**
     * Sets or clears the deadline: who manages the recommendation.
     *
     * @param string $deadline Y-m-d, '' for none
     * @return KenedoObject The recommendation as it is now
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::setDeadline')]
    public function setDeadline(int $id, string $deadline): KenedoObject
    {
        $rec = $this->checks->requireVisible($id);

        if (!$this->permissions->mayManage($rec)) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_DEADLINE_NOT_YOURS', 'You cannot set the deadline of this recommendation.'));
        }

        $this->checks->check('deadline', $rec, ['deadline' => $deadline]);

        $this->writeDeadline($rec, $deadline);

        return $this->recommendations->get((new Row(get_object_vars($rec)))->int('id')) ?? $rec;
    }

    /**
     * Stores a deadline and writes the history, without asking who may: for a caller that has.
     *
     * @param object $rec      The recommendation as it is
     * @param string $deadline Y-m-d, '' for none
     * @throws KenedoValidationException When it is no date or a day that has passed
     */
    public function writeDeadline(object $rec, string $deadline): void
    {
        $was = new Row(get_object_vars($rec));
        $deadline = trim($deadline);
        $problem = $this->deadlines->getProblem($deadline, $was->string('deadline'));

        if ($problem !== '') {
            throw $this->checks->refuse('deadline', $problem);
        }

        if ($was->string('deadline') === $deadline) {
            return;
        }

        $this->database->run(
            'UPDATE `#__cbx_chat_recommendations` SET `deadline` = :d, `last_reminded_at` = NULL, `updated_at` = :now WHERE `id` = :id',
            ['d' => ($deadline !== '') ? $deadline : null, 'now' => $this->times->now(), 'id' => $was->int('id')]
        );

        $this->history->add($was->int('id'), 'deadline', $was->stringOrNull('deadline'), ($deadline !== '') ? $deadline : null, '');
    }
}
