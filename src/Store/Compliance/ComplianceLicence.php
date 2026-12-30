<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * What the licence says about a legal or tax feature: one that needs an add-on is there only with it.
 *
 * The one place of the legal and tax switches that asks the licence's add-ons.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\ComplianceLicence`.
 */
class ComplianceLicence
{
    /** The add-on of "Ask before the AI chat" (Addons::AI) */
    public const ADDON_AI = Addons::AI;

    public function __construct(protected Addons $addons)
    {
    }

    /**
     * @param string $addon portal, ai or bom
     */
    public function has(string $addon): bool
    {
        return $this->addons->has($addon);
    }
}
