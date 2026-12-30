<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Access\Permissions;

/**
 * The names of the kinds of approval, of the two scopes and of the permission that decides the store's.
 *
 * Constants only. What a kind is (its label, whether the store works with it, who decides it) is said by
 * ApprovalKinds; a store that adds a kind of its own there needs no constant here.
 */
class ApprovalTypes
{
    /** @var array<string, string> Kind of the store's => the permission that decides it */
    public const PERMISSIONS = [
        self::SALES_PARTNER => Permissions::CUSTOMERS_APPROVE,
        self::DIRECT_CUSTOMER => Permissions::CUSTOMERS_APPROVE,
        self::COMPANY_CHANGE => Permissions::CUSTOMERS_APPROVE,
        self::AGENT_USE => Permissions::CUSTOMERS_APPROVE,
        self::MACHINE_ACCESS => Permissions::CUSTOMERS_APPROVE,
        self::AGENT_ORDER => Permissions::ORDERS_APPROVE,
        self::PRICE_RELEASE => Permissions::QUOTES_PRICE,
    ];

    /** The word for the decisions from before 4.2, for a host without the rights of roles */
    public const CAPABILITY = 'approvals';

    public const SCOPE_STORE = 'store';
    public const SCOPE_COMPANY = 'company';

    public const SALES_PARTNER = 'sales_partner';
    public const DIRECT_CUSTOMER = 'direct_customer';
    public const COMPANY_CHANGE = 'company_change';
    public const AGENT_USE = 'ai_agent';
    public const MACHINE_ACCESS = 'machine_access';
    public const AGENT_ORDER = 'agent_order';
    public const PRICE_RELEASE = 'price_release';
    public const COMPANY_ORDER = 'company_order';
}
