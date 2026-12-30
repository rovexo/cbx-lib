<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientAccounts;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientRecords;
use Rovexo\CbxCore\Store\TimeZones\StoreZone;

/**
 * The accounts of people who work IN the back office: who they are, what to call them and how to write to them.
 *
 * Joomla and WordPress have one list of accounts: a back-office user is an account of the website like any
 * other, and everything here answers with the website's accounts. Magento keeps two: admin users (the back
 * office) and customers (the website), each with ids of their own. There an id of a setting like
 * `recommendation_supervisor` is an ADMIN user's, and a customer is never looked up - the same number is
 * somebody else there.
 *
 * Use it where the named person works in the back office. People who decide approvals or price quotes may work
 * on the website: theirs are the approval recipients' accounts.
 *
 * An id is a whole number, or a text as a form or a setting holds it.
 *
 * A store replaces this class with `CbxCustom\Store\BackOffice\BackOfficeAccounts`.
 */
class BackOfficeAccounts
{
    public function __construct(
        protected BackOfficeUsers $backOffice,
        protected HostUsers $hostUsers,
        protected RecipientAccounts $recipientAccounts,
        protected RecipientRecords $recipientRecords,
        protected StoreZone $storeZone
    ) {
    }

    /**
     * @return bool Whether the back office has users of its own (Magento)
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::areSeparate')]
    public function areSeparate(): bool
    {
        return !$this->backOffice->backOfficeUsersAreStorefrontAccounts();
    }

    /**
     * @return int The person at work: the admin user where the back office has its own, else the signed-in
     *             account; 0 for nobody
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::getCurrentUserId')]
    public function getCurrentUserId(): int
    {
        return $this->areSeparate() ? $this->backOffice->getBackOfficeUserId() : $this->hostUsers->getUserId();
    }

    /**
     * @return object|null id, name, email, username, language, blocked; null for no such account
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::getAccount')]
    public function getAccount(int|string $userId): ?object
    {
        if (!$this->areSeparate()) {
            return $this->getWebsiteAccount($userId);
        }

        if ((int) $userId === 0) {
            return null;
        }

        $contact = $this->backOffice->getBackOfficeUserContact((int) $userId);

        return ($contact !== null && $contact !== []) ? (object) $contact : null;
    }

    /**
     * The name to store or show for a back-office user - for the "who did it" of a record written in the back
     * office (staff activity, privacy requests, a withdrawal recorded by hand ...). Pair it with
     * getCurrentUserId(): where the back office has users of its own, the host's name for the id would be the
     * website's customer with the same number.
     *
     * @param int|string $userId An id from getCurrentUserId()
     * @return string '' for nobody or an unknown id
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::getFullName')]
    public function getFullName(int|string $userId): string
    {
        if ((int) $userId === 0) {
            return '';
        }

        if (!$this->areSeparate()) {
            // The website's accounts: a text that is no number is nobody's id, as the hosts have it
            return (\is_int($userId) || is_numeric($userId)) ? trim($this->hostUsers->getUserFullName((int) $userId)) : '';
        }

        $account = $this->getAccount($userId);
        $name = ($account !== null) ? ($account->name ?? null) : null;

        return \is_scalar($name) ? trim((string) $name) : '';
    }

    /**
     * The account as somebody to send a mail to.
     *
     * @return object|null email, name, platformUserId, canDecide, language, zone, and backOffice (true) for a user of a
     *                     back office with users of its own; null when the account is not there or blocked
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::getRecipient')]
    public function getRecipient(int|string $userId): ?object
    {
        if (!$this->areSeparate()) {
            return $this->getWebsiteRecipient($userId);
        }

        $account = $this->getAccount($userId);

        if ($account === null || !empty($account->blocked)) {
            return null;
        }

        return (object) [
            'email' => $account->email ?? null,
            'name' => $account->name ?? null,
            'platformUserId' => $account->id ?? null,
            'canDecide' => false,
            'language' => $account->language ?? null,
            'zone' => $this->getStoreZoneName(),
            'backOffice' => true,
        ];
    }

    /**
     * @return bool Whether the account can open ConfigBox in the back office (true where the host cannot say)
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::canOpenBackOffice')]
    public function canOpenBackOffice(int|string $userId): bool
    {
        if ($this->areSeparate()) {
            foreach ($this->backOffice->getBackOfficeUsers() as $user) {
                if (\is_scalar($user->id ?? null) && (int) $user->id === (int) $userId) {
                    return true;
                }
            }

            return false;
        }

        return $this->backOffice->isPlatformBackOfficeUser((int) $userId) ?? true;
    }

    /**
     * The website's account, where the back office's users are the website's accounts.
     */
    protected function getWebsiteAccount(int|string $userId): ?object
    {
        return $this->recipientAccounts->get($userId);
    }

    /**
     * The website's account as somebody to send a mail to; null when it is not there or blocked.
     */
    protected function getWebsiteRecipient(int|string $userId): ?object
    {
        return $this->recipientRecords->ofAccountId($userId);
    }

    /**
     * @return string The store's time zone, in which an admin user reads the times of a mail
     */
    protected function getStoreZoneName(): string
    {
        return $this->storeZone->getName();
    }
}
