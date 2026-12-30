<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use KLog;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Throwable;

/**
 * What an open request for help means for an account: whether its password alone may let somebody in, and whether its keys
 * and connected apps rest.
 */
class OpenResets
{
    public function __construct(protected HelpRequestStore $store, protected HostFactors $host, protected BackOfficeUsers $backOfficeUsers)
    {
    }

    /**
     * Whether the sign-in was reset and the person has not set up a new passkey or app: only the link from the e-mail
     * goes on from here.
     */
    public function waitsForLink(int|string $accountId): bool
    {
        $request = $this->find($accountId);

        if ($request === null || !$request->isReset()) {
            return false;
        }

        if ($this->hasFactor($accountId)) {
            // Set up on a page of the host
            $this->finish($accountId);

            return false;
        }

        return true;
    }

    /**
     * Whether the person's keys and connected apps rest: the device was stolen, and the sign-in is not set up again.
     */
    public function isPaused(int|string $accountId): bool
    {
        return $this->find($accountId)->isStolen ?? false;
    }

    /**
     * The same for the keys of somebody who works in the back office. Where the back office has users of its own
     * (Magento), their sign-in is the host's, and a request with their number is a customer's.
     */
    public function isStaffPaused(int $backOfficeUserId): bool
    {
        return $this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts() && $this->isPaused($backOfficeUserId);
    }

    /**
     * Somebody who asked for help signed in with their second step after all. Not for a stolen device: that may be the
     * thief.
     */
    public function finishUnlessStolen(int|string $accountId): void
    {
        $request = $this->find($accountId);

        if ($request !== null && !$request->isStolen) {
            $this->finish($accountId);
        }
    }

    /**
     * The person has a way in again: nothing waits any more.
     */
    public function finish(int|string $accountId): void
    {
        try {
            $this->store->finish($accountId);
        } catch (Throwable $e) {
            KLog::log('The request for help of account ' . $accountId . ' could not be closed: ' . $e->getMessage(), 'error');
        }
    }

    protected function hasFactor(int|string $accountId): bool
    {
        foreach ($this->host->getOf($accountId) as $factor) {
            if (($factor['kind'] ?? null) !== 'backup_codes') {
                return true;
            }
        }

        return false;
    }

    /**
     * The table is asked at every sign-in: one that cannot be read must not shut everybody out.
     */
    protected function find(int|string $accountId): ?HelpRequest
    {
        if (empty($accountId)) {
            return null;
        }

        try {
            return $this->store->getOpenOf($accountId);
        } catch (Throwable $e) {
            KLog::log('The requests for help at sign-in could not be read: ' . $e->getMessage(), 'error');

            return null;
        }
    }
}
