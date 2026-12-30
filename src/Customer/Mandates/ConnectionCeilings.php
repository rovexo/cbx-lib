<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Mandates;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the connection that acts in this request may order by itself: per order and per calendar month.
 *
 * The transport (MCP, the storefront API) hands the ceilings over after it verified the token: what the
 * customer allowed this AI agent when they connected it, or set for it afterwards in their account. A person
 * in the shop has none. Mandates counts them in only where an agent acts.
 *
 * They are the request's: they stay when what was read is dropped (a purged cache, ProcessMemory::forget())
 * and go with the request's services (Container::forgetRequestServices()), so that the next request of a
 * process that serves several starts without a ceiling.
 */
class ConnectionCeilings
{
    protected ?float $perOrder = null;

    protected ?float $perMonth = null;

    /**
     * @param float|null $limitNet Net, in the store's currency; null: this connection has no ceiling per order
     */
    #[LegacyName('ConfigboxCommerce2Mandate::setConnectionLimit')]
    public function setPerOrder(?float $limitNet): void
    {
        $this->perOrder = ($limitNet === null) ? null : \round($limitNet, 4);
    }

    /**
     * @return float|null null for no ceiling per order
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getConnectionLimit')]
    public function getPerOrder(): ?float
    {
        return $this->perOrder;
    }

    /**
     * @param float|null $limitNet Net, in the store's currency; null: no limit per calendar month
     */
    #[LegacyName('ConfigboxCommerce2Mandate::setConnectionMonthLimit')]
    public function setPerMonth(?float $limitNet): void
    {
        $this->perMonth = ($limitNet === null) ? null : \round($limitNet, 4);
    }

    /**
     * @return float|null null for no limit per calendar month
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getConnectionMonthLimit')]
    public function getPerMonth(): ?float
    {
        return $this->perMonth;
    }
}
