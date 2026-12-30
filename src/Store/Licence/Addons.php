<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * THE ANSWER: which product add-ons this store may use now.
 *
 * Base is everything that is not an add-on. Add-ons: `portal` (Sales partner portal), `ai` (AI agents,
 * procurement and API), `bom` (Bill of materials). Gate at the existing choke points with has(); never sprinkle
 * it over templates. Licensing never touches the storefront or the engine's rules and calculations.
 *
 * A store replaces this class with `CbxCustom\Store\Licence\Addons`; the encoded engine keeps its own answer.
 */
class Addons
{
    public const PORTAL = 'portal';
    public const AI = 'ai';
    public const BOM = 'bom';

    /** @var list<string> */
    public const ALL = [self::PORTAL, self::AI, self::BOM];

    /** @var array<string, bool> has() per add-on, for the request */
    protected array $memoHas = [];

    public function __construct(protected LicenceServer $server, protected EntitlementAddons $entitlementAddons, protected AddonGrace $grace)
    {
    }

    /**
     * Whether an add-on is licensed now: ordered, previewed or complimentary, within its dates, the licence
     * active or within its grace, the token not past its `exp` (or within the grace of AddonGrace). While
     * licensing is not enforced, every add-on is. What is no add-on is never licensed.
     *
     * @param string $addon portal | ai | bom
     */
    #[LegacyName('ConfigboxLicense::has')]
    public function has(string $addon): bool
    {
        if (isset($this->memoHas[$addon])) {
            return $this->memoHas[$addon];
        }

        if (!\in_array($addon, static::ALL, true)) {
            return $this->memoHas[$addon] = false;
        }

        if (!$this->server->isEnforced()) {
            return $this->memoHas[$addon] = true;
        }

        if ($this->entitlementAddons->hasStrictly($addon)) {
            $this->grace->noteVerified();

            return $this->memoHas[$addon] = true;
        }

        $this->grace->noteVerified();

        // The stored token cannot be used right now (past its `exp`, or written for another address of this
        // store while the check that replaces it runs): what this installation verifiably had stays on for a
        // short while, so partner pages and API keys do not flicker off.
        return $this->memoHas[$addon] = $this->grace->covers($addon);
    }

    /**
     * Whether ALL of the add-ons are licensed - for the surfaces that need two (the materials API: ai and bom).
     *
     * @param array<array-key, mixed> $addons What is no text is read as PHP makes it one
     */
    #[LegacyName('ConfigboxLicense::hasAll')]
    public function hasAll(array $addons): bool
    {
        foreach ($addons as $addon) {
            if (!$this->has(Claims::text($addon))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Forgets the answers of the request.
     */
    public function forget(): void
    {
        $this->memoHas = [];
    }
}
