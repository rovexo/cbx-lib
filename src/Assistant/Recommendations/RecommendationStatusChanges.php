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
 * The status of a recommendation: open, in_progress, ready_for_review, completed, dismissed (with a reason).
 *
 * Every writer goes through here - the back office, the entity API, the analysis - so the history, the e-mails
 * and the webhook (recommendation.status_changed) are the same whichever way a change came.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationStatusChanges`.
 */
class RecommendationStatusChanges
{
    /** What may have set a status, as `status_source` keeps it; anything else is stored as admin */
    public const SOURCES = ['admin', 'agent', 'api', 'reconciler'];

    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationPermissions $permissions,
        protected RecommendationChangeChecks $checks,
        protected RecommendationHistory $history,
        protected RecommendationActor $actor,
        protected RecommendationPeople $people,
        protected RecommendationMails $mails,
        protected RecommendationWebhooks $webhooks,
        protected RecommendationTimes $times
    ) {
    }

    /**
     * Sets the status, writes the history and tells who needs to know.
     *
     * @param string $note    Why - needed to dismiss
     * @param string $source  admin|agent|api|reconciler. The analysis (reconciler) is not asked who it is, needs no
     *                        reason and is not put to the store's own check
     * @param bool   $checked The caller checked who may do it already (keeping one back from the software vendor)
     * @return KenedoObject The recommendation as it is now
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::setStatus')]
    public function set(int $id, string $status, string $note = '', string $source = 'admin', bool $checked = false): KenedoObject
    {
        $rec = $this->checks->requireVisible($id);
        $was = new Row(get_object_vars($rec));
        $note = trim($note);

        if (!\in_array($status, Recommendations::STATUSES, true)) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_STATUS_UNKNOWN', 'That status does not exist.'));
        }

        if ($status === $was->raw('status')) {
            return $rec;
        }

        if (!$checked && $source !== 'reconciler' && !\in_array($status, $this->permissions->getAllowedStatuses($rec), true)) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_STATUS_NOT_YOURS', 'You cannot set this status on this recommendation.'));
        }

        if ($status === Recommendations::STATUS_DISMISSED && $note === '' && $source !== 'reconciler') {
            throw $this->checks->refuse('note', (string) KText::_('RECOMMENDATION_DISMISS_NEEDS_REASON', 'Say why it is dismissed.'));
        }

        if ($source !== 'reconciler') {
            $this->checks->check('status', $rec, ['status' => $status, 'note' => $note]);
        }

        $now = $this->times->now();
        $recId = $was->int('id');

        $this->database->run('
        UPDATE `#__cbx_chat_recommendations` SET
            `status` = :status, `status_note` = :note, `status_changed_at` = :now, `status_source` = :source, `updated_at` = :now2
        WHERE `id` = :id', [
            'status' => $status,
            'note' => ($note !== '') ? $note : null,
            'now' => $now,
            'source' => \in_array($source, static::SOURCES, true) ? $source : 'admin',
            'now2' => $now,
            'id' => $recId,
        ]);

        $this->history->add($recId, 'status', $was->stringOrNull('status'), $status, $note);

        $after = $this->recommendations->get($recId) ?? $rec;

        $this->tellOfChange($rec, $after, $note);

        return $after;
    }

    /**
     * The analysis reopens a completed recommendation when visitors hit it again. Anything else is left alone.
     *
     * @param string|null $note What the analysis found
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::reopenFromEvidence')]
    public function reopenFromEvidence(int $id, ?string $note): void
    {
        $rec = $this->recommendations->get($id);

        if ($rec === null || $rec->status !== Recommendations::STATUS_COMPLETED) {
            return;
        }

        $now = $this->times->now();

        $this->database->run("
        UPDATE `#__cbx_chat_recommendations` SET
            `status` = 'open', `status_note` = :note, `status_changed_at` = :now, `status_source` = 'reconciler', `reopened_at` = :now2, `updated_at` = :now3
        WHERE `id` = :id", ['note' => $note, 'now' => $now, 'now2' => $now, 'now3' => $now, 'id' => $id]);

        $this->history->add($id, 'status', Recommendations::STATUS_COMPLETED, Recommendations::STATUS_OPEN, (string) $note, 0, '');

        $after = $this->recommendations->get($id);

        if ($after !== null) {
            $this->webhooks->emit($rec, $after, 'status');
        }
    }

    /**
     * Tells who needs to know about a status that changed, and the webhooks. Nobody is told what they did
     * themselves.
     *
     *   ready for review  the supervisor - in direct mode who wrote it by hand
     *   completed         who wrote it, the supervisor and the assignee
     *   back from review  the assignee, with the reason
     *
     * @param object $before The recommendation before the change
     * @param object $after  The recommendation as it is now
     */
    public function tellOfChange(object $before, object $after, string $note): void
    {
        $actor = $this->actor->getUserId();
        $was = new Row(get_object_vars($before));
        $now = new Row(get_object_vars($after));
        $status = $now->raw('status');

        if ($status === Recommendations::STATUS_REVIEW) {
            $to = $this->people->isSupervised() ? $this->people->getSupervisorId() : $now->int('created_by_id');
            if ($to && $to !== $actor) {
                $this->mails->tellReadyForReview($after, $to, $note);
            }
        }

        if ($status === Recommendations::STATUS_COMPLETED) {
            $told = [];
            foreach ([$now->int('created_by_id'), $this->people->isSupervised() ? $this->people->getSupervisorId() : 0, $now->int('assigned_to_id')] as $to) {
                if ($to && $to !== $actor && !\in_array($to, $told, true)) {
                    $this->mails->tellCompleted($after, $to, $note);
                    $told[] = $to;
                }
            }
        }

        // Sent back from review: the assignee hears why
        if ($was->raw('status') === Recommendations::STATUS_REVIEW && \in_array($status, [Recommendations::STATUS_IN_PROGRESS, Recommendations::STATUS_OPEN], true)) {
            $to = $now->int('assigned_to_id');
            if ($to && $to !== $actor) {
                $this->mails->tellSentBack($after, $to, $note);
            }
        }

        $this->webhooks->emit($before, $after, 'status');
    }
}
