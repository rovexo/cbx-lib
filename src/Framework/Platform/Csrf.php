<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The host's token against forged requests: a form posts it, and the host (or ConfigBox, where the
 * host leaves that to it) checks it.
 */
interface Csrf
{
    /**
     * @return string The name of the request parameter that carries the token
     */
    #[PlatformMethod('getCsrfTokenName')]
    public function getCsrfTokenName(): string;

    /**
     * @return string The parameter's value; '' on a host that does not check a token of its own
     */
    #[PlatformMethod('getCsrfTokenValue')]
    public function getCsrfTokenValue(): string;
}
