<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRoles;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use stdClass;

/**
 * What was decided lately, for the person of the request.
 *
 * WHO SEES WHAT:
 *
 * - Whoever decides the store's approvals (StoreDeciders) and is an account: everything anybody decided.
 * - A regional sales manager among them: only what they decided themselves. (A quote released by a
 *   back-office user of its own is nobody's among the website accounts.)
 * - An approver or administrator of a customer's company: the decided orders of the company they may see.
 * - Anybody else: nothing.
 *
 * A record that is not there any more is left out.
 */
class ApprovalHistory
{
    /** What a history row is called => its kind (an account request says its own) */
    protected const KINDS = [
        'change' => ApprovalTypes::COMPANY_CHANGE,
        'agent' => ApprovalTypes::AGENT_USE,
        'agent_order' => ApprovalTypes::AGENT_ORDER,
        'release' => ApprovalTypes::PRICE_RELEASE,
        'decline' => ApprovalTypes::PRICE_RELEASE,
        'company_order' => ApprovalTypes::COMPANY_ORDER,
    ];

    public function __construct(
        protected ApprovalKinds $kinds,
        protected DecisionPlace $place,
        protected StoreDeciders $deciders,
        protected RegionalManagers $managers,
        protected RequestParty $party,
        protected Memberships $memberships,
        protected StoreQuotes $quotes,
        protected ApprovalRecords $records,
        protected ApprovalItems $items,
        protected DeciderNames $names,
        protected RecordLinks $links,
        protected SchemaReader $schema,
        protected Database $database
    ) {
    }

    /**
     * @param int $limit 1 to 100
     * @return list<object> The newest first: type, typeLabel, title, subtitle, outcome (approved | declined |
     *                      returned), decidedAt, decidedBy, link, backOfficeLink
     */
    #[LegacyName('ConfigboxApprovals::getHistory')]
    public function getLatest(int $limit = 20): array
    {
        $limit = \max(1, \min(100, $limit));
        $history = [];
        $kinds = $this->kinds->getAll();
        $accountId = $this->place->getDeciderId();

        if ($this->deciders->mayDecide() && $accountId) {
            foreach ($this->getStoreQueries($this->managers->isRestricted() ? $accountId : 0) as [$sql, $table, $column]) {
                if (!$this->schema->hasColumn($table, $column)) {
                    continue;
                }

                foreach ($this->database->getRows($sql . ' ORDER BY `decided_at` DESC LIMIT ' . $limit) as $row) {
                    $entry = $this->toEntry(new Row($row), $kinds);

                    if ($entry !== null) {
                        $history[] = $entry;
                    }
                }
            }
        }

        // A company's approvers: the company's decided orders
        $partyId = (int) $this->party->getId();
        $membership = $partyId ? $this->memberships->getOf($partyId) : null;

        if ($membership !== null && \in_array((new Row(\get_object_vars($membership)))->raw('role'), [MemberRoles::APPROVER, MemberRoles::ADMIN], true)) {
            $rows = $this->database->getRows(
                "SELECT 'company_order' AS `kind`, `id`, '' AS `request_type`, `approval_status` AS `status`, `approval_decided_at` AS `decided_at`, `approval_decided_by_party_id` AS `decider`
                FROM `#__cbx_quote` WHERE `approval_decided_at` IS NOT NULL AND " . $this->quotes->getVisibilityCondition($partyId) . '
                ORDER BY `approval_decided_at` DESC LIMIT ' . $limit
            );

            foreach ($rows as $row) {
                $entry = $this->toEntry(new Row($row), $kinds);

                if ($entry !== null) {
                    $history[] = $entry;
                }
            }
        }

        \usort($history, static function (object $a, object $b): int {
            return \strcmp((new Row(\get_object_vars($b)))->string('decidedAt'), (new Row(\get_object_vars($a)))->string('decidedAt'));
        });

        return \array_slice($history, 0, $limit);
    }

    /**
     * The store's decisions, one statement per table they are kept in.
     *
     * @param int $onlyByAccountId A regional sales manager: what this account decided itself; 0 for everybody's
     * @return list<array{0: string, 1: string, 2: string}> The statement (without order and limit), its table
     *                                                      and the column that says when it was decided
     */
    protected function getStoreQueries(int $onlyByAccountId): array
    {
        $who = static function (string $column) use ($onlyByAccountId): string {
            return $onlyByAccountId ? ' AND ' . $column . ' = ' . $onlyByAccountId : '';
        };
        // The number of a back-office user and of a website account may be the same: only answers of the kind that asks
        $isStaff = $this->place->isOwnBackOfficeUser();
        $answered = static fn (string $what): string => $isStaff
            ? 'IF(`' . $what . '_in_back_office` = 1, `' . $what . '_by_user_id`, 0)'
            : 'IF(`' . $what . '_in_back_office` = 1, 0, `' . $what . '_by_user_id`)';
        // Where it was decided (3.8.710; the release's since 3.8.570): NULL where the column is not there yet
        $where = function (string $table, string $column): string {
            return $this->schema->hasColumn($table, $column) ? '`' . $column . '`' : 'NULL';
        };

        return [
            ["SELECT 'request' AS `kind`, `id`, `request_type`, `status`, `decided_at`, `decided_by_user_id` AS `decider`, " . $where('#__cbx_company_user', 'decided_in_back_office') . " AS `in_back_office` FROM `#__cbx_company_user` WHERE `decided_at` IS NOT NULL AND `status` IN ('approved', 'rejected')" . $who('`decided_by_user_id`'), '#__cbx_company_user', 'decided_at'],
            ["SELECT 'change' AS `kind`, `id`, '' AS `request_type`, `status`, `decided_at`, `decided_by_user_id` AS `decider`, " . $where('#__cbx_company_change_request', 'decided_in_back_office') . " AS `in_back_office` FROM `#__cbx_company_change_request` WHERE `decided_at` IS NOT NULL AND `status` IN ('applied', 'declined')" . $who('`decided_by_user_id`'), '#__cbx_company_change_request', 'decided_at'],
            ["SELECT 'agent' AS `kind`, `id`, '' AS `request_type`, `status`, `decided_at`, `decided_by_user_id` AS `decider`, " . $where('#__cbx_agent_request', 'decided_in_back_office') . ' AS `in_back_office` FROM `#__cbx_agent_request` WHERE `decided_at` IS NOT NULL' . $who('`decided_by_user_id`'), '#__cbx_agent_request', 'decided_at'],
            ["SELECT 'agent_order' AS `kind`, `id`, '' AS `request_type`, `store_approval_status` AS `status`, `store_approval_decided_at` AS `decided_at`, `store_approval_decided_by_user_id` AS `decider`, " . $where('#__cbx_quote', 'store_approval_decided_in_back_office') . ' AS `in_back_office` FROM `#__cbx_quote` WHERE `store_approval_decided_at` IS NOT NULL' . $who('`store_approval_decided_by_user_id`'), '#__cbx_quote', 'store_approval_decided_at'],
            ["SELECT 'decline' AS `kind`, `id`, '' AS `request_type`, `status`, `declined_at` AS `decided_at`, `declined_by_user_id` AS `decider`, " . $where('#__cbx_quote', 'declined_in_back_office') . " AS `in_back_office` FROM `#__cbx_quote` WHERE `declined_at` IS NOT NULL AND `status` IN ('" . StoreQuotes::DECLINE_FINAL . "', '" . StoreQuotes::DECLINE_RETURN . "')" . $who($answered('declined')), '#__cbx_quote', 'declined_at'],
            ["SELECT 'release' AS `kind`, `id`, '' AS `request_type`, 'approved' AS `status`, `released_at` AS `decided_at`, `released_by_user_id` AS `decider`, " . $where('#__cbx_quote', 'released_in_back_office') . " AS `in_back_office` FROM `#__cbx_quote` WHERE `released_at` IS NOT NULL AND `status` <> '" . StoreQuotes::DECLINE_FINAL . "'" . $who($answered('released')), '#__cbx_quote', 'released_at'],
        ];
    }

    /**
     * @param Row                  $row   kind, id, request_type, status, decided_at, decider, in_back_office
     *                                    (whether decider is a back-office user)
     * @param array<string, mixed> $kinds ApprovalKinds::getAll()
     */
    protected function toEntry(Row $row, array $kinds): ?object
    {
        $type = $this->getKindOf($row);
        $record = ($type !== null) ? $this->records->get($type, $row->int('id')) : null;

        if ($type === null || $record === null) {
            return null;
        }

        $item = new Row(\get_object_vars($this->items->getFor($type, $record)));
        $definition = $kinds[$type] ?? null;
        $status = $row->string('status');

        $entry = new stdClass();
        $entry->type = $type;
        $entry->typeLabel = \is_array($definition) ? ($definition['label'] ?? $type) : $type;
        $entry->title = $item->raw('title');
        $entry->subtitle = $item->raw('subtitle');
        $entry->outcome = \in_array($status, ['rejected', 'declined'], true) ? 'declined' : (($status === StoreQuotes::DECLINE_RETURN) ? 'returned' : 'approved');
        $entry->decidedAt = $row->string('decided_at');
        $entry->decidedBy = ($row->raw('kind') === 'company_order') ? $this->names->getPartyName($row->int('decider')) : $this->names->getName($row->int('decider'), $row->raw('in_back_office'));

        $links = $this->links->getFor($type, $record);
        $entry->link = $links['link'];
        $entry->backOfficeLink = $links['backOfficeLink'];

        return $entry;
    }

    /**
     * @return string|null The kind of a history row; null for a row this class does not know
     */
    protected function getKindOf(Row $row): ?string
    {
        if ($row->raw('kind') === 'request') {
            return ($row->string('request_type') === ApprovalTypes::DIRECT_CUSTOMER) ? ApprovalTypes::DIRECT_CUSTOMER : ApprovalTypes::SALES_PARTNER;
        }

        return self::KINDS[$row->string('kind')] ?? null;
    }
}
