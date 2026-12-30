<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KenedoObject;
use Rovexo\CbxCore\Agents\Access\AccessRequestRecords;
use Rovexo\CbxCore\Customer\AccountRequests\AccountRequestKinds;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeRequests;
use Rovexo\CbxCore\Customer\Partners\PartnerEmployees;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * One approval as its kind keeps it, read fresh from the database.
 *
 * An account request is one kind or the other: the id of a company account request is no sales partner
 * request, and the other way round. A quote (an AI agent's order, one waiting for prices, an order above a
 * limit) comes with the names the approval shows - its customer, its author and who asked - whatever state it
 * is in: the kind does not narrow it, ApprovalStates says whether it waits.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\ApprovalRecords`.
 */
class ApprovalRecords
{
    public function __construct(
        protected PartnerEmployees $employees,
        protected AccountRequestKinds $requestKinds,
        protected CompanyChangeRequests $changeRequests,
        protected AccessRequestRecords $agentRequests,
        protected MachineAccessModule $machineAccess,
        protected SchemaReader $schema,
        protected Database $database
    ) {
    }

    /**
     * @return object|null Null when there is none of the id, and for a kind there is none of
     */
    #[LegacyName('ConfigboxApprovals::getRow')]
    public function get(string $type, int $id): ?object
    {
        switch ($type) {
            case ApprovalTypes::SALES_PARTNER:
            case ApprovalTypes::DIRECT_CUSTOMER:
                $row = $this->employees->get($id);

                return ($row !== null && $this->requestKinds->getTypeOf($row) === $type) ? $row : null;

            case ApprovalTypes::COMPANY_CHANGE:
                return $this->changeRequests->get($id);

            case ApprovalTypes::AGENT_USE:
                return $this->agentRequests->get($id);

            case ApprovalTypes::MACHINE_ACCESS:
                return $this->machineAccess->isInstalled() ? $this->machineAccess->get($id) : null;

            case ApprovalTypes::AGENT_ORDER:
            case ApprovalTypes::PRICE_RELEASE:
            case ApprovalTypes::COMPANY_ORDER:
                return $this->getQuote($id, ($type === ApprovalTypes::COMPANY_ORDER) ? 'COALESCE(d.`approval_requested_by_party_id`, d.`author_party_id`)' : 'd.`author_party_id`');
        }

        return null;
    }

    /**
     * With the names an approval shows, as the lists of waiting quotes have them. Without them the page's
     * history had no customer - and on Magento, where a warning is an error, no page.
     *
     * @param string $requester The column (or expression) of the party that asked, on the quote's alias d
     * @return KenedoObject|null The quote, its whole numbers and its FLOAT columns as numbers
     */
    protected function getQuote(int $quoteId, string $requester): ?KenedoObject
    {
        $row = $this->database->getRow(
            'SELECT d.*, c.`display_name` AS `customer_name`, a.`display_name` AS `author_name`, r.`display_name` AS `requested_by_name`
            FROM `#__cbx_quote` AS d
            LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
            LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
            LEFT JOIN `#__cbx_party` AS r ON r.`id` = ' . $requester . '
            WHERE d.`id` = ?',
            [$quoteId]
        );

        return ($row !== null) ? new KenedoObject($this->withNumbers($row)) : null;
    }

    /**
     * A quote read by its id always had its numbers as numbers (the rows of the waiting lists have texts): the
     * columns of whole numbers and the FLOAT and DOUBLE ones. A DECIMAL (the totals) and a date stay text.
     *
     * @param array<string, string|null> $row
     * @return array<string, mixed>
     */
    protected function withNumbers(array $row): array
    {
        $quote = $row;

        foreach ($this->schema->getColumns('#__cbx_quote') as $name => $column) {
            $value = $row[$name] ?? null;

            if ($value === null) {
                continue;
            }

            $kind = \strtolower((new Row(\get_object_vars($column)))->string('Type'));

            if (\preg_match('/^(tinyint|smallint|mediumint|int|bigint|year)\b/', $kind)) {
                $quote[$name] = (int) $value;
            } elseif (\preg_match('/^(float|double)\b/', $kind)) {
                $quote[$name] = (float) $value;
            }
        }

        return $quote;
    }
}
