<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use ConfigboxPasswordRules;
use ConfigboxUserHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Customer\AccountRegistration;
use Rovexo\CbxCore\Customer\CustomerErrors;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\HostAccountSync;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Store\TimeZones\PostedZone;

/**
 * A visitor who applies for a company account gets a shop account with the application.
 */
class ApplicantAccounts
{
    /** The customer record's column => the form's field it is filled from */
    protected const CUSTOMER_FIELDS = [
        'billing_email' => 'account_email',
        'billing_first_name' => 'account_first_name',
        'billing_last_name' => 'account_last_name',
    ];

    public function __construct(
        protected Customers $customers,
        protected RequestCustomer $requestCustomer,
        protected AccountRegistration $registration,
        protected CustomerErrors $errors,
        protected HostUsers $hostUsers,
        protected RequestParty $requestParty,
        protected PostedZone $postedZone,
        protected HostAccountSync $sync
    ) {
    }

    /**
     * What is missing or wrong about the account a visitor asks for - every field, not the first. The same
     * check, with the same words, as the sales partner request makes.
     *
     * @param array<array-key, mixed> $account account_first_name, account_last_name, account_email
     * @param string $password2 The password once more
     * @return array<string, string> Field name => what to tell the person; empty when all is well
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getAccountIssues')]
    public function getIssues(array $account, string $password, string $password2): array
    {
        $issues = [];
        $email = self::toText($account['account_email'] ?? null);

        if (($account['account_first_name'] ?? null) === '') {
            $issues['account_first_name'] = KText::_('COMMERCE2_PARTNER_ISSUE_FIRST_NAME', 'Please enter your first name.');
        }

        if (($account['account_last_name'] ?? null) === '') {
            $issues['account_last_name'] = KText::_('COMMERCE2_PARTNER_ISSUE_LAST_NAME', 'Please enter your last name.');
        }

        if (($account['account_email'] ?? null) === '') {
            $issues['account_email'] = KText::_('COMMERCE2_PARTNER_ISSUE_EMAIL', 'Please enter your e-mail address.');
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $issues['account_email'] = KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.');
        } elseif ((int) $this->customers->getIdByEmail($email) !== 0) {
            $issues['account_email'] = KText::_('COMMERCE2_PARTNER_ACCOUNT_EXISTS', 'There is an account with this e-mail address already. Please sign in and send your application from there.');
        }

        if ($password === '') {
            $issues['account_password'] = KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD', 'Please choose a password.');
        } elseif ($this->getPasswordProblem($password, $email) !== '') {
            $issues['account_password'] = $this->getPasswordProblem($password, $email);
        } elseif ($password !== $password2) {
            $issues['account_password2'] = KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD_REPEAT', 'The two passwords are not the same.');
        }

        return $issues;
    }

    /**
     * Gives a visitor who applies a shop account and signs them in - what the shop's own registration does.
     *
     * @param array<array-key, mixed> $account account_first_name, account_last_name, account_email (checked
     *                                         by getIssues())
     * @return int The person's party
     * @throws KenedoValidationException When the host refuses the account, or the sign-in fails
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::registerApplicant')]
    public function register(array $account, string $password): int
    {
        $customerId = $this->requestCustomer->getId();

        if ($customerId === 0) {
            $customerId = $this->customers->create();
            $this->requestCustomer->setId($customerId);
        }

        $customer = $this->customers->get(($customerId !== 0) ? $customerId : null);

        if ($customer === null) {
            throw new KenedoValidationException((string) $this->errors->getMessage());
        }

        foreach (static::CUSTOMER_FIELDS as $column => $field) {
            $customer->{$column} = $account[$field] ?? null;
        }

        $registration = $this->registration->register($customer, ($password !== '' && $password !== '0') ? $password : null, false, $this->assignsGroups());

        if ($registration === null) {
            throw new KenedoValidationException((string) $this->errors->getMessage());
        }

        if (!$this->hostUsers->login(self::toText($registration->username ?? null))) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_ACCOUNT_NO_LOGIN', 'Your account was created, but we could not sign you in. Please sign in and send your application again.'));
        }

        // Not every host tells ConfigBox of the sign-in in this request (Magento does with the next one). The
        // customer's record is needed now: the mails about the request go to its address.
        $this->sync->sync(true);

        // The "Time zone" of the form (preselected from the browser) - on the record the sign-in settled on,
        // which is not always the one the visitor had before
        $this->storeTimeZone($this->requestCustomer->getId());

        return $this->requestParty->getOrCreateId();
    }

    /**
     * @return string What is wrong with a password by the store's rules; '' when it is fine
     */
    protected function getPasswordProblem(string $password, string $email): string
    {
        $problem = ConfigboxPasswordRules::getProblem($password, $email);

        return \is_string($problem) ? $problem : '';
    }

    /**
     * @return bool Whether a new account gets the customer group's host user groups (a switch of the old
     *              customer class that callers still set)
     */
    protected function assignsGroups(): bool
    {
        return (bool) ConfigboxUserHelper::$assignGroupsOnCreation;
    }

    /**
     * Keeps the time zone the form sent on the customer's record.
     */
    protected function storeTimeZone(int $customerId): void
    {
        $this->postedZone->store($customerId);
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
