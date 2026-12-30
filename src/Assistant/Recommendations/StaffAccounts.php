<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccountPicker;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The accounts of the people who work in the back office, for the recommendations: the website's accounts, or
 * the back office's own users where the host keeps two lists (Magento's admin users).
 *
 * It asks the services of the back office's accounts (BackOfficeAccounts, BackOfficeAccountPicker) and gives
 * their answers with the types the recommendations work with.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\StaffAccounts`.
 */
class StaffAccounts
{
    public function __construct(protected BackOfficeAccounts $backOffice, protected BackOfficeAccountPicker $accountPicker)
    {
    }

    /**
     * @return bool Whether the back office has users of its own, which are not the website's accounts
     */
    public function areSeparate(): bool
    {
        return $this->backOffice->areSeparate();
    }

    /**
     * @return int The person at work: the back-office user where the back office has its own, else the
     *             signed-in account; 0 for nobody
     */
    public function getCurrentId(): int
    {
        return $this->backOffice->getCurrentUserId();
    }

    /**
     * @return object|null id, name, email, username, language ('' = not set), blocked; null for no such account
     */
    public function get(int $userId): ?object
    {
        return $this->backOffice->getAccount($userId);
    }

    /**
     * The account as somebody to send a mail to.
     *
     * @return object|null email, name, platformUserId, canDecide, language, zone; null for no such account and
     *                     for a blocked one
     */
    public function getRecipient(int $userId): ?object
    {
        return $this->backOffice->getRecipient($userId);
    }

    /**
     * @return int The account with that e-mail address, 0 for none
     */
    public function findIdByEmail(string $email): int
    {
        return $this->accountPicker->findIdByEmail($email);
    }
}
