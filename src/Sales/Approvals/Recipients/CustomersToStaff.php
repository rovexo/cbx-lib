<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccountPicker;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * Where the back office has users of its own (Magento), the people named for requests are those. Lists from before
 * 4.2 name customers of the website: each becomes the user of the back office with the same e-mail address, once. The
 * right to decide or to price is for users of the back office, and the notice names the customers who are left out.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\Recipients\CustomersToStaff`.
 */
class CustomersToStaff
{
    /** System variable: the lists name users of the back office */
    public const DONE_VARIABLE = 'request_lists_name_staff';

    /** System variable: the customers who handle no requests any more, for the notice on the dashboard (JSON list of names) */
    public const NOTICE_VARIABLE = 'request_lists_left_out';

    public function __construct(
        protected BackOfficeAccounts $staff,
        protected BackOfficeAccountPicker $staffPicker,
        protected RecipientAccounts $customers,
        protected HostAccounts $customerRights,
        protected RecipientLists $lists,
        protected QuotePricerSettings $pricers,
        protected QuotePricingPermissions $pricingPermissions,
        protected StoreDeciders $deciders,
        protected ListWebsiteGroups $groups,
        protected CommerceSettings $settings,
        protected SystemVariables $variables,
        protected StaffRights $staffRights
    ) {
    }

    /**
     * Does nothing on the other hosts, and nothing the second time.
     *
     * @return list<string> The customers who handle no requests any more
     */
    public function convert(): array
    {
        if (!$this->staff->areSeparate() || (string) $this->variables->get(self::DONE_VARIABLE) === '1') {
            return [];
        }

        $leftOut = [];
        $stored = $this->lists->getStored();
        $namedBefore = $this->lists->getListedAccountIds();
        $pricersBefore = $this->pricers->getAccountIds();
        $default = $this->toStaff($this->lists->getAll()[RecipientLists::DEFAULT_ROW]['users'] ?? [], $leftOut);

        foreach ($this->lists->getAll() as $row => $entry) {
            $row = (string) $row;
            $users = $this->toStaff($entry['users'], $leftOut);

            // A kind without people of its own goes to the people of the default row. Where nobody is there either, to
            // those whose role lets them decide it: they are told, and can do no more than before
            if ($entry['users'] !== [] && $users === [] && ($row === RecipientLists::DEFAULT_ROW || $default === [])) {
                $users = $this->getHolders($this->getPermissionsOf($row));
            }

            // What a row still holds from before the accounts (addresses) is left for AccountsOnlyConversion
            $stored[$row] = ['users' => $users] + (\is_array($stored[$row] ?? null) ? $stored[$row] : []);
        }

        $pricers = $this->toStaff($pricersBefore, $leftOut);

        if ($pricersBefore !== [] && $pricers === []) {
            $pricers = $this->getHolders([Permissions::QUOTES_PRICE]);
        }

        if ($namedBefore !== []) {
            $this->settings->set(RecipientLists::SETTING_KEY, (string) \json_encode((object) $stored));
        }

        if ($pricersBefore !== []) {
            $this->settings->set(QuotePricerSettings::SETTING_ACCOUNTS, (string) \json_encode($pricers));
        }

        $this->variables->set(self::DONE_VARIABLE, '1');
        $this->lists->forget();
        $this->deciders->forget();
        $this->pricingPermissions->forget();
        $this->leaveGroups($namedBefore, $pricersBefore);
        $leftOut = \array_values($leftOut + $this->getRightHoldersLeftOut());

        foreach ($leftOut as $name) {
            KLog::log('Who handles what: the customer ' . $name . ' handles no requests any more: there is no administration user with the same e-mail address who may.', 'upgrade');
        }

        if ($leftOut !== []) {
            $this->variables->set(self::NOTICE_VARIABLE, (string) \json_encode($leftOut));
        }

        return $leftOut;
    }

    /**
     * @param array<array-key, int|string> $customerIds
     * @param array<string, string> $leftOut Customer id => name, added to
     * @return list<int>
     */
    protected function toStaff(array $customerIds, array &$leftOut): array
    {
        $staffIds = [];

        foreach ($customerIds as $customerId) {
            $customer = Row::of($this->customers->get($customerId));
            $staffId = ($customer !== null && !$customer->bool('blocked')) ? $this->staffPicker->findIdByEmail($customer->string('email')) : 0;

            if ($staffId === 0) {
                $leftOut[(string) $customerId] = $this->getName($customerId);
            } elseif (!\in_array($staffId, $staffIds, true)) {
                $staffIds[] = $staffId;
            }
        }

        return $staffIds;
    }

    /**
     * The customers with a right of their own, whose user of the back office may not do the same.
     *
     * @return array<int, string> Customer id => name
     */
    protected function getRightHoldersLeftOut(): array
    {
        $leftOut = [];

        foreach ([ApprovalTypes::CAPABILITY, QuotePricingPermissions::CAPABILITY] as $capability) {
            foreach ($this->customerRights->getWithCapability($capability) ?? [] as $account) {
                $customerId = \is_object($account) ? (Row::of($account)?->int('id') ?? 0) : 0;

                if ($customerId !== 0 && !$this->mayAsStaff($capability, $customerId)) {
                    $leftOut[$customerId] = $this->getName($customerId);
                }
            }
        }

        return $leftOut;
    }

    /**
     * @return bool Whether the customer's user of the back office may do what the capability stands for
     */
    protected function mayAsStaff(string $capability, int $customerId): bool
    {
        $without = [];
        $staffId = $this->toStaff([$customerId], $without)[0] ?? 0;

        if ($staffId === 0) {
            return false;
        }

        return ($capability === ApprovalTypes::CAPABILITY) ? $this->deciders->mayStaffDecide($staffId) : $this->pricingPermissions->mayStaffPrice($staffId);
    }

    protected function getName(int|string $customerId): string
    {
        $customer = Row::of($this->customers->get($customerId));
        $name = \trim($customer?->string('name') ?? '');

        return ($name !== '') ? $name : ($customer?->string('email') ?? '#' . $customerId);
    }

    /**
     * @return list<string>
     */
    protected function getPermissionsOf(string $row): array
    {
        return ($row === RecipientLists::DEFAULT_ROW)
            ? [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE]
            : [ApprovalTypes::PERMISSIONS[$row] ?? Permissions::CUSTOMERS_APPROVE];
    }

    /**
     * @param list<string> $permissions
     * @return list<int> Those of the staff who hold all of them and can be named
     */
    protected function getHolders(array $permissions): array
    {
        $holders = null;

        foreach ($permissions as $permission) {
            $ids = \array_map('intval', $this->staffRights->getAccountIdsWith($permission));
            $holders = ($holders === null) ? $ids : \array_intersect($holders, $ids);
        }

        return \array_values(\array_filter($holders ?? [], fn (int $id): bool => $this->staff->canOpenBackOffice($id)));
    }

    /**
     * Customers leave the website groups the lists had put them into.
     *
     * @param array<array-key, int|string> $named
     * @param list<int> $pricers
     */
    protected function leaveGroups(array $named, array $pricers): void
    {
        foreach ($named as $customerId) {
            $this->groups->takeOut($customerId, ListWebsiteGroups::APPROVERS_ROLE);
        }

        foreach ($pricers as $customerId) {
            $this->groups->takeOut($customerId, ListWebsiteGroups::PRICERS_ROLE);
        }
    }
}
