<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

/**
 * What a request found out about who decides the store's approvals, so the host is asked once per account.
 *
 * It is forgotten when a permission, a list or a website group changes (StoreDeciders::forget()) and when the
 * request goes on to decide as somebody else (ActingAccount::actAs()).
 */
class DeciderMemory
{
    /** @var array<string, bool> Account id (a back-office user of its own: backoffice:<id>) => may decide */
    protected array $answers = [];

    public function has(string $key): bool
    {
        return isset($this->answers[$key]);
    }

    public function get(string $key): bool
    {
        return $this->answers[$key] ?? false;
    }

    /**
     * @return bool The answer, as it was given
     */
    public function keep(string $key, bool $mayDecide): bool
    {
        return $this->answers[$key] = $mayDecide;
    }

    public function forget(): void
    {
        $this->answers = [];
    }
}
