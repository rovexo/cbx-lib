<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoPlatform;
use KLog;
use KText;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Signing a customer in and out: checking a password, signing in the account a request just made or proved
 * otherwise, ending the session, and whether the visitor is a signed-in customer.
 *
 * The host signs in; ConfigBox's session follows it (HostAccountSync).
 */
class SignIns
{
    public function __construct(
        protected RequestCustomer $requestCustomer,
        protected Customers $customers,
        protected CustomerErrors $errors,
        protected SuspendedAccounts $suspendedAccounts,
        protected SignInRequirement $requirement
    ) {
    }

    /**
     * Whether a password is the one of a customer's host account.
     *
     * @param int $customerId 0 for the customer of the request
     * @param string $secretKey The code of a second sign-in step, where the account has one
     */
    #[LegacyName('ConfigboxUserHelper::authenticateUser')]
    public function authenticate(int $customerId, string $password, string $secretKey = ''): bool
    {
        $customer = Row::of($this->customers->get($customerId, false));

        if ($customer === null) {
            return false;
        }

        $platform = KenedoPlatform::p();

        // The account this customer is linked to, where the host can check one by its ID
        if (!empty($customer->raw('platform_user_id')) && \method_exists($platform, 'authenticateAccount')) {
            $answer = $platform->authenticateAccount($customer->raw('platform_user_id'), $password, $secretKey);

            // Null from a host that has no such check: the e-mail address is asked, below
            if ($answer !== null) {
                return (bool) $answer;
            }
        }

        return (bool) $platform->authenticate($customer->string('billing_email'), $password, $secretKey);
    }

    /**
     * Signs a customer in WITHOUT a password - for the account a request just made or proved otherwise (a
     * registration in the checkout, an accepted invitation, a punchout session).
     *
     * An account with a second sign-in step (Customer\AccountSecurity) is not signed in this way: the password-less
     * sign-in would skip it. The customer signs in themselves. A punchout session is the exception - the buyer's
     * system proved itself with the punchout credentials.
     *
     * Nobody signs in nobody: for 0 and for an id without a record nothing is asked of the host, the session
     * stays as it was and the answer is false. (0 is not "the customer of the request" here.)
     *
     * @param int $customerId The customer to sign in
     * @param bool $skipSecondStepCheck True only for a sign-in that proves itself another way (punchout)
     */
    #[LegacyName('ConfigboxUserHelper::loginUser')]
    public function signIn(int $customerId, bool $skipSecondStepCheck = false): bool
    {
        // Customers::get() reads 0 as the customer of the request - a caller whose id came out empty would sign
        // in whoever the session happens to act as
        if ($customerId <= 0) {
            return false;
        }

        $customer = Row::of($this->customers->get($customerId, false));

        if ($customer === null) {
            return false;
        }

        if (!$customer->raw('platform_user_id')) {
            return false;
        }

        $hostAccountId = $customer->int('platform_user_id');

        // Suspended by their company: no way in, PunchOut and invitations included.
        if ($this->suspendedAccounts->isAccountSuspended($hostAccountId)) {
            KLog::log('Customer ' . $customerId . ' was not signed in: their company suspended the account.', 'info');

            return false;
        }

        $platform = KenedoPlatform::p();

        if (!$skipSecondStepCheck && $this->requirement->needsSecondStep($hostAccountId)) {
            KLog::log('Customer ' . $customerId . ' was not signed in without a password: the account has a second sign-in step.', 'custom_account_security');

            return false;
        }

        if (!$platform->login($platform->getUserName($hostAccountId))) {
            return false;
        }

        $this->requestCustomer->setId($customerId);

        return true;
    }

    /**
     * Ends the ConfigBox session of the visitor. Not in the back office, where the customer session holds nobody.
     */
    #[LegacyName('ConfigboxUserHelper::logoutUser')]
    public function signOut(): void
    {
        if ($this->requestCustomer->isInBackOffice()) {
            return;
        }

        $this->requestCustomer->endSession();
    }

    /**
     * Whether the visitor is a signed-in customer: signed in for the HOST, and the ConfigBox session acts as a
     * registered (not temporary) customer. The one answer every storefront page that says "signed in" or "please
     * sign in" should give - the host's session is the one that decides (HostAccountSync makes ConfigBox's follow
     * it). The ConfigBox half alone is not enough: on a host that does not sync on every request (WordPress),
     * ConfigBox's session can outlive the host's.
     *
     * Never true in the back office, where the customer session holds nobody.
     */
    #[LegacyName('ConfigboxUserHelper::isSignedInCustomer')]
    public function isSignedIn(): bool
    {
        if ($this->requestCustomer->isInBackOffice() || !$this->requestCustomer->isSignedInAtHost()) {
            return false;
        }

        $customer = Row::of($this->customers->get());

        return $customer !== null && !empty($customer->raw('id')) && $customer->int('is_temporary') === 0;
    }

    /**
     * For the host's own sign-in form (Joomla's authentication plugin): says whether an e-mail address and a
     * password are a customer's, and fills in what the host needs to sign their account in. It is an answer to the
     * host, not a way to sign somebody in - authenticate() checks a password.
     *
     * As it always was: an address nobody registered with is checked against the customer of the request.
     *
     * @param array<array-key, mixed> $credentials username (the e-mail address) and password
     * @param object $response The host's answer object: status (1 success, 4 failure), error_message, and on
     *                         success email, fullname, username, language
     * @return bool|null True for the right password; false for a wrong one, with the response saying so; null where
     *                   there is no customer to check (the response is left alone)
     */
    #[LegacyName('ConfigboxUserHelper::onAuthenticate')]
    public function onAuthenticate(array $credentials, object $response): ?bool
    {
        if (empty($credentials['username']) || empty($credentials['password'])) {
            return $this->refuse($response);
        }

        $username = $credentials['username'];
        $customer = Row::of($this->customers->get($this->customers->getIdByEmail(\is_scalar($username) ? (string) $username : ''), false));

        if ($customer === null) {
            $this->errors->add(KText::_('Username or password incorrect.'));

            return null;
        }

        $platform = KenedoPlatform::p();
        $passwordEncoded = $platform->getUserPasswordEncoded($customer->raw('platform_user_id'));

        if (!$passwordEncoded || !$platform->passwordsMatch($credentials['password'], $passwordEncoded)) {
            return $this->refuse($response);
        }

        $this->set($response, 'status', 1);
        $this->set($response, 'error_message', '');
        $this->set($response, 'email', $customer->raw('billing_email'));
        $this->set($response, 'fullname', $customer->string('billing_first_name') . ' ' . $customer->string('billing_last_name'));
        $this->set($response, 'username', 'dummy');
        $this->set($response, 'language', $customer->raw('language_tag'));

        if (!empty($customer->raw('platform_user_id'))) {
            $hostUsername = $platform->getUserName($customer->raw('platform_user_id'));
            if ($hostUsername) {
                $this->set($response, 'username', $hostUsername);
            }
        }

        return true;
    }

    protected function refuse(object $response): bool
    {
        $this->errors->add(KText::_('Username or password incorrect.'));
        $this->set($response, 'status', 4);
        $this->set($response, 'error_message', '');

        return false;
    }

    /**
     * The host's answer object is the host's: its fields are not declared here.
     */
    protected function set(object $response, string $field, mixed $value): void
    {
        $response->{$field} = $value;
    }
}
