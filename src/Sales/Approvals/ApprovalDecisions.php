<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use ConfigboxApprovalDecidedException;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Deciding one approval - from whichever surface. The ONE way a decision is made: the storefront's Approvals
 * page, the back office's Account requests screen, the company record's change panel, the agent order queue,
 * the quote's price panel and the quote page in the customer area all end here.
 *
 * WHAT IS REFUSED, in this order:
 *
 * 1. A kind there is none of: not yours.
 * 2. Declining a kind that has no "decline" among its decisions.
 * 3. An approval that is not there (any more).
 * 4. FIRST DECISION WINS. The approval is read again under a database lock of its own; one that no longer
 *    waits is refused with who decided and when (ConfigboxApprovalDecidedException). Two people clicking at
 *    once: the first decides, the second is told "already decided by X at T".
 * 5. A person who may not decide it (ApprovalBlockers) - left out only for decideAsAuthorisedCaller().
 *
 * Then the kind's own decision runs (KindDecisions) and the decision is logged.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\ApprovalDecisions`.
 */
class ApprovalDecisions
{
    public function __construct(
        protected ApprovalKinds $kinds,
        protected ApprovalLocks $locks,
        protected ApprovalRecords $records,
        protected ApprovalStates $states,
        protected ApprovalBlockers $blockers,
        protected KindDecisions $kindDecisions,
        protected ActingAccount $acting
    ) {
    }

    /**
     * @param string                  $note    For the person who asked (where the kind has a message)
     * @param array<array-key, mixed> $options What the kind needs beyond yes or no:
     *                                         sales_partner   mode (existing | new), existing_partner_id, company_name, regional_sales_manager_id
     *                                         direct_customer mode (existing | new), existing_partner_id (the company), company_name, customer_group_id
     *                                         price_release   unit_prices (line id => unit net), valid_until, reason
     *                                         company_order   party_id (who decides, default the signed-in buyer), via_connection (a customer's own agent decides)
     * @return array{approved: bool, orderId: int, companyId: int, record: mixed} record: what the kind's service answered
     * @throws ConfigboxApprovalDecidedException when somebody decided first
     * @throws KenedoValidationException when the person may not, or what was asked is not possible
     */
    #[LegacyName('ConfigboxApprovals::decide')]
    public function decide(string $type, int $id, bool $approve, string $note = '', array $options = []): array
    {
        return $this->decideUnderLock($type, $id, $approve, $note, $options, true);
    }

    /**
     * Decides one approval for a caller that is authorised by other means - the REST API, whose token scope is
     * checked before the action runs and which has no person to check permissions for. The same lock and the
     * same "first decision wins" as decide(); only the person's permission check is left out.
     *
     * @param array<array-key, mixed> $options As decide()
     * @return array{approved: bool, orderId: int, companyId: int, record: mixed}
     * @throws ConfigboxApprovalDecidedException when somebody decided first
     * @throws KenedoValidationException when what was asked is not possible
     */
    #[LegacyName('ConfigboxApprovals::decideAsAuthorisedCaller')]
    public function decideAsAuthorisedCaller(string $type, int $id, bool $approve, string $note = '', array $options = []): array
    {
        return $this->decideUnderLock($type, $id, $approve, $note, $options, false);
    }

    /**
     * @param array<array-key, mixed> $options
     * @param bool                    $checkPerson Whether the acting person's permission is checked
     * @return array{approved: bool, orderId: int, companyId: int, record: mixed}
     */
    protected function decideUnderLock(string $type, int $id, bool $approve, string $note, array $options, bool $checkPerson): array
    {
        $definition = $this->kinds->get($type);

        if ($definition === null) {
            throw new KenedoValidationException(KText::_('APPROVALS_NOT_YOURS', 'This approval is not yours to give.'));
        }

        if (!$approve && !\in_array('decline', $definition['decisions'], true)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
        }

        $lock = 'cbx_approval_' . $type . '_' . $id;
        $locked = $this->locks->take($lock);

        try {
            $row = $this->records->get($type, $id);

            if ($row === null) {
                throw new KenedoValidationException(KText::_('APPROVALS_NOT_FOUND', 'This approval is not there any more.'));
            }

            $state = $this->states->getOf($type, $row);

            if (!(new Row(\get_object_vars($state)))->raw('pending')) {
                throw new ConfigboxApprovalDecidedException($state);
            }

            $blocker = $checkPerson ? $this->blockers->getFor($type, $row) : '';

            if ($blocker !== '') {
                throw new KenedoValidationException($blocker);
            }

            $result = $this->kindDecisions->run($type, $row, $approve, \trim($note), $options);

            KLog::log('Approval ' . $type . ' ' . $id . ' ' . ($approve ? 'approved' : 'declined') . ' by user ' . (int) $this->acting->getId() . '.', 'debug');

            return $result;
        } finally {
            if ($locked) {
                $this->locks->release($lock);
            }
        }
    }
}
