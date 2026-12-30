<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a granted set of scopes covers: the one place the rules of TokenScopes are applied.
 *
 * The HTTP API asks it for a token's row (TokenRows::hasScope()) and the MCP server for a run, so the two
 * cannot disagree about what a grant means.
 */
class ScopeGrants
{
    public function __construct(protected TokenScopes $scopes)
    {
    }

    /**
     * Whether a granted set covers a scope.
     *
     * A grant of the areas that act as one person and a back-office grant never overlap, not even through the
     * floor: a token that shops as a customer has no business reading the store's configuration, and a
     * back-office token is no shopper. ScopeLists::normalise() has made sure a stored set is one or the other.
     *
     * @param array<array-key, mixed> $granted The scopes a token or a run holds, as stored; what is no text
     *                                         grants nothing
     * @param string $scope The scope that is asked about
     * @throws \TypeError For an object without a text in the granted set
     */
    #[LegacyName('ConfigboxApiTokenHelper::grantIncludes')]
    public function includes(array $granted, string $scope): bool
    {
        // Nothing granted covers nothing: the floor comes with a back-office scope, not without one
        if ($granted === []) {
            return false;
        }

        $parsed = $this->scopes->parse($scope);

        if ($parsed === null) {
            return false;
        }

        [$area, $level] = $parsed;

        if ($this->isStorefront($granted) !== \in_array($area, $this->scopes->getPartyAreas(), true)) {
            return false;
        }

        // Rule 3, the floor: back office only - the line above has turned the other grants away
        if (\in_array($scope, $this->scopes->getFloor(), true)) {
            return true;
        }

        if (\in_array($scope, $granted, true)) {
            return true;
        }

        // Rule 1: write covers read, within the area
        if ($level === TokenScopes::LEVEL_VIEW && \in_array($this->scopes->of($area, TokenScopes::LEVEL_MANAGE), $granted, true)) {
            return true;
        }

        // One step up: order covers write and read
        return $level !== TokenScopes::LEVEL_ORDER && \in_array($this->scopes->of($area, TokenScopes::LEVEL_ORDER), $granted, true);
    }

    /**
     * Whether a granted set acts as one person. A stored set is all of that kind or all back office, so one
     * such scope decides.
     *
     * @param array<array-key, mixed> $granted
     * @throws \TypeError For an object without a text in the set
     */
    #[LegacyName('ConfigboxApiTokenHelper::grantIsStorefront')]
    public function isStorefront(array $granted): bool
    {
        foreach ($granted as $scope) {
            // An object that has a text counts as its text, as it always did
            if ($scope instanceof \Stringable) {
                $scope = (string) $scope;
            }

            // Any other object stopped the question before, and stops it now: a set that holds one was
            // not read from a token
            if (\is_object($scope)) {
                throw new \TypeError('A granted scope is a text, not ' . \get_debug_type($scope));
            }

            if (\is_string($scope) && $this->scopes->actsAsOnePerson($scope)) {
                return true;
            }
        }

        return false;
    }
}
