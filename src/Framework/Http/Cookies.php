<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * Where the cookies of an answer go. CBX sets them through this and never with PHP's setcookie(), so that a host which
 * has responses of its own can put them there.
 *
 *     Cbx::get(Cookies::class)->set(new Cookie('name', 'value', \time() + 3600));
 *
 * CBX comes with two: PhpCookies, which is used unless the host says otherwise, and CollectedCookies for a host that
 * makes the response itself.
 */
interface Cookies
{
    /**
     * A second cookie of the same name, path and domain takes the place of the first in the browser.
     */
    public function set(Cookie $cookie): void;

    /**
     * Whether a cookie still reaches the browser. False once the head of the answer is on its way: the session then
     * begins none that nobody could come back to.
     */
    public function canSet(): bool;
}
