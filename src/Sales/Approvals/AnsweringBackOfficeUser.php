<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

/**
 * The back-office user whose work on a quote this request is, where the back office has users of its own (Magento's
 * admin): the platform's account is nobody in that request. An answer to a request, a price of a line and an
 * internal note are recorded with that user's id and a mark that says where the id belongs (`..._in_back_office`).
 *
 * Nobody for an API token or the command line (no back-office user), nor for somebody acting for another
 * (ActingAccount::actAs()).
 */
class AnsweringBackOfficeUser
{
    public function __construct(protected ApprovalHost $host, protected ActingAccount $acting)
    {
    }

    /**
     * @param int $byUserId The account of the website that did it, 0 for none
     * @return int The back-office user who did it; 0 when it was that account or nobody
     */
    public function getId(int $byUserId = 0): int
    {
        if ($byUserId !== 0 || !$this->host->hasOwnBackOfficeUsers() || $this->acting->isActingForSomebody() || (int) $this->host->getSignedInId() !== 0) {
            return 0;
        }

        return $this->host->getBackOfficeUserId();
    }
}
