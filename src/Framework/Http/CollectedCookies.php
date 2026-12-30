<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * Keeps the cookies until the host takes them, for a host with responses of its own (Laravel, Symfony) and for a
 * process that answers many requests. The host names it in getServices():
 *
 *     Cookies::class => CollectedCookies::class,
 *
 * and takes the cookies when it makes its response, as the last thing before it returns that:
 *
 *     foreach (Cbx::get(Cookies::class)->take() as $cookie) {
 *         $response->headers->setCookie(...);
 *     }
 *
 * Each request has its own: Kernel::forgetRequest() lets go of it.
 */
class CollectedCookies implements Cookies
{
    /** @var array<string, Cookie> By name, path and domain */
    protected array $cookies = [];

    protected bool $taken = false;

    public function set(Cookie $cookie): void
    {
        $this->cookies[$cookie->name . ';' . $cookie->path . ';' . $cookie->domain] = $cookie;
    }

    public function canSet(): bool
    {
        return !$this->taken;
    }

    /**
     * @return list<Cookie> What was set. No cookie can be set for this answer any more
     */
    public function take(): array
    {
        $cookies = \array_values($this->cookies);
        $this->cookies = [];
        $this->taken = true;

        return $cookies;
    }
}
