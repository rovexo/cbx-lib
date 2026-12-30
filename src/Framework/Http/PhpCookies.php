<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * Hands each cookie to PHP, which sends it with the headers of the answer.
 */
class PhpCookies implements Cookies
{
    public function set(Cookie $cookie): void
    {
        \setcookie($cookie->name, $cookie->value, $this->getOptions($cookie));
    }

    public function canSet(): bool
    {
        return !\headers_sent();
    }

    /**
     * @return array{expires: int, path: string, domain: string, secure: bool, httponly: bool, samesite: 'Lax'|'Strict'|'None'}
     */
    protected function getOptions(Cookie $cookie): array
    {
        return [
            'expires' => $cookie->expires,
            'path' => $cookie->path,
            'domain' => $cookie->domain,
            'secure' => $cookie->secure,
            'httponly' => $cookie->httpOnly,
            'samesite' => match (\strtolower($cookie->sameSite)) {
                'none' => 'None',
                'strict' => 'Strict',
                default => 'Lax',
            },
        ];
    }
}
