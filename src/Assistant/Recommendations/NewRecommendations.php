<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A recommendation a person writes. It behaves exactly like one from the analysis: it has an audience, can be
 * handed out, has a history and tells the webhooks (recommendation.created).
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\NewRecommendations`.
 */
class NewRecommendations
{
    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationPermissions $permissions,
        protected RecommendationPeople $people,
        protected RecommendationActor $actor,
        protected StaffAccounts $accounts,
        protected RecommendationDeadlines $deadlines,
        protected RecommendationChangeChecks $checks,
        protected RecommendationHistory $history,
        protected RecommendationAssignments $assignments,
        protected RecommendationWebhooks $webhooks,
        protected RecommendationTimes $times,
        protected VendorRelay $vendorRelay
    ) {
    }

    /**
     * Stores a recommendation written by hand: admins, the supervisor, and in direct mode a recipient for their
     * own audiences. Everything is checked before anything is written, and every problem is named at once.
     *
     * @param array<array-key, mixed> $data title, body, stakeholder, effect (1-5), effort (1-5), severity
     *                                      (low|medium|high), evidence_notes, blocks_purchase, assigned_to_id,
     *                                      deadline
     * @return KenedoObject The recommendation as it is stored
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::create')]
    public function create(array $data): KenedoObject
    {
        if (!$this->permissions->mayCreate()) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_CREATE_NOT_YOURS', 'You cannot add recommendations.'));
        }

        $title = trim($this->toText($data['title'] ?? ''));
        $audience = $this->toText($data['stakeholder'] ?? '');
        $assigneeId = !empty($data['assigned_to_id']) ? $this->toNumber($data['assigned_to_id']) : null;
        $issues = [];

        if ($title === '') {
            $issues[] = ['field' => 'title', 'label' => '', 'message' => KText::_('RECOMMENDATION_CREATE_TITLE_MISSING', 'Give it a title.')];
        }

        if (!\in_array($audience, array_merge(RecommendationPeople::AUDIENCES, [RecommendationPeople::AUDIENCE_VENDOR]), true)) {
            $issues[] = ['field' => 'stakeholder', 'label' => '', 'message' => KText::_('RECOMMENDATION_CREATE_AUDIENCE_MISSING', 'Choose who it is for.')];
        }

        // A recipient in direct mode writes for their own audiences
        if (!$this->permissions->isAdmin() && !$this->permissions->isSupervisor() && !\in_array($audience, $this->people->getAudiencesOf($this->actor->getUserId()), true)) {
            $issues[] = ['field' => 'stakeholder', 'label' => '', 'message' => KText::_('RECOMMENDATION_CREATE_AUDIENCE_NOT_YOURS', 'You can add recommendations for your own groups only.')];
        }

        // The person and the deadline, too, before anything is written: refused after the insert, the
        // recommendation would be there and a second try would add it twice
        if ($assigneeId !== null) {
            $account = Row::of($this->accounts->get($assigneeId));
            if ($account === null || $account->raw('blocked')) {
                $issues[] = ['field' => 'assigned_to_id', 'label' => '', 'message' => KText::_('RECOMMENDATION_ASSIGN_UNKNOWN', 'That account does not exist or is blocked.')];
            }
        }

        $problem = $this->deadlines->getProblem(isset($data['deadline']) ? $this->toText($data['deadline']) : '');

        if ($problem !== '') {
            $issues[] = ['field' => 'deadline', 'label' => '', 'message' => $problem];
        }

        $this->checks->check('create', null, $data, $issues);

        $effect = isset($data['effect']) ? max(1, min(5, $this->toNumber($data['effect']))) : 3;
        $effort = isset($data['effort']) ? max(1, min(5, $this->toNumber($data['effort']))) : 3;
        $body = isset($data['body']) ? trim($this->toText($data['body'])) : '';
        $evidenceNotes = isset($data['evidence_notes']) ? trim($this->toText($data['evidence_notes'])) : '';
        $userId = $this->actor->getUserId();
        $now = $this->times->now();

        $columns = [
            'stakeholder' => $audience,
            'title' => mb_substr($title, 0, 255),
            'body' => ($body !== '') ? $body : null,
            'evidence_notes' => ($evidenceNotes !== '') ? $evidenceNotes : null,
            'severity' => (isset($data['severity']) && \in_array($data['severity'], ['low', 'medium', 'high'], true)) ? $data['severity'] : null,
            'effect' => $effect,
            'effort' => $effort,
            'ratio' => (string) round($effect / $effort, 2),
            'blocks_purchase' => !empty($data['blocks_purchase']) ? '1' : '0',
            'status' => Recommendations::STATUS_OPEN,
            'status_source' => 'admin',
            'status_changed_at' => $now,
            'occurrences' => 1,
            'first_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'source' => 'human',
            'created_by_id' => $userId ?: null,
            'created_by_name' => $this->actor->getNameOf($userId),
        ];

        // While the automatic relay is off, somebody reads what goes to the software vendor first
        if ($audience === RecommendationPeople::AUDIENCE_VENDOR && !$this->vendorRelay->isAutomatic()) {
            $columns['vendor_review'] = VendorReview::PENDING;
        }

        $id = $this->database->insert(
            'INSERT INTO `#__cbx_chat_recommendations` (`' . implode('`, `', array_keys($columns)) . '`) VALUES (:' . implode(', :', array_keys($columns)) . ')',
            $columns
        );

        $this->history->add($id, 'created', null, Recommendations::STATUS_OPEN, '');

        $deadline = isset($data['deadline']) ? $this->toText($data['deadline']) : null;

        if ($assigneeId !== null) {
            $this->assignments->assign($id, $assigneeId, $deadline);
        } elseif ($deadline !== null && $deadline !== '') {
            $rec = $this->recommendations->get($id);
            if ($rec !== null) {
                $this->assignments->writeDeadline($rec, $deadline);
            }
        }

        $after = $this->recommendations->get($id) ?? new KenedoObject(['id' => $id] + $columns);
        $this->webhooks->emit(null, $after, 'created');

        return $after;
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    protected function toNumber(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}
