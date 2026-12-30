<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Licence\AddonNames;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * The areas that need an add-on of the licence on top of `ai`: materials is the bill of materials, partner
 * the sales partner portal. A key for an area the licence lacks could never be used, so none is made.
 */
class ScopeLicence
{
    public function __construct(protected TokenScopes $scopes, protected Addons $addons, protected AddonNames $addonNames)
    {
    }

    /**
     * @param array<array-key, mixed> $scopes What is no text needs no add-on
     * @return string The first add-on one of the scopes needs and the licence lacks; '' when there is none
     */
    #[LegacyName('ConfigboxApiTokenHelper::getUnlicensedScopeAddon')]
    public function getMissingAddon(array $scopes): string
    {
        foreach ($scopes as $scope) {
            if ($scope instanceof \Stringable) {
                $scope = (string) $scope;
            }

            $parsed = \is_string($scope) ? $this->scopes->parse($scope) : null;
            $addon = ($parsed !== null) ? $this->scopes->getAddonOfArea($parsed[0]) : '';

            if ($addon !== '' && !$this->hasAddon($addon)) {
                return $addon;
            }
        }

        return '';
    }

    /**
     * @return string What the store's people call an add-on
     */
    public function getAddonName(string $addon): string
    {
        return $this->addonNames->getName($addon);
    }

    /**
     * Whether the licence has an add-on.
     */
    protected function hasAddon(string $addon): bool
    {
        return $this->addons->has($addon);
    }
}
