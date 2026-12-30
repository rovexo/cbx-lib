<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The account that decides in this request: whoever is signed in, or - for a process that has no signed-in
 * user (test automation, a command run for somebody, a link in an e-mail) - the account it was told to act as.
 *
 * Acting for somebody holds for the rest of the request. The regional sales manager's narrowing follows it,
 * and what the request found out about who may decide is asked again.
 */
class ActingAccount
{
    /** @var int|string|null The account the request acts as; null: whoever is signed in */
    protected int|string|null $accountId = null;

    public function __construct(
        protected ApprovalHost $host,
        protected RegionalManagers $managers,
        protected DeciderMemory $memory
    ) {
    }

    /**
     * Decide as this account for the rest of the request.
     *
     * @param int|string|null $accountId Null: the signed-in user again
     */
    #[LegacyName('ConfigboxApprovals::actAs')]
    public function actAs(int|string|null $accountId): void
    {
        $this->accountId = $accountId;
        $this->managers->actAs($accountId);
        $this->memory->forget();
    }

    /**
     * @return bool Whether this request decides for somebody named (actAs()), not for whoever is signed in
     */
    #[LegacyName('ConfigboxApprovals::isActingForSomebody')]
    public function isActingForSomebody(): bool
    {
        return $this->accountId !== null;
    }

    /**
     * @return int|string The account deciding in this request: actAs()'s, else the signed-in one (0: nobody)
     */
    #[LegacyName('ConfigboxApprovals::getCurrentUserId')]
    public function getId(): int|string
    {
        return $this->accountId ?? $this->host->getSignedInId();
    }
}
