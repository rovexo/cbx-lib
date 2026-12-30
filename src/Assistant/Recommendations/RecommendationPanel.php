<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What the dashboard's panel and the head of the list show an account: how many recommendations wait for them,
 * and the ones that need them most.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationPanel`.
 */
class RecommendationPanel
{
    public function __construct(
        protected Database $database,
        protected RecommendationPermissions $permissions,
        protected RecommendationActor $actor,
        protected RecommendationPeople $people,
        protected RecommendationTimes $times,
        protected Recommendations $recommendations
    ) {
    }

    /**
     * The counts for one account.
     *
     * @param int|null $userId Null: who acts
     * @return array{mine: array<string, int>, overdueMine: int, review: int, newForSupervisor: int, overdueAll: int, vendorPending: int, audience: int, total: int, supervisor: bool, vendorReviewer: bool}
     *         mine: status => how many of that status are handed to the account
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getSummary')]
    public function getSummary(?int $userId = null): array
    {
        $userId ??= $this->actor->getUserId();
        $today = $this->times->today();

        $out = ['mine' => array_fill_keys(Recommendations::ACTIVE_STATUSES, 0), 'overdueMine' => 0, 'review' => 0, 'newForSupervisor' => 0,
            'overdueAll' => 0, 'vendorPending' => 0, 'audience' => 0, 'total' => 0, 'supervisor' => false, 'vendorReviewer' => false];

        if ($userId === 0) {
            return $out;
        }

        $rows = $this->database->getRows('
        SELECT `status`, COUNT(*) AS n, SUM(`deadline` IS NOT NULL AND `deadline` < :today) AS overdue
        FROM `#__cbx_chat_recommendations`
        WHERE `assigned_to_id` = :user AND `status` IN (:statuses)
        GROUP BY `status`', ['today' => $today, 'user' => $userId, 'statuses' => Recommendations::ACTIVE_STATUSES]);

        foreach ($rows as $row) {
            $out['mine'][(string) $row['status']] = (int) $row['n'];
            $out['overdueMine'] += (int) $row['overdue'];
        }

        $manager = $this->permissions->isSupervisor($userId) || $this->permissions->isAdmin($userId);
        $out['supervisor'] = $this->permissions->isSupervisor($userId);

        if ($manager) {
            $row = $this->database->getRow("
            SELECT
                SUM(`status` = 'ready_for_review') AS review,
                SUM(`status` = 'open' AND `assigned_to_id` IS NULL AND `stakeholder` <> 'vendor') AS fresh,
                SUM(`status` IN (:statuses) AND `deadline` IS NOT NULL AND `deadline` < :today) AS overdue
            FROM `#__cbx_chat_recommendations`", ['statuses' => Recommendations::ACTIVE_STATUSES, 'today' => $today]) ?? [];

            $out['review'] = (int) ($row['review'] ?? 0);
            $out['newForSupervisor'] = (int) ($row['fresh'] ?? 0);
            $out['overdueAll'] = (int) ($row['overdue'] ?? 0);
        } elseif (!$this->people->isSupervised()) {
            $audiences = $this->people->getAudiencesOf($userId);

            if ($audiences) {
                $out['audience'] = (int) $this->database->getValue("
                SELECT COUNT(*) FROM `#__cbx_chat_recommendations`
                WHERE `stakeholder` IN (:audiences) AND `status` = 'open' AND `assigned_to_id` IS NULL", ['audiences' => $audiences]);
            }
        }

        // What a person wrote and handed out comes back to them for review in either mode
        if (!$manager) {
            $out['review'] = (int) $this->database->getValue(
                "SELECT COUNT(*) FROM `#__cbx_chat_recommendations` WHERE `created_by_id` = :user AND `status` = 'ready_for_review' AND (`assigned_to_id` IS NULL OR `assigned_to_id` <> :user2)",
                ['user' => $userId, 'user2' => $userId]
            );
        }

        if ($this->permissions->isVendorReviewer($userId) || $manager) {
            $out['vendorReviewer'] = $this->permissions->isVendorReviewer($userId);
            $out['vendorPending'] = (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_chat_recommendations` WHERE `stakeholder` = 'vendor' AND `vendor_review` = 'pending' AND `status` IN ('open', 'in_progress', 'ready_for_review')");
        }

        $out['total'] = array_sum($out['mine']) + $out['review'] + $out['newForSupervisor'] + $out['audience'] + $out['vendorPending'];

        return $out;
    }

    /**
     * The recommendations the panel lists for an account: theirs that need them, those past their deadline first.
     *
     * @param int|null $userId Null: who acts
     * @return list<KenedoObject>
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getPanelItems')]
    public function getItems(?int $userId = null, int $limit = 6): array
    {
        $userId ??= $this->actor->getUserId();

        if ($userId === 0) {
            return [];
        }

        $parts = ['(r.`assigned_to_id` = :u1 AND r.`status` IN (:active))'];
        $params = ['u1' => $userId, 'active' => Recommendations::ACTIVE_STATUSES];

        // The supervisor - and who stands in for them (Super Users, the permission) - sees what waits for them
        if ($this->permissions->isSupervisor($userId) || $this->permissions->isAdmin($userId)) {
            $parts[] = "r.`status` = 'ready_for_review'";
            $parts[] = "(r.`status` = 'open' AND r.`assigned_to_id` IS NULL AND r.`stakeholder` <> 'vendor')";
        } else {
            $parts[] = "(r.`created_by_id` = :u2 AND r.`status` = 'ready_for_review')";
            $params['u2'] = $userId;
            if (!$this->people->isSupervised() && ($audiences = $this->people->getAudiencesOf($userId))) {
                $parts[] = "(r.`stakeholder` IN (:audiences) AND r.`status` = 'open' AND r.`assigned_to_id` IS NULL)";
                $params['audiences'] = $audiences;
            }
        }

        if ($this->permissions->isVendorReviewer($userId)) {
            $parts[] = "(r.`stakeholder` = 'vendor' AND r.`vendor_review` = 'pending' AND r.`status` IN (:active2))";
            $params['active2'] = Recommendations::ACTIVE_STATUSES;
        }

        $rows = $this->database->getRows('
        SELECT r.* FROM `#__cbx_chat_recommendations` r
        WHERE ' . implode(' OR ', $parts) . "
        ORDER BY (r.`deadline` IS NOT NULL AND r.`deadline` < :today) DESC, r.`status` = 'ready_for_review' DESC, r.`deadline` IS NULL, r.`deadline` ASC, r.`ratio` DESC, r.`id` DESC
        LIMIT " . $limit, $params + ['today' => $this->times->today()]);

        return $this->recommendations->toRecords($rows);
    }
}
