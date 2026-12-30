<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use ConfigboxLicenseVerifier;

/**
 * Checks a signed token of the licence server (an entitlement or a nudge): the signature, the header and the
 * claims. Only a token that passes here changes anything.
 *
 * It asks the verifier from before the namespaces (ConfigboxLicenseVerifier, which hands the check to the
 * encoded engine where that has one). Tests put a class in its place that knows made-up tokens.
 */
class TokenVerifier
{
    /** The header `typ` of a nudge */
    public const TYP_NUDGE = 'cbx-nudge+jwt';

    /**
     * @param array<string, mixed> $expect Optional: typ (an entitlement without it), aud, host, nonce, minIat
     * @return array<array-key, mixed>|null The payload, or null for a token that is refused (getLastError())
     */
    public function verify(string $token, array $expect = []): ?array
    {
        $payload = ConfigboxLicenseVerifier::verify($token, $expect);

        return \is_array($payload) ? $payload : null;
    }

    /**
     * @return string `CODE: message` of the last refusal; '' when the last token passed
     */
    public function getLastError(): string
    {
        return Claims::text(ConfigboxLicenseVerifier::getLastError());
    }

    /**
     * The payload of a token WITHOUT checking anything - for showing what a refused token said.
     *
     * @return array<array-key, mixed>|null
     */
    public function peek(string $token): ?array
    {
        $payload = ConfigboxLicenseVerifier::peek($token);

        return \is_array($payload) ? $payload : null;
    }

    /**
     * @return string Bytes in the base64 form of URLs, as a token and a nonce carry them
     */
    public function encode(string $bytes): string
    {
        return Claims::text(ConfigboxLicenseVerifier::base64UrlEncode($bytes));
    }
}
