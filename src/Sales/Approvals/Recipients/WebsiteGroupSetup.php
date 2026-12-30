<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use ConfigboxSetupGroups;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * The website groups the store's setup made for its kinds of account, and which memberships the store gave
 * by itself.
 *
 * It asks the class from before the namespaces (ConfigboxSetupGroups); when that class has moved, this one
 * asks its service.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\Recipients\WebsiteGroupSetup`.
 */
class WebsiteGroupSetup
{
    /**
     * @return bool Whether the host can set up groups at all
     */
    public function isAvailable(): bool
    {
        return (bool) ConfigboxSetupGroups::isAvailable();
    }

    /**
     * @return list<string> The kinds of account the setup knows a group for
     */
    public function getRoles(): array
    {
        return ConfigboxSetupGroups::ROLES;
    }

    /**
     * @return string The system variable that keeps the group chosen for a kind
     */
    public function getVariableName(string $role): string
    {
        return ConfigboxSetupGroups::VAR_PREFIX . $role;
    }

    /**
     * @return int|string The host's group for the kind, remembered or found; 0 when there is none
     */
    public function getGroupId(string $role): int|string
    {
        $groupId = ConfigboxSetupGroups::getGroupId($role);

        return (\is_int($groupId) || \is_string($groupId)) ? $groupId : 0;
    }

    /**
     * @return list<string> What a group gives in CBX (Access\Permissions)
     */
    public function getPermissions(int|string $groupId): array
    {
        foreach (Cbx::get(StaffRights::class)->listRoles() as $role) {
            if ((string) $role->id === (string) $groupId) {
                return \array_keys(\array_filter($role->rights, static fn (array $right): bool => $right['state'] !== StaffRights::DENIED));
            }
        }

        return [];
    }

    /**
     * @return bool Whether the account decides for a customer's company, and is in the group "Approvers" for that
     */
    public function isCompanyApprover(int|string $accountId): bool
    {
        return (bool) ConfigboxSetupGroups::isCompanyApprover($accountId);
    }

    /**
     * Adds the account to a group, noting it as given by the store when it was not in the group before.
     *
     * @return bool Whether the account is in the group now
     */
    public function addAutomatically(int|string $accountId, int|string $groupId, string $role): bool
    {
        return (bool) ConfigboxSetupGroups::addAutomatically($accountId, $groupId, $role);
    }

    /**
     * @return bool Whether the store put the account into the group by itself (and nobody changed it since)
     */
    public function isAutomatic(int|string $accountId, int|string $groupId): bool
    {
        return (bool) ConfigboxSetupGroups::isAutomatic($accountId, $groupId);
    }

    /**
     * Clears the note that the store put the account into the group.
     */
    public function forgetAutomatic(int|string $accountId, int|string $groupId): void
    {
        ConfigboxSetupGroups::forgetAutomatic($accountId, $groupId);
    }
}
