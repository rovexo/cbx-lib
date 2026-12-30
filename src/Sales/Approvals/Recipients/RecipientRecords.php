<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use stdClass;

/**
 * One person to tell, as the senders take them: the record RecipientNotifications::notify() hands to the
 * sender of a mail.
 *
 *   email, name, platformUserId (0 for an address without an account), canDecide (whether the account decides
 *   the store's approvals), language ('' = the store's), zone (the account's own time zone, else the customer
 *   record's behind the address, else the store's)
 *
 * For senders that pick the people themselves (who prices quotes, a regional sales manager, a buyer).
 */
class RecipientRecords
{
    public function __construct(
        protected RecipientAccounts $accounts,
        protected StoreDeciders $deciders,
        protected HostAccounts $host,
        protected RecipientZones $zones
    ) {
    }

    /**
     * @param int|string $accountId The host's account id
     * @return object|null null when the account is not there or blocked
     */
    #[LegacyName('ConfigboxApprovalRecipients::forAccountId')]
    public function ofAccountId(int|string $accountId): ?object
    {
        $account = $accountId ? $this->accounts->get($accountId) : null;

        return ($account !== null && !self::isBlocked($account)) ? $this->ofAccount($account) : null;
    }

    /**
     * A single address somebody else picked (a regional sales manager's, a buyer's) - the account behind it
     * where there is one.
     */
    #[LegacyName('ConfigboxApprovalRecipients::forAddress')]
    public function ofAddress(string $email): object
    {
        $accountId = $this->accounts->findIdByEmail($email);
        $account = $accountId ? $this->accounts->get($accountId) : null;

        if ($account !== null && !self::isBlocked($account)) {
            return $this->ofAccount($account);
        }

        $recipient = new stdClass();
        $recipient->email = $email;
        $recipient->name = '';
        $recipient->platformUserId = 0;
        $recipient->canDecide = false;
        $recipient->language = '';
        $recipient->zone = $this->zones->getForEmail($email);

        return $recipient;
    }

    /**
     * @param object $account RecipientAccounts::get()
     */
    public function ofAccount(object $account): object
    {
        $values = new Row(\get_object_vars($account));
        $accountId = $values->raw('id');
        $accountId = (\is_int($accountId) || \is_string($accountId)) ? $accountId : 0;

        $recipient = new stdClass();
        $recipient->email = $values->string('email');
        $recipient->name = $values->string('name');
        $recipient->platformUserId = $values->raw('id');
        $recipient->canDecide = $this->deciders->mayDecide($accountId);
        $recipient->language = $values->string('language');
        $recipient->zone = $this->getZone($accountId, $values->string('email'));

        return $recipient;
    }

    /**
     * @return string The account's own zone, else the customer record's, else the store's
     */
    protected function getZone(int|string $accountId, string $email): string
    {
        $own = $this->host->getOwnTimeZone($accountId);

        if ($this->zones->isValid($own)) {
            return $own;
        }

        return $this->zones->getForEmail($email);
    }

    protected static function isBlocked(object $account): bool
    {
        return !empty(\get_object_vars($account)['blocked']);
    }
}
