<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * Who may see and do what with the recommendations.
 *
 * TWO MODES (RecommendationPeople::isSupervised()):
 *   supervised  New recommendations go to the supervisor only. They dismiss or hand out, with a deadline. The
 *               assignee works on it (in progress, ready for review, notes); the supervisor completes it or sends
 *               it back.
 *   direct      Each recommendation goes to its audience's recipients. They take it (hand it to themselves or to
 *               anybody), dismiss it, set the status, add notes and complete it.
 *
 * Everything: the command line, a token of the API without a person, a Super User, and whoever has
 * the permission for the conversations. A regional sales manager never by the permission - only by being named
 * (supervisor, recipient, assignee).
 *
 * Every method asks about the account that acts (RecommendationActor) unless it is given one.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationPermissions`.
 */
class RecommendationPermissions
{
    public function __construct(
        protected Runtime $runtime,
        protected RecommendationActor $actor,
        protected RecommendationPeople $people,
        protected Database $database,
        protected VendorReview $vendorReview,
        protected VendorRelay $vendorRelay,
        protected AccessCheck $access
    ) {
    }

    /**
     * @return bool Whether the account sees and works on every recommendation: Conversations on manage
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::isAdmin')]
    public function isAdmin(?int $userId = null): bool
    {
        return $this->has('conversations:manage', $userId);
    }

    /**
     * @return bool Whether the account sees every recommendation: Conversations on view
     */
    public function seesAll(?int $userId = null): bool
    {
        return $this->has('conversations:view', $userId);
    }

    protected function has(string $permission, ?int $userId): bool
    {
        if ($userId === null && !$this->actor->isActingAsAccount() && ($this->actor->isApiToken() || $this->runtime->isTrusted())) {
            return true;
        }

        $userId ??= $this->actor->getUserId();

        return $userId > 0 && $this->access->mayAccount($userId, $permission);
    }

    /**
     * @return bool Whether the account is the supervisor while supervision is on
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::isSupervisor')]
    public function isSupervisor(?int $userId = null): bool
    {
        $userId ??= $this->actor->getUserId();

        return $userId > 0 && $this->people->isSupervised() && $userId === $this->people->getSupervisorId();
    }

    /**
     * @return bool Whether the account reviews what goes to the software vendor
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::isVendorReviewer')]
    public function isVendorReviewer(?int $userId = null): bool
    {
        $userId ??= $this->actor->getUserId();

        return $userId > 0 && $userId === $this->people->getVendorReviewerId();
    }

    /**
     * The list opens for whoever has something on it: admins, the supervisor, the vendor reviewer, recipients (in
     * direct mode; in supervised mode only what is assigned to them), assignees and the people who wrote
     * recommendations.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::maySeeList')]
    public function maySeeList(?int $userId = null): bool
    {
        if ($this->seesAll($userId)) {
            return true;
        }

        $userId ??= $this->actor->getUserId();

        if ($userId === 0) {
            return false;
        }

        if ($this->isSupervisor($userId) || $this->isVendorReviewer($userId)) {
            return true;
        }

        if (!$this->people->isSupervised() && $this->people->getAudiencesOf($userId)) {
            return true;
        }

        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_chat_recommendations` WHERE `assigned_to_id` = :a OR `created_by_id` = :c',
            ['a' => $userId, 'c' => $userId]
        ) > 0;
    }

    /**
     * The SQL condition, on the table alias r, for the recommendations an account sees.
     *
     * @return array{0: string, 1: array<string, int|list<string>>} The condition and the values of its placeholders
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getVisibilityCondition')]
    public function getVisibilityCondition(?int $userId = null): array
    {
        if ($this->seesAll($userId)) {
            return ['1 = 1', []];
        }

        $userId ??= $this->actor->getUserId();

        if ($userId === 0) {
            return ['1 = 0', []];
        }

        if ($this->isSupervisor($userId)) {
            return ['1 = 1', []];
        }

        $parts = ['r.`assigned_to_id` = :visUser', 'r.`created_by_id` = :visCreator'];
        $params = ['visUser' => $userId, 'visCreator' => $userId];

        if (!$this->people->isSupervised()) {
            $audiences = $this->people->getAudiencesOf($userId);
            if ($audiences) {
                $parts[] = 'r.`stakeholder` IN (:visAudiences)';
                $params['visAudiences'] = $audiences;
            }
        }

        if ($this->isVendorReviewer($userId)) {
            $parts[] = "r.`stakeholder` = 'vendor'";
        }

        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * @param object $rec A recommendation: `assigned_to_id`, `created_by_id` and `stakeholder` are read
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::maySee')]
    public function maySee(object $rec, ?int $userId = null): bool
    {
        if ($this->seesAll($userId)) {
            return true;
        }

        $userId ??= $this->actor->getUserId();

        if ($userId === 0) {
            return false;
        }

        if ($this->isSupervisor($userId)) {
            return true;
        }

        $row = new Row(get_object_vars($rec));

        if ($row->int('assigned_to_id') === $userId || $row->int('created_by_id') === $userId) {
            return true;
        }

        if ($row->raw('stakeholder') === RecommendationPeople::AUDIENCE_VENDOR && $this->isVendorReviewer($userId)) {
            return true;
        }

        return !$this->people->isSupervised() && \in_array($row->string('stakeholder'), $this->people->getAudiencesOf($userId), true);
    }

    /**
     * Hands out, sets the deadline, dismisses, completes, reopens: the supervisor (or in direct mode the
     * audience's recipients and the assignee), and admins. The software vendor's: who reviews them.
     *
     * @param object $rec A recommendation: `assigned_to_id`, `created_by_id` and `stakeholder` are read
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::mayManage')]
    public function mayManage(object $rec, ?int $userId = null): bool
    {
        if ($this->isAdmin($userId)) {
            return true;
        }

        $userId ??= $this->actor->getUserId();

        if ($userId === 0) {
            return false;
        }

        if ($this->isSupervisor($userId)) {
            return true;
        }

        $row = new Row(get_object_vars($rec));

        if ($row->raw('stakeholder') === RecommendationPeople::AUDIENCE_VENDOR) {
            return $this->isVendorReviewer($userId);
        }

        if ($this->people->isSupervised()) {
            // Who wrote one by hand manages it like the supervisor would
            return $row->int('created_by_id') === $userId;
        }

        return $row->int('assigned_to_id') === $userId
            || $row->int('created_by_id') === $userId
            || \in_array($row->string('stakeholder'), $this->people->getAudiencesOf($userId), true);
    }

    /**
     * Works on it - in progress, ready for review, notes: who manages it, and the assignee.
     *
     * @param object $rec A recommendation: `assigned_to_id`, `created_by_id` and `stakeholder` are read
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::mayWork')]
    public function mayWork(object $rec, ?int $userId = null): bool
    {
        if ($this->mayManage($rec, $userId)) {
            return true;
        }

        $userId ??= $this->actor->getUserId();

        return $userId > 0 && (new Row(get_object_vars($rec)))->int('assigned_to_id') === $userId;
    }

    /**
     * Writes recommendations of their own: admins, the supervisor, and in direct mode the recipients.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::mayCreate')]
    public function mayCreate(?int $userId = null): bool
    {
        if ($this->isAdmin($userId) || $this->isSupervisor($userId)) {
            return true;
        }

        $userId ??= $this->actor->getUserId();

        return $userId > 0 && !$this->people->isSupervised() && (bool) $this->people->getAudiencesOf($userId);
    }

    /**
     * The statuses an account may set on a recommendation now, in the order of the workflow.
     *
     * @param object $rec A recommendation: `status`, `stakeholder`, `vendor_review`, `assigned_to_id` and
     *                    `created_by_id` are read
     * @return list<string>
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getAllowedStatuses')]
    public function getAllowedStatuses(object $rec, ?int $userId = null): array
    {
        $out = [];
        $manage = $this->mayManage($rec, $userId);
        $work = $this->mayWork($rec, $userId);
        $row = new Row(get_object_vars($rec));
        $current = $row->raw('status');
        $isActive = \in_array($current, Recommendations::ACTIVE_STATUSES, true);

        // Completed or dismissed: it can only be reopened - by who manages it
        if (!\in_array($row->string('status'), Recommendations::ACTIVE_STATUSES, true)) {
            return $manage ? [Recommendations::STATUS_OPEN] : [];
        }

        // The software vendor's are not worked on here: they are sent (which completes them) or kept back. While
        // one waits for its review, Send and Keep it back are the only ways out
        if ($row->raw('stakeholder') === RecommendationPeople::AUDIENCE_VENDOR) {
            if ($this->vendorReview->isAwaited($rec) && !$this->vendorRelay->isAutomatic()) {
                return [];
            }

            return $manage ? [Recommendations::STATUS_COMPLETED, Recommendations::STATUS_DISMISSED] : [];
        }

        foreach (Recommendations::STATUSES as $status) {
            if ($status === $current) {
                continue;
            }

            $ok = match ($status) {
                // Reopening is the manager's; the assignee may put it back to open while working
                Recommendations::STATUS_OPEN => $manage || ($work && $isActive),
                Recommendations::STATUS_IN_PROGRESS, Recommendations::STATUS_REVIEW => $work && ($manage || $isActive),
                Recommendations::STATUS_COMPLETED, Recommendations::STATUS_DISMISSED => $manage,
            };

            if ($ok) {
                $out[] = $status;
            }
        }

        return $out;
    }
}
