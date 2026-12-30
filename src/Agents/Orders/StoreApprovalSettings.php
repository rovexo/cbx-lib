<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Orders;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Whether the store looks at every order an AI agent places before it accepts it (`agent_order_approval`).
 */
class StoreApprovalSettings
{
    public const AUTO = 'auto';

    /** The quote stays a quote and waits for the store (StoreApprovals) */
    public const HOLD = 'hold';

    public function __construct(protected CommerceSettings $settings)
    {
    }

    /**
     * @return array<string, string> How agents' orders are treated => label
     */
    #[LegacyName('ConfigboxAgentAccess::getOrderApprovalModes')]
    public function getModes(): array
    {
        return [
            self::AUTO => KText::_('AGENT_ORDERS_AUTO', 'Accepted automatically'),
            self::HOLD => KText::_('AGENT_ORDERS_HOLD', 'Held until you approve them'),
        ];
    }

    /**
     * @return bool Whether an agent's order waits for the store's approval
     */
    #[LegacyName('ConfigboxAgentAccess::holdsAgentOrders')]
    public function holdsAgentOrders(): bool
    {
        return $this->settings->get('agent_order_approval', self::AUTO) === self::HOLD;
    }
}
