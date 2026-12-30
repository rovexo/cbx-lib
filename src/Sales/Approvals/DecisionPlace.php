<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Access\Website\StaffAtWork;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;
use Throwable;

/**
 * Where a decision is made, and who is recorded as its decider.
 *
 * In the back office - its screens: Account requests, a company's or an order's page, System accesses - the
 * decider is the back-office user: on Magento an admin user, with ids of its own. Anywhere else (the
 * storefront's Approvals page, the REST API, somebody acted for) it is the website account. The place is
 * stored with the decision, so the decider's name is looked up among the right accounts (DeciderNames).
 */
class DecisionPlace
{
    /** Kind => the table and the column that keep where its decisions were made */
    protected const COLUMNS = [
        ApprovalTypes::SALES_PARTNER => ['#__cbx_company_user', 'decided_in_back_office'],
        ApprovalTypes::DIRECT_CUSTOMER => ['#__cbx_company_user', 'decided_in_back_office'],
        ApprovalTypes::COMPANY_CHANGE => ['#__cbx_company_change_request', 'decided_in_back_office'],
        ApprovalTypes::AGENT_USE => ['#__cbx_agent_request', 'decided_in_back_office'],
        ApprovalTypes::MACHINE_ACCESS => ['#__cbx_machine_access', 'decided_in_back_office'],
        ApprovalTypes::AGENT_ORDER => ['#__cbx_quote', 'store_approval_decided_in_back_office'],
    ];

    public function __construct(
        protected ActingAccount $acting,
        protected ApprovalHost $host,
        protected BackOfficeAccounts $backOffice,
        protected SchemaReader $schema,
        protected Database $database,
        protected StaffAtWork $staff
    ) {
    }

    /**
     * @return bool Whether a decision of this request is made in the back office
     */
    #[LegacyName('ConfigboxApprovals::decidesInBackOffice')]
    public function isBackOffice(): bool
    {
        if ($this->acting->isActingForSomebody()) {
            return false;
        }

        // Somebody of the staff who signed in on the website decides as in the back office
        if ($this->staff->isWorking()) {
            return true;
        }

        try {
            return $this->host->isBackOffice();
        } catch (Throwable) {
            // No area in this request (Magento's console before an area is set): not the back office
            return false;
        }
    }

    /**
     * @return int The id a decision of this request records as its decider: the back-office user in the back
     *             office, the website account anywhere else
     */
    #[LegacyName('ConfigboxApprovals::getDeciderUserId')]
    public function getDeciderId(): int
    {
        return $this->isBackOffice() ? $this->backOffice->getCurrentUserId() : (int) $this->acting->getId();
    }

    /**
     * @return bool Whether getDeciderId() is the number of a user of a back office with users of its own, not of an account
     *              of the website
     */
    public function isOwnBackOfficeUser(): bool
    {
        return $this->isBackOffice() && $this->backOffice->areSeparate();
    }

    /**
     * Records where the decision of an approval was made, right after its decider's id was written. Every
     * decision writes it, so a request that was asked again and decided anew never keeps the earlier one's.
     *
     * @param int $id      The approval's id
     * @param int $orderId For an order an AI agent placed: the order the approval made (0 for none)
     */
    #[LegacyName('ConfigboxApprovals::recordWhereDecided')]
    public function record(string $type, int $id, bool $inBackOffice, int $orderId = 0): void
    {
        $column = $this->getColumns()[$type] ?? null;

        if ($column === null) {
            return;
        }

        $targets = [[$column[0], $column[1], $id]];

        if ($type === ApprovalTypes::AGENT_ORDER && $orderId) {
            $targets[] = ['#__cbx_order', 'store_approval_decided_in_back_office', $orderId];
        }

        foreach ($targets as [$table, $name, $recordId]) {
            // Not every install has the column yet while its migrations are still running (3.8.710)
            if (!$recordId || !$this->schema->hasColumn($table, $name)) {
                continue;
            }

            $this->database->run('UPDATE `' . $table . '` SET `' . $name . '` = :marker WHERE `id` = :id', ['marker' => $inBackOffice ? 1 : 0, 'id' => $recordId]);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}> Kind => table and column; a kind of your own that
     *                                                    keeps the place gets its entry here
     */
    protected function getColumns(): array
    {
        return self::COLUMNS;
    }
}
