<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a request has found out about the regional scope, dropped in one call: who the scope is asked for
 * (ManagerIdentity) and what they see (VisibleIds). After a manager's record or a company was stored, and when
 * the request goes on as somebody else.
 */
class ScopeMemory
{
    public function __construct(protected ManagerIdentity $identity, protected VisibleIds $visible)
    {
    }

    /**
     * Makes the next questions find out again.
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::flushCache')]
    public function forget(): void
    {
        $this->identity->forget();
        $this->visible->forget();
    }

    /**
     * The request goes on as somebody else: the same as forget(). It has a name of its own because the class
     * from before the namespaces had two. Both drop who asks and what was looked up for them (sales partners,
     * requests, people).
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::forget')]
    public function forgetActor(): void
    {
        $this->forget();
    }
}
