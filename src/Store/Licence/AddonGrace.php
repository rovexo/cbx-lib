<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * THE GRACE: a stored token that cannot be used right now never switches the add-ons off at once.
 *
 * Two cases, nothing else:
 *
 *  - The stored token verifies (it is this installation's) but is past its `exp`: what it grants stays on until
 *    `exp` + GRACE_SECONDS. A denial, a suspended or ended licence, an add-on that ended - all of it still
 *    applies; only the `exp` is stretched.
 *  - The stored token was refused for a reason that says nothing about the licence (GRACE_ERRORS: written for
 *    another address or key of this store, or not valid yet): the add-ons THIS installation (its identity: key
 *    and address) had by its last strictly verified token stay on, until that token's `exp` (at most
 *    VERIFIED_MAX_SECONDS after it was issued) + GRACE_SECONDS. A copied database on a new address has no
 *    record of its own and gets nothing; a token of the test key counts only while the development mode is on.
 *
 * A token that verifies and is not expired always decides alone: the grace never overrules it.
 */
class AddonGrace
{
    /** How long the add-ons of an unusable stored token stay on, past its `exp` */
    public const GRACE_SECONDS = 86400;

    /** A recorded token counts for at most this long after it was issued (the production `exp`) */
    public const VERIFIED_MAX_SECONDS = 259200;

    /** How many identities' records are kept */
    public const VERIFIED_MAX_RECORDS = 4;

    /**
     * Why a stored token may be refused without that saying anything about the licence: it belongs to another
     * address or key of this store (a request under another host name, a key just entered), or the clocks
     * disagree. A broken signature, an unknown key or a malformed token get no grace.
     *
     * @var list<string>
     */
    public const GRACE_ERRORS = ['BAD_AUD', 'BAD_HOST', 'NOT_YET_VALID'];

    /** The verified token's add-ons were recorded (or found recorded) in this request */
    protected bool $noted = false;

    public function __construct(
        protected LicenceServer $server,
        protected StoredEntitlement $stored,
        protected EntitlementAddons $entitlementAddons,
        protected InstallationIdentity $identity,
        protected LicenceVariables $variables,
        protected LicenceClock $clock
    ) {
    }

    /**
     * @return int Until when the add-ons of an unusable stored token stay on (Unix time); 0 when no grace
     *             applies now
     */
    #[LegacyName('ConfigboxLicense::getGraceEnd')]
    public function getEnd(): int
    {
        if (!$this->server->isEnforced()) {
            return 0;
        }

        $entitlement = $this->stored->get();
        $now = $this->clock->now();

        if ($entitlement !== null) {
            $exp = isset($entitlement['exp']) ? Claims::int($entitlement['exp']) : 0;

            if ($exp <= 0 || $exp >= $now || !empty($entitlement['denial'])) {
                return 0;
            }

            $end = $exp + self::GRACE_SECONDS;

            return ($end > $now) ? $end : 0;
        }

        $record = $this->getVerifiedRecord();

        if ($record === null) {
            return 0;
        }

        $end = \min($record['exp'], $record['iat'] + self::VERIFIED_MAX_SECONDS) + self::GRACE_SECONDS;

        return ($end > $now) ? $end : 0;
    }

    /**
     * @param string $addon One of Addons::ALL
     * @return bool Whether the add-on is on by the grace
     */
    public function covers(string $addon): bool
    {
        if ($this->getEnd() === 0) {
            return false;
        }

        if ($this->stored->get() !== null) {
            return $this->entitlementAddons->get($addon) !== null && $this->entitlementAddons->areOn(true);
        }

        $record = $this->getVerifiedRecord();

        return $record !== null && \in_array($addon, $record['addons'], true);
    }

    /**
     * Records what the stored token grants THIS installation, read strictly (never by the grace, so the grace
     * cannot renew itself) - once per token: only when the token verifies, is not past its `exp`, and was not
     * recorded yet. Keeps the records of a few identities (a store reached under more than one address),
     * dropping those whose grace is over.
     */
    public function noteVerified(): void
    {
        if ($this->noted) {
            return;
        }

        $this->noted = true;

        $entitlement = $this->stored->get();
        $now = $this->clock->now();

        if ($entitlement === null || !isset($entitlement['iat'], $entitlement['exp']) || Claims::int($entitlement['exp']) < $now) {
            return;
        }

        $identity = $this->identity->get()['identity'];
        $records = $this->getVerifiedRecords();
        $iat = Claims::int($entitlement['iat']);

        if (isset($records[$identity]) && $records[$identity]['iat'] === $iat) {
            return;
        }

        $addons = [];

        foreach (Addons::ALL as $addon) {
            if ($this->entitlementAddons->hasStrictly($addon)) {
                $addons[] = $addon;
            }
        }

        unset($records[$identity]);

        foreach ($records as $id => $record) {
            if (\min($record['exp'], $record['iat'] + self::VERIFIED_MAX_SECONDS) + self::GRACE_SECONDS < $now) {
                unset($records[$id]);
            }
        }

        $records[$identity] = [
            'iat' => $iat,
            'exp' => Claims::int($entitlement['exp']),
            'test' => (isset($entitlement['env']) && $entitlement['env'] === 'test'),
            'addons' => $addons,
        ];

        // The newest few
        \uasort($records, static fn (array $a, array $b): int => $b['iat'] - $a['iat']);
        $records = \array_slice($records, 0, self::VERIFIED_MAX_RECORDS, true);

        $this->variables->set(LicenceVariables::VERIFIED, (string) \json_encode($records));
    }

    /**
     * Forgets that the token's add-ons were recorded in this request.
     */
    public function forget(): void
    {
        $this->noted = false;
    }

    /**
     * This installation's record of its last strictly verified token - only while the stored token is refused
     * for one of GRACE_ERRORS.
     *
     * @return array{iat: int, exp: int, test: bool, addons: list<string>}|null
     */
    protected function getVerifiedRecord(): ?array
    {
        if ($this->stored->get() !== null) {
            return null;
        }

        $code = (string) \strtok($this->stored->getError(), ':');

        if (!\in_array($code, static::GRACE_ERRORS, true)) {
            return null;
        }

        $records = $this->getVerifiedRecords();
        $identity = $this->identity->get()['identity'];

        if (!isset($records[$identity])) {
            return null;
        }

        $record = $records[$identity];

        if ($record['test'] && !$this->server->isDevModeOn()) {
            return null;
        }

        return $record;
    }

    /**
     * @return array<string, array{iat: int, exp: int, test: bool, addons: list<string>}> By identity
     */
    protected function getVerifiedRecords(): array
    {
        $clean = [];

        foreach (Claims::decode($this->variables->get(LicenceVariables::VERIFIED)) as $identity => $record) {
            if (\is_array($record) && isset($record['iat'], $record['exp']) && isset($record['addons']) && \is_array($record['addons'])) {
                $clean[(string) $identity] = [
                    'iat' => Claims::int($record['iat']),
                    'exp' => Claims::int($record['exp']),
                    'test' => !empty($record['test']),
                    'addons' => $this->getAddonsAmong($record['addons']),
                ];
            }
        }

        return $clean;
    }

    /**
     * @param array<array-key, mixed> $recorded
     * @return list<string> The add-ons a record names, in the order of Addons::ALL
     */
    protected function getAddonsAmong(array $recorded): array
    {
        $recorded = \array_map(static fn (mixed $value): string => Claims::text($value), $recorded);

        return \array_values(\array_intersect(Addons::ALL, $recorded));
    }
}
