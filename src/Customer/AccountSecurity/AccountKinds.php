<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The kinds of account the store sets a sign-in policy for, and which one a customer is.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\AccountKinds`.
 */
class AccountKinds
{
    /** Somebody who works for the store: in the back office, or as an approver on the website */
    public const STAFF = 'staff';

    /** A person of a sales partner */
    public const PARTNER = 'partner';

    /** A member of a buying company */
    public const COMPANY = 'company';

    /** Everybody else */
    public const PERSONAL = 'personal';

    /** @var list<string> */
    public const ALL = [self::STAFF, self::PARTNER, self::COMPANY, self::PERSONAL];

    public function __construct(
        protected Customers $customers,
        protected StaffAccounts $staff,
        protected Parties $parties,
        protected Partners $partners,
        protected Memberships $memberships
    ) {
    }

    /**
     * @return array<string, string> kind => label
     */
    #[LegacyName('ConfigboxAccountSecurity::getKindLabels')]
    public function getLabels(): array
    {
        return [
            self::STAFF => (string) KText::_('ACCOUNT_SECURITY_KIND_STAFF', 'Store staff'),
            self::PARTNER => (string) KText::_('ACCOUNT_SECURITY_KIND_PARTNER', 'Sales partners'),
            self::COMPANY => (string) KText::_('ACCOUNT_SECURITY_KIND_COMPANY', 'Company accounts'),
            self::PERSONAL => (string) KText::_('ACCOUNT_SECURITY_KIND_PERSONAL', 'Personal accounts'),
        ];
    }

    /**
     * The kind of an account of the host, with a customer record or without.
     */
    public function getOfHostAccount(int|string $hostAccountId): string
    {
        if ($this->staff->isStaff($hostAccountId)) {
            return self::STAFF;
        }

        $customerId = (int) $this->customers->getIdByHostAccount((int) $hostAccountId);

        return ($customerId !== 0) ? $this->getOf($customerId) : self::PERSONAL;
    }

    /**
     * What kind of account a customer record is - the strictest that applies: somebody who works in the back
     * office is staff, whatever else they are.
     *
     * As it always was: the account is the one of the customer record, and for 0 that is the record of the
     * request's customer, while the sales partner and the buying company are looked up for the id as given.
     *
     * @param int $customerId 0 for the customer of the request
     * @return string One of ALL
     */
    #[LegacyName('ConfigboxAccountSecurity::getAccountKind')]
    public function getOf(int $customerId): string
    {
        $customer = Row::of($this->customers->get($customerId, false));
        $hostAccountId = ($customer !== null) ? $customer->raw('platform_user_id') : null;

        if (empty($hostAccountId)) {
            return self::PERSONAL;
        }

        if (\is_scalar($hostAccountId) && $this->staff->isStaff((string) $hostAccountId)) {
            return self::STAFF;
        }

        try {
            $partyId = (int) $this->parties->getIdOfCustomer($customerId, false);

            if ($partyId !== 0) {
                if ($this->partners->getOfParty($partyId) !== null) {
                    return self::PARTNER;
                }

                if ($this->memberships->getOf($partyId) !== null) {
                    return self::COMPANY;
                }
            }
        } catch (Exception $e) {
            KLog::log('Could not tell the kind of account of customer ' . $customerId . ': ' . $e->getMessage(), 'warning');
        }

        return self::PERSONAL;
    }
}
