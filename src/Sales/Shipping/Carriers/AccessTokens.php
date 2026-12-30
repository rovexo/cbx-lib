<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * The carriers' access tokens of this request, so that prices and tracking of one account sign in once.
 */
class AccessTokens
{
    /** Seconds before its end a token is no longer used */
    protected const MARGIN = 60;

    /** @var array<string, array{token: string, until: int}> */
    protected array $tokens = [];

    public function find(string $key): ?string
    {
        $entry = $this->tokens[$key] ?? null;

        return ($entry !== null && $entry['until'] > \time()) ? $entry['token'] : null;
    }

    public function keep(string $key, string $token, int $seconds): void
    {
        $this->tokens[$key] = ['token' => $token, 'until' => \time() + $seconds - self::MARGIN];
    }
}
