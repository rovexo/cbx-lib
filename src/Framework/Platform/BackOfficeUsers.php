<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Who works in the host's back office and what they may do in ConfigBox.
 *
 * Not the same people as HostUsers everywhere: Joomla and WordPress keep one list of accounts, so
 * the ids agree; Magento keeps the users of its admin apart from the customers of the storefront
 * (backOfficeUsersAreStorefrontAccounts()).
 *
 * A capability is a short name (`settings`, `approvals` ...) the host maps to its own permissions.
 */
interface BackOfficeUsers
{
    /**
     * @return int The user who is signed in to the back office in this request; 0 for nobody
     */
    #[PlatformMethod('getBackOfficeUserId')]
    public function getBackOfficeUserId(): int;

    /**
     * The users who may enter the back office and open ConfigBox there.
     *
     * @return list<object> Each with id, name, username, email - by name
     */
    #[PlatformMethod('getBackOfficeUsers')]
    public function getBackOfficeUsers(): array;

    /**
     * @return array<string, mixed>|null id, name, email, username, language, blocked of one back-office
     *         user; null for an unknown one, or where back-office users are storefront accounts (ask
     *         HostUsers::getPlatformUserContact() then)
     */
    #[PlatformMethod('getBackOfficeUserContact')]
    public function getBackOfficeUserContact(int $backOfficeUserId): ?array;

    /**
     * Whether a back-office user and a storefront account of the same id are the same person.
     * False where the host keeps two lists (Magento).
     */
    #[PlatformMethod('backOfficeUsersAreStorefrontAccounts')]
    public function backOfficeUsersAreStorefrontAccounts(): bool;

    /**
     * How much of ConfigBox a back-office user may see.
     *
     * @return string full (everything, always) | standard (what the host's permission gives) |
     *                regional_manager (always narrowed to their own sales partners)
     */
    #[PlatformMethod('getBackOfficeAccessLevel')]
    public function getBackOfficeAccessLevel(int $backOfficeUserId): string;

    /**
     * Whether a user may do a task of the component, as the host's permissions say.
     *
     * @param string $task The component and the action: com_configbox.core.manage
     * @param int|null $userId null for the user of this request
     * @param int|null $minGroupId Only read by hosts with numbered permission levels
     */
    #[PlatformMethod('isAuthorized')]
    public function isAuthorized(string $task, ?int $userId = null, ?int $minGroupId = null): bool;

    /**
     * Whether a back-office user has a capability. The host's unrestricted administrator has every one.
     *
     * @param int|null $backOfficeUserId null for the user of this request
     */
    #[PlatformMethod('canBackOfficeUser')]
    public function canBackOfficeUser(string $capability, ?int $backOfficeUserId = null): bool;

    /**
     * Whether an account has a capability, also one that never signs in to the back office (an
     * approver on the storefront). As canBackOfficeUser() where the host has one list of accounts only.
     *
     * @param int|null $platformUserId null for the user of this request
     */
    #[PlatformMethod('canPlatformUser')]
    public function canPlatformUser(string $capability, ?int $platformUserId = null): bool;

    /**
     * @return list<object> The accounts that are not blocked and have the capability: id, name, email.
     *         Empty where the host cannot list them.
     */
    #[PlatformMethod('getPlatformUsersWithCapability')]
    public function getPlatformUsersWithCapability(string $capability): array;

    /**
     * Whether any group but the administrators' has the capability.
     *
     * @return bool|null null where the host cannot say
     */
    #[PlatformMethod('isCapabilityGrantedToAnyGroup')]
    public function isCapabilityGrantedToAnyGroup(string $capability): ?bool;

    /**
     * Gives a capability to everybody who can manage ConfigBox today. Called once, by the update that
     * brings the capability, so that an update takes nothing away from anybody.
     *
     * @return list<string> Who was given it, as the host names them (groups, roles)
     */
    #[PlatformMethod('grantBackOfficeCapabilityToManagers')]
    public function grantBackOfficeCapabilityToManagers(string $capability): array;

    /**
     * Gives a capability to groups once, while nobody ever decided about it.
     *
     * @param list<int|string> $groupIds Groups that get it in any case
     * @return list<string> The titles of the groups given it now; empty where the host has no such step
     */
    #[PlatformMethod('seedCapability')]
    public function seedCapability(string $capability, array $groupIds = []): array;

    /**
     * Whether an account holds the host's highest privilege (Joomla's Super User, WordPress's administrator).
     */
    #[PlatformMethod('platformUserIsSuperUser')]
    public function platformUserIsSuperUser(int $platformUserId): bool;

    /**
     * Whether an account may sign in to the back office or administer the site.
     *
     * @return bool|null null where the host cannot say
     */
    #[PlatformMethod('isPlatformBackOfficeUser')]
    public function isPlatformBackOfficeUser(int $platformUserId): ?bool;

    /**
     * Whether the user of this request may edit the host's accounts.
     */
    #[PlatformMethod('userCanEditPlatformUsers')]
    public function userCanEditPlatformUsers(): bool;

    /**
     * Whether a page with the host's form for an account can be opened from here.
     */
    #[PlatformMethod('platformUserEditFormIsReachable')]
    public function platformUserEditFormIsReachable(): bool;
}
