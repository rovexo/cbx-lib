<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use ConfigboxAgentJournalHelper;
use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The list of recommendations as an account sees it, filtered: what the back office's list, the dashboard, the
 * MCP tools and the API show.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationList`.
 */
class RecommendationList
{
    public function __construct(
        protected Database $database,
        protected RecommendationPermissions $permissions,
        protected RecommendationActor $actor,
        protected RecommendationTimes $times,
        protected Recommendations $recommendations
    ) {
    }

    /**
     * At most 500, those that wait for review first, then by payoff.
     *
     * @param array<array-key, mixed> $filters status (a status, 'active' - the default - or 'all'), audience,
     *                                         assignee (an account's id, 'me', 'none'), overdue (bool), source
     *                                         ('ai', 'person'), id, evidenceSource (human, agent, both), vendor
     *                                         ('pending', 'sent', 'dismissed', 'all' for all of the software
     *                                         vendor's, 'none' for all but those)
     * @param int|null $userId Whose list; null: of who acts
     * @return list<KenedoObject> Each with `evidenceCount`, `noteCount` and `quote` (the newest visitor quote)
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getList')]
    public function get(array $filters = [], ?int $userId = null): array
    {
        [$condition, $params] = $this->permissions->getVisibilityCondition($userId);
        $userId ??= $this->actor->getUserId();

        $where = [$condition];

        $status = \is_scalar($filters['status'] ?? null) ? (string) $filters['status'] : 'active';

        if ($status === 'active' || $status === '') {
            $where[] = 'r.`status` IN (:fStatuses)';
            $params['fStatuses'] = Recommendations::ACTIVE_STATUSES;
        } elseif (\in_array($status, Recommendations::STATUSES, true)) {
            $where[] = 'r.`status` = :fStatus';
            $params['fStatus'] = $status;
        }

        $audience = $filters['audience'] ?? null;

        if ($audience === RecommendationPeople::AUDIENCE_VENDOR || \in_array($audience, RecommendationPeople::AUDIENCES, true)) {
            $where[] = 'r.`stakeholder` = :fAudience';
            $params['fAudience'] = $audience;
        }

        $assignee = $filters['assignee'] ?? null;

        if ($assignee !== null && $assignee !== '') {
            if ($assignee === 'me') {
                $where[] = 'r.`assigned_to_id` = :fAssignee';
                $params['fAssignee'] = $userId;
            } elseif ($assignee === 'none') {
                $where[] = 'r.`assigned_to_id` IS NULL';
            } elseif (\is_scalar($assignee) && (int) $assignee > 0) {
                $where[] = 'r.`assigned_to_id` = :fAssignee';
                $params['fAssignee'] = (int) $assignee;
            }
        }

        if (!empty($filters['overdue'])) {
            $where[] = 'r.`deadline` IS NOT NULL AND r.`deadline` < :fToday AND r.`status` IN (:fOverdueStatuses)';
            $params['fToday'] = $this->times->today();
            $params['fOverdueStatuses'] = Recommendations::ACTIVE_STATUSES;
        }

        if (!empty($filters['source'])) {
            $where[] = ($filters['source'] === 'person') ? 'r.`created_by_id` IS NOT NULL' : 'r.`created_by_id` IS NULL';
        }

        if (!empty($filters['id'])) {
            $where[] = 'r.`id` = :fId';
            $params['fId'] = \is_scalar($filters['id']) ? (int) $filters['id'] : 0;
        }

        // Humans / Agents / Both - the journal's switch (who the evidence came from)
        if (!empty($filters['evidenceSource'])) {
            $where[] = $this->getEvidenceSourceCondition($filters['evidenceSource']);
        }

        // The software vendor's by where they stand (VendorReview::getState()); 'none' leaves them out
        if (!empty($filters['vendor'])) {
            $sent = "(r.`vendor_review` = 'sent' OR (r.`vendor_review` IS NULL AND r.`relayed_at` IS NOT NULL))";

            // Compared as PHP compares loosely, as the callers always had it: TRUE reads as 'none'
            switch ($filters['vendor']) {
                case 'none':
                    $where[] = "r.`stakeholder` <> 'vendor'";
                    break;
                case VendorReview::PENDING:
                    $where[] = "r.`stakeholder` = 'vendor' AND (r.`vendor_review` = 'pending' OR (r.`vendor_review` IS NULL AND r.`relayed_at` IS NULL)) AND r.`status` IN (:fVendorStatuses)";
                    $params['fVendorStatuses'] = Recommendations::ACTIVE_STATUSES;
                    break;
                case VendorReview::SENT:
                    $where[] = "r.`stakeholder` = 'vendor' AND " . $sent;
                    break;
                case VendorReview::DISMISSED:
                    $where[] = "r.`stakeholder` = 'vendor' AND r.`vendor_review` = 'dismissed'";
                    break;
                default:
                    $where[] = "r.`stakeholder` = 'vendor'";
            }
        }

        $rows = $this->database->getRows('
        SELECT r.*,
            (SELECT COUNT(*) FROM `#__cbx_chat_recommendation_evidence` e WHERE e.`recommendation_id` = r.`id`) AS `evidenceCount`,
            (SELECT COUNT(*) FROM `#__cbx_chat_recommendation_notes` n WHERE n.`recommendation_id` = r.`id`) AS `noteCount`,
            (SELECT e2.`quote` FROM `#__cbx_chat_recommendation_evidence` e2 WHERE e2.`recommendation_id` = r.`id` AND e2.`quote` IS NOT NULL AND e2.`quote` <> \'\' ORDER BY e2.`created_at` DESC, e2.`id` DESC LIMIT 1) AS `quote`
        FROM `#__cbx_chat_recommendations` r
        WHERE ' . implode(' AND ', $where) . "
        ORDER BY FIELD(r.`status`, 'ready_for_review', 'open', 'in_progress', 'completed', 'dismissed'), r.`ratio` DESC, r.`effect` DESC, r.`id` DESC
        LIMIT 500", $params);

        return $this->recommendations->toRecords($rows);
    }

    /**
     * The SQL condition, on the table alias r, for recommendations whose evidence came from humans, from agents
     * or from both.
     */
    protected function getEvidenceSourceCondition(mixed $source): string
    {
        return (string) ConfigboxAgentJournalHelper::getRecommendationCondition(\is_scalar($source) ? (string) $source : '', 'r.');
    }
}
