<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * THE CHECK: pulls the entitlement from the licence server and stores it when it verifies.
 *
 * The licence server answers a POST with an Ed25519-signed entitlement (JWS). Only a token that verifies for
 * this installation and answers this request (the nonce) changes anything; it is stored as it came. A failed
 * check keeps the stored entitlement, records the failure, and is retried an hour later at the earliest
 * (DailyCheck). Never call refresh() before a visitor's response has been sent (DailyCheck::runAfterResponse(),
 * the console, Check now in the back office).
 */
class LicenceCheck
{
    /** Check now and the nudge: one call a minute at most */
    public const RATE_LIMIT_SECONDS = 60;

    /** The lease of the lock that keeps parallel requests from all calling */
    public const LOCK_LEASE = 60;

    public function __construct(
        protected LicenceServer $server,
        protected CheckReadiness $readiness,
        protected CheckRequest $request,
        protected LicenceTransport $transport,
        protected TokenVerifier $verifier,
        protected LicenceVariables $variables,
        protected InstallationIdentity $identity,
        protected InstallationAddress $address,
        protected LicenceMemory $memory,
        protected AddonHistory $history,
        protected LicenceClock $clock
    ) {
    }

    /**
     * Pulls the entitlement from the licence server.
     *
     * @param string $trigger daily | manual | nudge | key_changed | install
     * @return array{ok: bool, code: string, message: string}
     */
    #[LegacyName('ConfigboxLicense::refresh')]
    public function refresh(string $trigger = 'daily'): array
    {
        $url = $this->server->getUrl();

        if ($url === '') {
            return CheckResult::of(false, 'NO_SERVER', 'No licence server is configured.');
        }

        // Nothing the server could answer - no request, no failure recorded, the schedule unchanged
        $notReady = $this->readiness->get();

        if ($notReady !== null) {
            return $notReady;
        }

        if (!$this->acquireLock()) {
            return CheckResult::of(false, 'BUSY', 'Another request is checking the licence right now.');
        }

        try {
            $result = $this->pull($url, $trigger);
        } catch (Throwable $e) {
            $result = $this->recordFailure('EXCEPTION', $e->getMessage());
        }

        $this->variables->set(LicenceVariables::LOCK, '0');
        $this->memory->forget();

        if ($result['ok']) {
            $this->history->noteChanges();
        }

        return $result;
    }

    /**
     * Check now: the licence screen's button, the "could not check" notice, a saved key. One a minute.
     *
     * @param string $trigger manual | key_changed | install
     * @return array{ok: bool, code: string, message: string}
     */
    #[LegacyName('ConfigboxLicense::checkNow')]
    public function checkNow(string $trigger = 'manual'): array
    {
        // Not ready changes nothing - not even the lock (refresh() answers the same)
        if ($this->server->getUrl() !== '') {
            $notReady = $this->readiness->get();

            if ($notReady !== null) {
                return $notReady;
            }
        }

        $since = $this->clock->now() - (int) $this->variables->get(LicenceVariables::LAST_ATTEMPT);

        if ($trigger === 'manual' && $since < self::RATE_LIMIT_SECONDS) {
            return CheckResult::of(false, 'RATE_LIMITED', \str_replace(
                '{seconds}',
                (string) (self::RATE_LIMIT_SECONDS - $since),
                KText::_('LICENCE_CHECK_RATE_LIMITED', 'The licence was checked a moment ago. Try again in {seconds} seconds.')
            ));
        }

        $this->variables->set(LicenceVariables::LOCK, '0');

        return $this->refresh($trigger);
    }

    /**
     * @return array{ok: bool, code: string, message: string}
     */
    protected function pull(string $url, string $trigger): array
    {
        $this->variables->set(LicenceVariables::LAST_ATTEMPT, (string) $this->clock->now());

        $identity = $this->identity->get();
        $nonce = $this->makeNonce();

        $response = $this->transport->post($url . '/v1/entitlement', (string) \json_encode($this->request->make($trigger, $nonce)), 'application/json');

        if ($response['status'] === 0) {
            return $this->recordFailure('UNREACHABLE', $response['error']);
        }

        $decoded = \json_decode($response['body'], true);

        if ($response['status'] !== 200) {
            $code = (\is_array($decoded) && !empty($decoded['code'])) ? Claims::text($decoded['code']) : 'HTTP_' . $response['status'];
            $detail = (\is_array($decoded) && !empty($decoded['detail'])) ? Claims::text($decoded['detail']) : 'The licence server answered ' . $response['status'] . '.';

            return $this->recordFailure($code, $detail);
        }

        if (!\is_array($decoded) || empty($decoded['entitlement']) || !\is_string($decoded['entitlement'])) {
            return $this->recordFailure('BAD_RESPONSE', 'The licence server sent no entitlement.');
        }

        $payload = $this->verifier->verify($decoded['entitlement'], [
            'aud' => $identity['identity'],
            'host' => $this->address->getHostOf($identity['siteUrl']),
            'nonce' => $nonce,
        ]);

        if ($payload === null) {
            $error = $this->verifier->getLastError();
            KLog::log('Licence: the licence server sent an entitlement that does not verify - discarded, the stored one stays. ' . $error, 'warning');

            return $this->recordFailure('BAD_TOKEN', $error);
        }

        $this->store($decoded['entitlement'], $payload);

        return CheckResult::of(true, 'OK', KText::_('LICENCE_CHECK_OK', 'Licence checked just now.'));
    }

    /**
     * Stores a verified entitlement and marks the day as checked.
     *
     * @param array<array-key, mixed> $payload
     */
    protected function store(string $token, array $payload): void
    {
        $now = $this->clock->now();

        $this->variables->set(LicenceVariables::ENTITLEMENT, $token);
        $this->variables->set(LicenceVariables::ENTITLEMENT_IAT, (string) (isset($payload['iat']) ? Claims::int($payload['iat']) : $now));
        $this->variables->set(LicenceVariables::CHECKED_ON, $this->clock->today());
        $this->variables->set(LicenceVariables::LAST_SUCCESS, (string) $now);
        $this->variables->set(LicenceVariables::LAST_ERROR, '');
        $this->variables->set(LicenceVariables::FIRST_FAILURE, '0');
        $this->variables->set(LicenceVariables::REFRESH_HINT, '0');
    }

    /**
     * A failed check changes nothing but the record: the stored entitlement keeps applying.
     *
     * @return array{ok: bool, code: string, message: string}
     */
    protected function recordFailure(string $code, string $message): array
    {
        $this->variables->set(LicenceVariables::LAST_ERROR, $code . ': ' . $message);

        if ((int) $this->variables->get(LicenceVariables::FIRST_FAILURE) <= 0) {
            $this->variables->set(LicenceVariables::FIRST_FAILURE, (string) $this->clock->now());
        }

        KLog::log('Licence: the check failed (' . $code . '). ' . $message . ' The stored entitlement keeps applying; the next attempt is an hour later at the earliest.', 'warning');

        $text = ($code === 'KEY_UNKNOWN')
            ? KText::_('LICENCE_NOTICE_KEY_UNKNOWN_TITLE', 'Your licence key was not recognised.')
            : KText::_('LICENCE_CHECK_FAILED', 'The licence server could not be reached. Try again later.');

        return CheckResult::of(false, $code, $text);
    }

    /**
     * Takes the lease. Not atomic, and need not be: two requests that both call cost one extra call.
     */
    protected function acquireLock(): bool
    {
        $now = $this->clock->now();
        $held = (int) $this->variables->read(LicenceVariables::LOCK);

        if ($held > 0 && ($now - $held) < self::LOCK_LEASE) {
            return false;
        }

        $this->variables->set(LicenceVariables::LOCK, (string) $now);

        return true;
    }

    /**
     * @return string What the answer has to carry to count as the answer to this request
     */
    protected function makeNonce(): string
    {
        return $this->verifier->encode(\random_bytes(16));
    }
}
