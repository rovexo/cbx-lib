<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KenedoPlatform;
use Rovexo\CbxCore\Access\AccessCheck;

/**
 * What the approvals ask the host about the person of the request and about its back office.
 *
 * The host answers through its platform class; backOfficeUsersAreStorefrontAccounts() and
 * getBackOfficeUrl() are optional there. What the host throws is thrown on: each caller decides what a failure
 * means for it.
 *
 * It asks the platform class from before the interfaces. A store replaces this class with
 * `CbxCustom\Sales\Approvals\ApprovalHost`.
 */
class ApprovalHost
{
    public function __construct(protected AccessCheck $access)
    {
    }

    /**
     * @return int|string The account signed in to this request; 0 for nobody
     */
    public function getSignedInId(): int|string
    {
        $accountId = KenedoPlatform::p()->getUserId();

        return (\is_int($accountId) || \is_string($accountId)) ? $accountId : 0;
    }

    /**
     * @return bool Whether the back office has users of its own, with ids of their own (Magento's admin users)
     */
    public function hasOwnBackOfficeUsers(): bool
    {
        $platform = KenedoPlatform::p();

        return \method_exists($platform, 'backOfficeUsersAreStorefrontAccounts') && !$platform->backOfficeUsersAreStorefrontAccounts();
    }

    /**
     * @return int The user signed in to the back office; 0 for nobody
     */
    public function getBackOfficeUserId(): int
    {
        $userId = KenedoPlatform::p()->getBackOfficeUserId();

        return \is_scalar($userId) ? (int) $userId : 0;
    }

    /**
     * @return bool Whether a user of the back office has a permission (Rovexo\CbxCore\Access\Permissions)
     */
    public function mayBackOfficeUser(string $permission, int $userId): bool
    {
        return $this->access->mayAccount($userId, $permission);
    }

    /**
     * @return bool Whether an account of the website has a permission. Never where the back office has users of its own:
     *              only those handle requests, and an account of the website with the same number is somebody else
     */
    public function mayAccount(string $permission, int|string $accountId): bool
    {
        return !$this->hasOwnBackOfficeUsers() && $this->access->mayAccount((int) $accountId, $permission);
    }

    /**
     * @return bool Whether this request is one of the back office
     */
    public function isBackOffice(): bool
    {
        return (bool) KenedoPlatform::p()->isAdminArea();
    }

    /**
     * @return bool Whether the person signed in may open the back office at all
     */
    public function signedInOpensBackOffice(): bool
    {
        $platform = KenedoPlatform::p();

        return (bool) $platform->getBackOfficeAccessLevel($platform->getUserId());
    }

    /**
     * @param string $link A back-office link before routing
     * @return string Its absolute address, from the storefront or the back office alike; '' where the host's
     *                back-office address is not known
     */
    public function getBackOfficeUrl(string $link): string
    {
        $platform = KenedoPlatform::p();

        $url = \method_exists($platform, 'getBackOfficeUrl') ? $platform->getBackOfficeUrl($link) : '';

        return \is_scalar($url) ? (string) $url : '';
    }
}
