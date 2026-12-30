<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Website;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn;
use Rovexo\CbxCore\Sales\Approvals\DeciderMemory;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeMemory;

/**
 * Whether this request works for somebody of the staff who signed in on the website (StaffSignIn).
 *
 * While it does, the request is theirs alone: their rights count, decisions are recorded as theirs, and the customer who
 * may be signed in on the same browser is nobody.
 */
class StaffAtWork
{
    protected int $userId = 0;

    public function __construct(
        protected AccessCheck $access,
        protected DeciderMemory $deciders,
        protected ScopeMemory $scope,
        protected ?BackOfficeSignIn $host = null
    ) {
    }

    /**
     * @return int The user of the back office; 0 when nobody of the staff works in this request
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    public function isWorking(): bool
    {
        return $this->userId !== 0;
    }

    /**
     * Does a piece of work as the user, and ends it also when the work fails.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function runAs(int $userId, callable $work): mixed
    {
        $this->change($userId);

        try {
            return $work();
        } finally {
            $this->change(0);
        }
    }

    protected function change(int $userId): void
    {
        $this->host?->workAsBackOfficeUser($userId);
        $this->userId = ($this->host !== null) ? $userId : 0;

        // What was found out so far was found out for somebody else
        $this->access->forget();
        $this->deciders->forget();
        $this->scope->forgetActor();
    }
}
