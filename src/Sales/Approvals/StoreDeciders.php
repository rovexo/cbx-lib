<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KLog;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use Throwable;

/**
 * Whether an account decides the store's approvals.
 *
 * It decides a kind when the store named it for that kind (RecipientLists::isListedFor()), or when its roles give it
 * the permission of the kind (ApprovalTypes::PERMISSIONS) - asked of the host for any account, signed in to the
 * back office or not, so an approver who only uses the website decides too. The command line is the server's
 * operator and decides everything, unless the request acts for an account (ActingAccount::actAs()).
 *
 * Where the back office has users of its own (Magento's admin users, with ids of their own), the person signed
 * in there is asked as that user: the storefront's current account is somebody else, or nobody, and a customer
 * id is never looked up among the admin users.
 *
 * A host that cannot answer is logged and taken as "no". The answer is remembered for the request
 * (DeciderMemory).
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\StoreDeciders`.
 */
class StoreDeciders
{
    /** The kinds "any of them" means. Pricing quotes has rules and a list of its own (QuotePricingPermissions) */
    protected const KINDS = [
        ApprovalTypes::SALES_PARTNER, ApprovalTypes::DIRECT_CUSTOMER, ApprovalTypes::COMPANY_CHANGE,
        ApprovalTypes::AGENT_USE, ApprovalTypes::MACHINE_ACCESS, ApprovalTypes::AGENT_ORDER,
    ];

    public function __construct(
        protected ActingAccount $acting,
        protected DeciderMemory $memory,
        protected RecipientLists $lists,
        protected ApprovalHost $host,
        protected Runtime $runtime
    ) {
    }

    /**
     * @param int|string|null $accountId The host's account id; null for the person deciding in this request
     * @param string|null $kind One of the store's kinds (ApprovalTypes); null for any of them
     * @param string|null $permission The kind's permission, for a kind a store added (ApprovalKinds)
     */
    #[LegacyName('ConfigboxApprovals::mayDecideStore')]
    public function mayDecide(int|string|null $accountId = null, ?string $kind = null, ?string $permission = null): bool
    {
        $acting = $this->acting->isActingForSomebody();

        if ($accountId === null && !$acting && $this->runtime->isTrusted()) {
            return true;
        }

        if ($accountId === null && !$acting && $this->host->hasOwnBackOfficeUsers()) {
            $backOfficeUserId = $this->host->getBackOfficeUserId();

            if ($backOfficeUserId) {
                return $this->mayStaffDecide($backOfficeUserId, $kind, $permission);
            }
        }

        $accountId ??= $this->acting->getId();

        if (!$accountId) {
            return false;
        }

        // Named for this kind under Permissions › Who handles what: the store chose this account to decide it, and
        // nothing else. The website group it is put into only shows it the Approvals menu item. Where the back office has
        // users of its own the lists name those, and a website account with the same number is somebody else.
        if (!$this->host->hasOwnBackOfficeUsers() && $this->isNamedForOneOf($accountId, $kind)) {
            return true;
        }

        return $this->hasOneOf($this->getPermissions($kind, $permission), (string) $accountId, fn (string $one): bool => $this->host->mayAccount($one, $accountId));
    }

    /**
     * The same for somebody of the staff: where the back office has users of its own (Magento), one of those; else an
     * account of the website.
     *
     * @param string|null $kind One of the store's kinds (ApprovalTypes); null for any of them
     * @param string|null $permission The kind's permission, for a kind a store added (ApprovalKinds)
     */
    public function mayStaffDecide(int|string $userId, ?string $kind = null, ?string $permission = null): bool
    {
        if (!$this->host->hasOwnBackOfficeUsers()) {
            return $this->mayDecide($userId, $kind, $permission);
        }

        if (!(int) $userId) {
            return false;
        }

        return $this->isNamedForOneOf($userId, $kind)
            || $this->hasOneOf($this->getPermissions($kind, $permission), 'backoffice:' . $userId, fn (string $one): bool => $this->host->mayBackOfficeUser($one, (int) $userId));
    }

    /**
     * Forgets what this request found out (after a permission, a list or a website group changed).
     */
    #[LegacyName('ConfigboxApprovals::flushCache')]
    public function forget(): void
    {
        $this->memory->forget();
    }

    /**
     * @return list<string> Any of them lets somebody decide the kind
     */
    protected function getPermissions(?string $kind, ?string $permission): array
    {
        return \array_values(\array_unique(($permission !== null) ? [$permission] : \array_map(
            static fn (string $one): string => ApprovalTypes::PERMISSIONS[$one] ?? Permissions::CUSTOMERS_APPROVE,
            ($kind !== null) ? [$kind] : static::KINDS
        )));
    }

    protected function isNamedForOneOf(int|string $accountId, ?string $kind): bool
    {
        foreach (($kind !== null) ? [$kind] : static::KINDS as $one) {
            if ($this->isNamedFor($accountId, $one)) {
                return true;
            }
        }

        return false;
    }

    protected function isNamedFor(int|string $accountId, string $kind): bool
    {
        $key = 'named:' . $accountId . ':' . $kind;

        return $this->memory->has($key) ? $this->memory->get($key) : $this->memory->keep($key, $this->lists->isListedFor($accountId, $kind));
    }

    /**
     * @param list<string> $permissions
     * @param string $who The account, for the memory and the log
     * @param callable(string): bool $ask
     */
    protected function hasOneOf(array $permissions, string $who, callable $ask): bool
    {
        foreach ($permissions as $permission) {
            $key = $who . ':' . $permission;

            if (!$this->memory->has($key)) {
                try {
                    $this->memory->keep($key, $ask($permission));
                } catch (Throwable $e) {
                    KLog::log('Approvals: the platform could not say whether user ' . $who . ' has "' . $permission . '", taken as no. ' . $e->getMessage(), 'error');
                    $this->memory->keep($key, false);
                }
            }

            if ($this->memory->get($key)) {
                return true;
            }
        }

        return false;
    }
}
