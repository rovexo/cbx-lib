<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * Whether an account is suspended by its company: by a buying company's administrator, a sales partner's
 * supervisor or the store.
 *
 * A suspended person cannot sign in, a session they have ends with their next step in the shop, and their API
 * keys and AI agent connections are refused. The places people come in by ask here: the sign-in, the
 * synchronisation with the host's account on every storefront request, and the check of a presented token.
 *
 * An account's answer is remembered for the request - one indexed statement per account. Memberships::forget()
 * does not drop it: a suspension set or lifted in a request counts from the next one. forget() drops it.
 */
class SuspendedAccounts
{
    /** @var array<int, bool> The host's account id => whether it is suspended */
    protected array $ofAccounts = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int $hostAccountId The id of the host's user account (`#__cbx_party`.`platform_user_id`)
     * @return bool false also for no account, and where the tables have no suspensions yet (before the
     *              update 3.8.235)
     */
    #[LegacyName('ConfigboxCommerce2Mandate::isSuspendedPlatformUser')]
    public function isAccountSuspended(int $hostAccountId): bool
    {
        if ($hostAccountId <= 0) {
            return false;
        }

        if (!\array_key_exists($hostAccountId, $this->ofAccounts)) {
            try {
                $this->ofAccounts[$hostAccountId] = ((int) $this->database->getValue(
                    "SELECT r.`id` FROM `#__cbx_party` AS p
                    JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id`
                    WHERE p.`platform_user_id` = :account AND r.`relation` = 'works_at' AND r.`suspended_at` IS NOT NULL
                    AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
                    LIMIT 1",
                    ['account' => $hostAccountId]
                ) > 0);
            } catch (Throwable) {
                // Before the update 3.8.235 there is no suspension
                $this->ofAccounts[$hostAccountId] = false;
            }
        }

        return $this->ofAccounts[$hostAccountId];
    }

    /**
     * @param int $customerId The id of a customer record (`#__cbx_users`)
     * @return bool Whether the account the record belongs to is suspended; false for a record without an account
     */
    #[LegacyName('ConfigboxCommerce2Mandate::isSuspendedCbUser')]
    public function isCustomerSuspended(int $customerId): bool
    {
        if ($customerId <= 0) {
            return false;
        }

        return $this->isAccountSuspended((int) $this->database->getValue('SELECT `platform_user_id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => $customerId]));
    }

    /**
     * @return string What a suspended person reads when they try to sign in, or are signed out
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getSuspendedMessage')]
    public function getMessage(): string
    {
        return KText::_('COMMERCE2_COMPANY_SUSPENDED_SIGNIN', 'An administrator of your company suspended this account. Please contact them if you need access again.');
    }

    /**
     * Makes the next question read the tables again.
     */
    public function forget(): void
    {
        $this->ofAccounts = [];
    }
}
