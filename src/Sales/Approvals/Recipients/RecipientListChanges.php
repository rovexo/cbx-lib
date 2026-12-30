<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\Staff\NamingRights;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Writes who decides the store's approvals and is told about them.
 *
 * A change of the lists changes who may decide: what this request found out about that is forgotten, the
 * accounts added go into the approvers' website group and the accounts no list names any more leave it
 * (ListWebsiteGroups::follow()).
 */
class RecipientListChanges
{
    public function __construct(
        protected RecipientLists $lists,
        protected CommerceSettings $settings,
        protected ListWebsiteGroups $groups,
        protected StoreDeciders $deciders,
        protected NamingRights $naming,
        protected NameableAccounts $nameable
    ) {
    }

    /**
     * Writes the lists in the place of what was there. A row that names nobody is not kept.
     *
     * @param array<array-key, mixed> $lists Row (default or a kind) => users, as RecipientLists::getAll()
     *                                       gives them or a form sends them
     * @throws \Rovexo\CbxCore\Framework\Errors\ValidationException When a row changes whose decision the person of the
     *         request may not make (NamingRights), or names somebody who cannot be named (NameableAccounts)
     */
    #[LegacyName('ConfigboxApprovalRecipients::setConfig')]
    public function replaceAll(array $lists): void
    {
        $before = $this->lists->getListedAccountIds();
        $clean = [];

        foreach ($lists as $row => $entry) {
            $entry = $this->lists->clean($entry);

            if ($entry['users'] !== []) {
                $clean[(string) $row] = $entry;
            }
        }

        $this->naming->assertMayName($this->getPermissionsNamedIn($clean));
        $this->nameable->assertNameable($before, \array_merge([], ...\array_values(\array_column($clean, 'users'))));
        $this->settings->set(RecipientLists::SETTING_KEY, (string) \json_encode((object) $clean));
        $this->lists->forget();
        $this->deciders->forget();

        $this->groups->follow($before, $this->lists->getListedAccountIds());
    }

    /**
     * @param array<string, array{users: list<int|string>}> $lists
     * @return list<string> The rights that change hands with these lists
     */
    protected function getPermissionsNamedIn(array $lists): array
    {
        $before = $this->lists->getAll();
        $permissions = [];

        foreach (\array_unique([...\array_map('strval', \array_keys($before)), ...\array_keys($lists)]) as $row) {
            if (($before[$row]['users'] ?? []) == ($lists[$row]['users'] ?? [])) {
                continue;
            }

            // The default row stands for every kind that names nobody of its own
            $permissions = [...$permissions, ...(($row === RecipientLists::DEFAULT_ROW)
                ? [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE]
                : [ApprovalTypes::PERMISSIONS[$row] ?? Permissions::CUSTOMERS_APPROVE])];
        }

        return \array_values(\array_unique($permissions));
    }

    /**
     * Writes one row and leaves the others as they are.
     *
     * @param array<array-key, mixed> $entry users
     */
    #[LegacyName('ConfigboxApprovalRecipients::setRow')]
    public function setRow(string $row, array $entry): void
    {
        $lists = $this->lists->getAll();
        $lists[$row] = $entry;
        $this->replaceAll($lists);
    }
}
