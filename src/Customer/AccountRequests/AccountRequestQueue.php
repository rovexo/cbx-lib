<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountRequests;

use Rovexo\CbxCore\Customer\Partners\PartnerEmployees;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;

/**
 * What waits on the back office's Account requests screen for the user who looks at it.
 *
 * A regional sales manager decides on what belongs to their sales partners, nothing else: the kinds a manager
 * does not see (AccountRequestKinds: managerSees) are left out for them, and each kind's own rows are narrowed
 * by the kind itself.
 */
class AccountRequestQueue
{
    public function __construct(
        protected AccountRequestKinds $kinds,
        protected PartnerEmployees $employees,
        protected ManagerIdentity $managerIdentity
    ) {
    }

    /**
     * The requests that wait for the store's decision, of every kind that is open, the oldest first within
     * the kinds that share a table. Each row says its kind in `request_type`.
     *
     * @param string $type '' for all, or one request type (a key of AccountRequestKinds::getAll())
     * @return list<object>
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getPendingForQueue')]
    public function getPending(string $type = ''): array
    {
        $kinds = $this->kinds->getAll();
        $restricted = $this->isUserRestrictedToOwnPartners();
        $out = [];

        foreach ($this->employees->getPending() as $row) {
            $rowType = $this->kinds->getTypeOf($row);
            $kind = $kinds[$rowType] ?? [];

            if (empty($kind['open']) || ($restricted && empty($kind['managerSees']))) {
                continue;
            }

            if ($type !== '' && $type !== $rowType) {
                continue;
            }

            $this->writeKind($row, $rowType);
            $out[] = $row;
        }

        // The kinds that keep their requests in a table of their own
        foreach ($kinds as $ownType => $kind) {
            if (empty($kind['pending']) || empty($kind['open']) || ($restricted && empty($kind['managerSees']))) {
                continue;
            }

            if ($type !== '' && $type !== $ownType) {
                continue;
            }

            foreach ($this->getRowsOfKind($kind['pending']) as $row) {
                $this->writeKind($row, $ownType);
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Writes a row's kind where the screen reads it. A kind may give rows of any class.
     */
    protected function writeKind(object $row, string $type, string $field = 'request_type'): void
    {
        $row->{$field} = $type;
    }

    /**
     * @return bool Whether the current user is a regional sales manager who sees only their own sales partners
     */
    protected function isUserRestrictedToOwnPartners(): bool
    {
        return $this->managerIdentity->isRestricted();
    }

    /**
     * @param mixed $source The kind's `pending`: callable() => its waiting requests
     * @return list<object>
     */
    protected function getRowsOfKind(mixed $source): array
    {
        if (!\is_callable($source)) {
            return [];
        }

        $rows = [];

        foreach ((array) StoreCall::call($source) as $row) {
            if (\is_object($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
