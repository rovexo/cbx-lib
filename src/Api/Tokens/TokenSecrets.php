<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The secret half of a token: making it, and the form it is stored in.
 *
 * THE TOKEN: `cbx_<id>_<secret>`. The prefix makes a leaked token recognisable as one (secret scanners match
 * on prefixes). The id is the row's, so checking a token is one read by the primary key and not a scan. The
 * secret is 43 characters, base64url of 32 bytes of the system's secure random numbers; it is never stored.
 *
 * ONLY THE SHA-256 OF THE SECRET IS STORED, so nothing can show a token again. No salt and no slow hash on
 * purpose: those protect passwords, which people choose and others can guess. This secret is 256 bits without
 * a pattern - there is nothing to guess, and a slow hash would cost every API request a round of it.
 */
class TokenSecrets
{
    /** Marks the text as a ConfigBox API token, for people and for secret scanners */
    public const PREFIX = 'cbx';

    /** Bytes of randomness in the secret: 32 are 256 bits */
    public const SECRET_BYTES = 32;

    /**
     * The form a secret is stored in: its SHA-256 in small hexadecimal letters, 64 characters. The OAuth
     * helper stores its own secrets the same way.
     */
    #[LegacyName('ConfigboxApiTokenHelper::hashSecret')]
    public function hash(string $secret): string
    {
        return \hash('sha256', $secret);
    }

    /**
     * A new secret, in letters that pass an address, a header and a shell without quoting.
     *
     * @param int $bytes How many random bytes it is made of
     * @throws \Random\RandomException When the system has no secure random numbers: no token is better than
     *                                 one that can be guessed
     * @throws \ValueError For less than one byte
     */
    #[LegacyName('ConfigboxApiTokenHelper::randomUrlToken')]
    public function random(int $bytes = self::SECRET_BYTES): string
    {
        if ($bytes < 1) {
            throw new \ValueError('A secret is made of one random byte at least, not of ' . $bytes);
        }

        return $this->base64Url(\random_bytes($bytes));
    }

    /**
     * @return string The token as its holder presents it
     */
    public function toToken(int $id, string $secret): string
    {
        return self::PREFIX . '_' . $id . '_' . $secret;
    }

    /**
     * Takes a presented token apart.
     *
     * @return array{id: int, secret: string}|null Null for a text that is no token of ours
     */
    public function split(string $token): ?array
    {
        $parts = \explode('_', $token, 3);

        if (\count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            return null;
        }

        // An id that is no number would be 0 after a cast and find no row; checked all the same, so that it
        // is refused on purpose and not by luck
        if ($parts[1] === '' || !\ctype_digit($parts[1]) || $parts[2] === '') {
            return null;
        }

        return ['id' => (int) $parts[1], 'secret' => $parts[2]];
    }

    /**
     * base64url (RFC 4648, section 5) without the padding, which carries nothing and is the one character of
     * base64 that needs escaping in an address.
     */
    protected function base64Url(string $bytes): string
    {
        return \rtrim(\strtr(\base64_encode($bytes), '+/', '-_'), '=');
    }
}
