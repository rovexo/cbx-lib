<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Platform\HostTaxes;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The tax rate of a product the host sells itself (Magento): the host's own, for the product of its own the visitor
 * configures.
 *
 * Which one that is, the visitor's session keeps: noted by the product page, the configurator and the cart line, and
 * only where the host says that it sells the ConfigBox product as this one. The rate is never kept: the host is asked
 * for it, for the customer of the request.
 *
 * Nothing noted - an AI agent over MCP, the back office, the console - means no rate from here, and ConfigBox's own tax
 * class decides (CustomerTaxes).
 */
class HostProductRates
{
    /** The session's entry: ConfigBox product id => the host's product id, the last one noted at the end */
    public const SESSION_KEY = 'cbx_host_products';

    /** How many products the session keeps */
    protected const KEPT = 50;

    public function __construct(
        protected Session $session,
        protected ?HostTaxes $hostTaxes = null
    ) {
    }

    /**
     * Notes the product of the host's that the visitor configures a ConfigBox product as.
     *
     * @return bool False where the host does not sell it as this one, or has no taxes of its own: nothing is noted then
     */
    public function noteShown(int $cbProductId, int $hostProductId): bool
    {
        if ($this->hostTaxes === null || $cbProductId <= 0 || $hostProductId <= 0) {
            return false;
        }

        $shown = $this->getShown();

        if (($shown[$cbProductId] ?? 0) === $hostProductId) {
            return true;
        }

        if (!$this->hostTaxes->isSoldAs($cbProductId, $hostProductId)) {
            return false;
        }

        unset($shown[$cbProductId]);
        $shown[$cbProductId] = $hostProductId;
        $this->session->set(self::SESSION_KEY, \array_slice($shown, -self::KEPT, null, true));

        return true;
    }

    /**
     * @return float|null Percent; null where ConfigBox's own tax class decides
     */
    public function getRate(int $cbProductId): ?float
    {
        if ($this->hostTaxes === null || $cbProductId <= 0) {
            return null;
        }

        $hostProductId = $this->getShown()[$cbProductId] ?? 0;

        return $hostProductId ? $this->hostTaxes->getTaxRateOf($hostProductId) : null;
    }

    /**
     * @return array<int, int> ConfigBox product id => the host's product id
     */
    protected function getShown(): array
    {
        $kept = $this->session->get(self::SESSION_KEY);
        $shown = [];

        foreach (\is_array($kept) ? $kept : [] as $cbProductId => $hostProductId) {
            if (\is_numeric($cbProductId) && \is_numeric($hostProductId)) {
                $shown[(int) $cbProductId] = (int) $hostProductId;
            }
        }

        return $shown;
    }
}
