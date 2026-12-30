<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A list of scopes as somebody gave it, made into the list a token stores - or refused.
 */
class ScopeLists
{
    public function __construct(protected TokenScopes $scopes)
    {
    }

    /**
     * Checks a list of scopes and makes it the list that is stored: without doubles, without what a higher
     * level of the same area covers, in the order of TokenScopes::getKnown().
     *
     * An unknown scope is refused, not dropped: dropping it would make a token that looks as if it granted
     * something and does not.
     *
     * THE ISOLATION RULE: scopes that act as one person never mix with back-office scopes. A token that held
     * both could read every customer's data while acting as one of them. Refused here, so it cannot come to
     * exist.
     *
     * @param array<array-key, mixed> $scopes What is no text counts as its text; an empty text is left out
     * @return list<string>
     * @throws KenedoValidationException For an unknown scope, for no scope at all and for the mix
     */
    #[LegacyName('ConfigboxApiTokenHelper::normaliseScopes')]
    public function normalise(array $scopes): array
    {
        $scopes = \array_map(fn (mixed $scope): string => \trim($this->toText($scope)), \array_values($scopes));

        $known = $this->scopes->getKnown();
        $clean = [];

        foreach ($scopes as $scope) {
            if ($scope === '') {
                continue;
            }

            if (!\in_array($scope, $known, true)) {
                throw new KenedoValidationException(
                    'Unknown permission "' . $scope . '". Known permissions are: ' . \implode(', ', $known) . '.',
                    [['field' => 'scopes', 'label' => 'Permissions', 'message' => 'Unknown permission "' . $scope . '".']]
                );
            }

            if (!\in_array($scope, $clean, true)) {
                $clean[] = $scope;
            }
        }

        $collapsed = [];

        foreach ($known as $candidate) {
            if (\in_array($candidate, $clean, true) && !$this->isCovered($candidate, $clean)) {
                $collapsed[] = $candidate;
            }
        }

        if (!$collapsed) {
            throw new KenedoValidationException('A key needs at least one permission. Known permissions are: ' . \implode(', ', $known) . '.');
        }

        $storefront = [];
        $backOffice = [];

        foreach ($collapsed as $scope) {
            if ($this->scopes->actsAsOnePerson($scope)) {
                $storefront[] = $scope;
            } else {
                $backOffice[] = $scope;
            }
        }

        if ($storefront && $backOffice) {
            throw new KenedoValidationException(
                'A key of a customer and a key of the store are two things: one acts as one customer, the other works across customers. Got permissions of a customer (' . \implode(', ', $storefront) . ') and of the store (' . \implode(', ', $backOffice) . ').',
                [['field' => 'scopes', 'label' => 'Permissions', 'message' => 'Permissions of a customer cannot be mixed with those of the store.']]
            );
        }

        return $collapsed;
    }

    /**
     * Whether a higher level of the same area is in the list: write covers read, order covers write and read.
     *
     * @param list<string> $scopes
     */
    protected function isCovered(string $scope, array $scopes): bool
    {
        $parsed = $this->scopes->parse($scope);

        if ($parsed === null) {
            return false;
        }

        [$area, $level] = $parsed;

        if ($level === TokenScopes::LEVEL_VIEW && \in_array($this->scopes->of($area, TokenScopes::LEVEL_MANAGE), $scopes, true)) {
            return true;
        }

        return \in_array($level, [TokenScopes::LEVEL_VIEW, TokenScopes::LEVEL_MANAGE], true) && \in_array($this->scopes->of($area, TokenScopes::LEVEL_ORDER), $scopes, true);
    }

    /**
     * An entry of a list as its text: a number as its digits, TRUE as "1", what is nothing as ''. A list or
     * an object that has no text is "Array" or "Object" - no scope, so it is named in the refusal.
     */
    protected function toText(mixed $scope): string
    {
        if (\is_string($scope)) {
            return $scope;
        }

        if ($scope === null || \is_scalar($scope) || $scope instanceof \Stringable) {
            return (string) $scope;
        }

        return \is_array($scope) ? 'Array' : 'Object';
    }
}
