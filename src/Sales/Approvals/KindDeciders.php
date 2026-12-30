<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;

/**
 * Whether the person of the request decides a kind of the store's: whoever has its permission, or is named for it.
 * Quotes waiting for prices have rules of their own (QuotePricingPermissions).
 */
class KindDeciders
{
    public function __construct(protected StoreDeciders $deciders, protected QuotePricingPermissions $pricing)
    {
    }

    /**
     * @param array<array-key, mixed> $definition One entry of ApprovalKinds::getAll()
     */
    #[LegacyName('ConfigboxApprovals::mayDecideKind')]
    public function mayDecide(array $definition): bool
    {
        $permission = $definition['permission'] ?? '';
        $kind = $definition['kind'] ?? '';

        if ($permission === Permissions::QUOTES_PRICE || ($definition['capability'] ?? null) === QuotePricingPermissions::CAPABILITY) {
            return $this->pricing->mayPrice();
        }

        return $this->deciders->mayDecide(null, (\is_string($kind) && $kind !== '') ? $kind : null, (\is_string($permission) && $permission !== '') ? $permission : null);
    }
}
