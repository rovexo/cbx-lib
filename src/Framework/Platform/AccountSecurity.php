<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The second sign-in step (an authenticator app, backup codes) and passkeys, kept where the host keeps
 * them: a factor set up on ConfigBox's page works on the host's own sign-in and the other way round.
 *
 * Only on a host that has at least one of the two: ask the container whether it has this interface.
 *
 * A factor, as getSignInFactors() describes it - never with its secret:
 *   id          string    the host's id for it, unique per account ("mfa:12", "passkey:...")
 *   kind        string    authenticator | backup_codes | passkey | other
 *   title       string    what the person named it
 *   createdAt   string    'Y-m-d H:i:s' UTC, '' when unknown
 *   lastUsedAt  string    'Y-m-d H:i:s' UTC, '' when never
 *   remaining   int|null  backup codes not used yet (backup_codes only)
 *   checkedHere bool      whether ConfigBox's sign-in page can check it (an `other` factor is checked on
 *                         the host's own page, getSecondSignInStepUrl())
 */
interface AccountSecurity
{
    /**
     * @return array{secondFactor: bool, passkeys: bool} secondFactor: authenticator app and backup codes;
     *         passkeys: for signing in without a password and as a second step
     */
    #[PlatformMethod('getAccountSecuritySupport')]
    public function getAccountSecuritySupport(): array;

    /**
     * @return list<array<string, mixed>> The account's factors (see above), backup codes as one entry
     */
    #[PlatformMethod('getSignInFactors')]
    public function getSignInFactors(int $platformUserId): array;

    /**
     * Whether a sign-in with this account's password must be followed by a second step: the rule the
     * host's own sign-in applies.
     */
    #[PlatformMethod('needsSecondSignInStep')]
    public function needsSecondSignInStep(int $platformUserId): bool;

    /**
     * Begins adding an authenticator app: a new secret, kept by the host for this session until
     * confirmAuthenticatorSetup() (asking again gives the same secret).
     *
     * @param string $accountLabel What the app shows next to the codes (the e-mail address)
     * @param string $issuer The store's name, shown above it
     * @return array{secret: string, uri: string} secret: base32, for typing in; uri: otpauth://, for the QR code
     */
    #[PlatformMethod('startAuthenticatorSetup')]
    public function startAuthenticatorSetup(int $platformUserId, string $accountLabel, string $issuer): array;

    /**
     * Finishes adding an authenticator app once the person typed a code the app shows.
     *
     * @return array{ok: bool, factorId: string, backupCodes: list<string>, message: string} backupCodes only
     *         when this made the account's first ones (shown once); message says why not
     */
    #[PlatformMethod('confirmAuthenticatorSetup')]
    public function confirmAuthenticatorSetup(int $platformUserId, string $code, string $title): array;

    /**
     * Replaces the account's backup codes with new ones (the old ones stop working).
     *
     * @return list<string> The new codes: the only time they are handed out
     */
    #[PlatformMethod('createBackupCodes')]
    public function createBackupCodes(int $platformUserId): array;

    /**
     * Checks a code of the second sign-in step. A backup code is used up by a correct check.
     *
     * @param string $kind authenticator | backup_code
     */
    #[PlatformMethod('checkSecondFactorCode')]
    public function checkSecondFactorCode(int $platformUserId, string $kind, string $code): bool;

    /**
     * @param string $factorId An id getSignInFactors() gave for this account
     */
    #[PlatformMethod('removeSignInFactor')]
    public function removeSignInFactor(int $platformUserId, string $factorId): bool;

    /**
     * Removes every factor of the account: for somebody who lost their phone.
     */
    #[PlatformMethod('removeAllSignInFactors')]
    public function removeAllSignInFactors(int $platformUserId): bool;

    /**
     * Begins adding a passkey for the account that is signed in.
     *
     * @return string PublicKeyCredentialCreationOptions as JSON; '' when not possible
     */
    #[PlatformMethod('getPasskeyRegistrationOptions')]
    public function getPasskeyRegistrationOptions(int $platformUserId): string;

    /**
     * Finishes adding a passkey with what the browser answered.
     *
     * @param string $response base64 of the JSON the page made of the credential
     * @param string $title '' for the host's default name
     * @return array{ok: bool, factorId: string, message: string}
     */
    #[PlatformMethod('savePasskey')]
    public function savePasskey(int $platformUserId, string $response, string $title): array;

    #[PlatformMethod('renamePasskey')]
    public function renamePasskey(int $platformUserId, string $factorId, string $title): bool;

    /**
     * Begins a passkey sign-in (or second step) for an account.
     *
     * @return string PublicKeyCredentialRequestOptions as JSON; '' when the account has no passkey
     */
    #[PlatformMethod('getPasskeySignInOptions')]
    public function getPasskeySignInOptions(int $platformUserId): string;

    /**
     * Checks what the browser answered against the options of getPasskeySignInOptions().
     *
     * @param string $response base64 of the JSON the page made of the assertion
     */
    #[PlatformMethod('checkPasskeySignIn')]
    public function checkPasskeySignIn(int $platformUserId, string $response): bool;

    /**
     * Tells the host that the account just signed in passed the second step, so that the host's own
     * check does not ask again in this session. Called right after HostUsers::login().
     */
    #[PlatformMethod('confirmSecondSignInStep')]
    public function confirmSecondSignInStep(): void;

    /**
     * Signs an account out everywhere: every session, and every "keep me signed in".
     */
    #[PlatformMethod('endAllSessions')]
    public function endAllSessions(int $platformUserId): void;

    /**
     * The host's own page for the second step, for a factor ConfigBox cannot check.
     *
     * @param string $returnUrl Where to go afterwards (an address of this site)
     * @return string '' when the host has none
     */
    #[PlatformMethod('getSecondSignInStepUrl')]
    public function getSecondSignInStepUrl(string $returnUrl): string;
}
