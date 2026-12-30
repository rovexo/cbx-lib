<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Permissions;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;

/**
 * What an account may do with the store's data beyond its own: see and change orders, handle invoices, edit
 * templates and connectors, use the edit buttons on the storefront. Each question asks for a permission of
 * Rovexo\CbxCore\Access\Permissions; new code asks AccessCheck for it by its name.
 *
 * The account is the host's id of it. Null, and 0, ask for the user of the request.
 */
class BackOfficePermissions
{
    public function __construct(
        protected AccessCheck $access,
        protected Urls $urls,
        protected ManagerIdentity $managerIdentity
    ) {
    }

    /**
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canEditTemplates')]
    public function mayEditTemplates(?int $accountId = null): bool
    {
        return $this->has($accountId, 'code:manage');
    }

    /**
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canEditConnectors')]
    public function mayEditConnectors(?int $accountId = null): bool
    {
        return $this->has($accountId, 'code:manage');
    }

    /**
     * Whether the account gets the edit buttons on storefront pages (products, pages, questions).
     *
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canQuickEdit')]
    public function mayQuickEdit(?int $accountId = null): bool
    {
        return $this->has($accountId, 'catalog:manage');
    }

    /**
     * Whether the account may see orders that are not its own.
     *
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canSeeOrders')]
    public function maySeeOrders(?int $accountId = null): bool
    {
        return $this->has($accountId, 'orders:view');
    }

    /**
     * Whether the account may change or remove orders that are not its own.
     *
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canEditOrders')]
    public function mayEditOrders(?int $accountId = null): bool
    {
        return $this->has($accountId, 'orders:manage');
    }

    /**
     * Whether the account may download the invoices of orders that are not its own.
     *
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canDownloadInvoices')]
    public function mayDownloadInvoices(?int $accountId = null): bool
    {
        return $this->has($accountId, 'orders:view', 'payments:view');
    }

    /**
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canUploadInvoices')]
    public function mayUploadInvoices(?int $accountId = null): bool
    {
        return $this->has($accountId, 'payments:manage');
    }

    /**
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canChangeInvoices')]
    public function mayChangeInvoices(?int $accountId = null): bool
    {
        return $this->has($accountId, 'payments:manage');
    }

    /**
     * Whether the account may edit a product's visualization: whoever may change the catalog.
     *
     * @param int|null $accountId The host's id of the account; null for the user of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canEditVisualization')]
    public function mayEditVisualization(?int $accountId = null): bool
    {
        return $this->has($accountId, 'catalog:manage');
    }

    /**
     * Whether the user of the request may have a missing configuration code of a quote or order made again: in
     * the back office only, by somebody who may change orders or quotes and is not a regional sales manager (who sees
     * the documents of their own sales partners and changes nothing about them).
     */
    #[LegacyName('ConfigboxPermissionHelper::canMakeConfigurationCodes')]
    public function mayMakeConfigurationCodes(): bool
    {
        return $this->urls->isAdminArea()
            && $this->has(null, 'orders:manage', 'quotes:manage')
            && !$this->managerIdentity->isRestricted();
    }

    /**
     * @param string ...$permissions Any one of which is enough (Rovexo\CbxCore\Access\Permissions)
     */
    protected function has(?int $accountId, string ...$permissions): bool
    {
        if ($accountId === null || $accountId === 0) {
            return $this->access->mayAnyOf(\array_values($permissions));
        }

        foreach ($permissions as $permission) {
            if ($this->access->mayAccount($accountId, $permission)) {
                return true;
            }
        }

        return false;
    }
}
