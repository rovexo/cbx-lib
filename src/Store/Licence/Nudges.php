<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The nudge (spec §7.6): the website tells this installation that its licence changed. A nudge is a signed
 * token for this installation, recent. It carries no entitlement - only a reason to pull - so a forged or
 * replayed one can at most cause one extra call (rate-limited).
 */
class Nudges
{
    /** How old a nudge may be, in seconds either way */
    public const MAX_AGE_SECONDS = 600;

    public function __construct(
        protected InstallationIdentity $identity,
        protected TokenVerifier $verifier,
        protected LicenceVariables $variables,
        protected LicenceMemory $memory,
        protected LicenceClock $clock
    ) {
    }

    /**
     * @return array{ok: bool, code: string, message: string} ACCEPTED: the licence is checked right after the
     *         answer (the hint makes the daily check due)
     */
    #[LegacyName('ConfigboxLicense::acceptNudge')]
    public function accept(string $token): array
    {
        $payload = $this->verifier->verify($token, [
            'typ' => TokenVerifier::TYP_NUDGE,
            'aud' => $this->identity->get()['identity'],
        ]);

        if ($payload === null) {
            return CheckResult::of(false, 'INVALID_NUDGE', $this->verifier->getLastError());
        }

        $now = $this->clock->now();

        if (!isset($payload['iat']) || \abs($now - Claims::int($payload['iat'])) > self::MAX_AGE_SECONDS) {
            return CheckResult::of(false, 'STALE_NUDGE', 'The nudge is older than ten minutes.');
        }

        $this->variables->set(LicenceVariables::REFRESH_HINT, (string) $now);
        $this->memory->forget();

        return CheckResult::of(true, 'ACCEPTED', 'The licence is checked right after this answer.');
    }
}
