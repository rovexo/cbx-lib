<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use ConfigboxPasswordSetup;
use ConfigboxPrivacy;
use ConfigboxSetupGroups;
use KenedoObserver;
use KenedoPlatform;
use KLink;
use KLog;
use KText;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;
use Throwable;

/**
 * Keeps ConfigBox's customers in step with the host's accounts.
 *
 * ConfigBox has its own notion of a customer - a #__cbx_users row, remembered in the ConfigBox session - and
 * the host has its own: a Joomla user, a WordPress user, a Magento customer. The row's `platform_user_id` is the
 * link. This class makes the session follow the host's signed-in account (sync(), meant for the start of every
 * storefront request) and answers the host's events: an account signed in (onSignIn()), was stored (onStored()),
 * was deleted (onDeleted()).
 */
class HostAccountSync
{
    /** The event that may keep a customer record from being made for a host account, see mayMakeCustomer() */
    public const EVENT_BEFORE_CUSTOMER_IS_MADE = 'onCbxCustomerBeforeMadeForAccount';

    /** The occasions on which a customer record is made for a host account: a storefront request of the signed-in account */
    public const OCCASION_REQUEST = 'request';

    /** ..the account signs in at the host */
    public const OCCASION_SIGN_IN = 'signIn';

    /** ..the host stores the account */
    public const OCCASION_STORED = 'stored';

    /** Whether sync() has run in this request (it is called per request, by design) */
    protected bool $synced = false;

    /** The page the last sync() wants asked again, if any */
    protected ?string $pageToAskAgain = null;

    public function __construct(
        protected RequestCustomer $requestCustomer,
        protected Customers $customers,
        protected OrderOwnership $orderOwnership,
        protected AccountRegistration $registration,
        protected CurrencyContext $currency,
        protected CurrentRequest $currentRequest,
        protected Parties $parties,
        protected SchemaReader $schema,
        protected SuspendedAccounts $suspendedAccounts
    ) {
    }

    /**
     * The customer of a host account: the one there is, or a new one. Null when there is none and a store's
     * observer keeps one from being made; 0 when one could not be made.
     *
     * @param string $occasion One of the OCCASION_ constants
     */
    protected function findOrMakeCustomer(int $hostAccountId, string $occasion): ?int
    {
        $customerId = $this->customers->getIdByHostAccount($hostAccountId);

        if ($customerId !== null) {
            return $customerId;
        }

        if (!$this->mayMakeCustomer($hostAccountId, $occasion)) {
            KLog::log('No ConfigBox user was made for platform user ' . $hostAccountId . ' (' . $occasion . '): an observer of ' . static::EVENT_BEFORE_CUSTOMER_IS_MADE . ' said no.', 'debug');

            return null;
        }

        return $this->customers->create();
    }

    /**
     * Whether a customer record may be made for a host account that has none. Asks the event
     * onCbxCustomerBeforeMadeForAccount(bool &$make, int $hostAccountId, string $occasion): an observer sets
     * $make to false for an account that shall stay without a record (staff who sign in on the storefront, say).
     * Such an account is signed in at the host and a visitor to ConfigBox: no customer group of its own, no
     * orders, the default group's prices.
     */
    protected function mayMakeCustomer(int $hostAccountId, string $occasion): bool
    {
        $make = true;
        KenedoObserver::triggerEvent(static::EVENT_BEFORE_CUSTOMER_IS_MADE, [&$make, $hostAccountId, $occasion]);

        // An observer may have set anything: what reads as "no" keeps the record from being made
        return \filter_var($make, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Makes the session act as the customer of the account that is signed in on the host:
     *
     *  - signed in, session already acting as that customer: nothing to do (the common case)
     *  - signed in, session acting as a GUEST (the visitor configured, then signed in): the customer is found by the
     *    account or created, name and e-mail are copied from the host, and the guest's carts and orders move over
     *  - signed in, session acting as ANOTHER customer (one browser, two accounts): the session switches; nothing
     *    moves, that cart was theirs
     *  - NOT signed in, session still acting as a customer with an account: a sign-out happened. The session lets go
     *    of the customer and the cart, so the next person at that browser starts as a guest
     *  - signed in with an account its company suspended: the host signs it out, with the reason said. A page the
     *    browser asked for should be asked again, so it shows signed out: getPageToAskAgain() names it
     *
     * The name arrives through the host's getUserProfile() where it has one (Magento keeps first and last name
     * apart), else through its full name, split on the last space.
     *
     * Never in the back office, where the customer session holds nobody. Once per request unless forced - a caller
     * that knows the host's sign-in state changed mid-request passes $force.
     *
     * @return int The customer the session acts as afterwards; 0 for a guest without a record
     */
    #[LegacyName('ConfigboxUserHelper::syncWithPlatformUser')]
    public function sync(bool $force = false): int
    {
        $this->pageToAskAgain = null;

        if ($this->requestCustomer->isInBackOffice()) {
            return $this->requestCustomer->getId();
        }

        if ($this->synced && !$force) {
            return $this->requestCustomer->getId();
        }

        $this->synced = true;

        $platform = KenedoPlatform::p();
        $hostAccountId = $this->requestCustomer->getHostAccountId();

        // Suspended by their company while signed in (or signed in on the host's own login page, which ConfigBox
        // does not see on WordPress and Magento): the session ends here, on every host, with the reason said.
        if ($hostAccountId !== 0 && $this->suspendedAccounts->isAccountSuspended($hostAccountId)) {
            $platform->logout();
            $this->requestCustomer->detach();
            $platform->sendSystemMessage($this->suspendedAccounts->getMessage(), 'error');
            KLog::log('Platform user ' . $hostAccountId . ' is suspended by their company; signed out.', 'info');

            // The host drew this page's header with the account it had loaded already: a page the browser asked for
            // is asked again, so it shows signed out, with the message. (No loop: the next request has nobody
            // signed in.)
            $request = $this->currentRequest->get();
            $address = $request->getServer('REQUEST_URI');

            if ($request->getServer('REQUEST_METHOD') === 'GET' && empty($request->getServer('HTTP_X_REQUESTED_WITH')) && !empty($address)) {
                $this->pageToAskAgain = $address;
            }

            return 0;
        }

        $sessionCustomerId = $this->requestCustomer->getId();
        $sessionCustomer = ($sessionCustomerId !== 0) ? Row::of($this->customers->get($sessionCustomerId, false)) : null;
        $sessionHostAccountId = ($sessionCustomer !== null) ? $sessionCustomer->int('platform_user_id') : 0;

        // Nobody signed in
        if ($hostAccountId === 0) {
            // ..and the session still acts as a customer: that customer signed out. Detach.
            if ($sessionHostAccountId !== 0) {
                $this->requestCustomer->detach();
                KLog::log('Platform user ' . $sessionHostAccountId . ' is no longer signed in; detached the ConfigBox session from user ' . $sessionCustomerId . '.', 'debug');
            }

            return 0;
        }

        // Signed in, and the session already acts as this customer
        if ($sessionHostAccountId === $hostAccountId) {
            return $sessionCustomerId;
        }

        // Signed in, and the session acts as a guest or as somebody else: bind it to this customer
        $customerId = $this->findOrMakeCustomer($hostAccountId, static::OCCASION_REQUEST);

        // The store keeps this account without a customer record (see mayMakeCustomer()). The session is not this
        // account's then: somebody else's customer is let go, a guest stays the guest they are.
        if ($customerId === null) {
            if ($sessionHostAccountId !== 0) {
                $this->requestCustomer->detach();

                return 0;
            }

            return $sessionCustomerId;
        }

        if ($customerId === 0) {
            KLog::log('Could not create a ConfigBox user for platform user ' . $hostAccountId . '; the session stays as it was.', 'error');

            return $sessionCustomerId;
        }

        $profile = \method_exists($platform, 'getUserProfile') ? $platform->getUserProfile($hostAccountId) : null;

        if (\is_array($profile)) {
            $profile = new Row($profile);
            $firstName = $profile->string('first_name');
            $lastName = $profile->string('last_name');
            $email = $profile->string('email');
        } else {
            $fullName = $platform->getUserFullName($hostAccountId);
            $nameParts = \explode(' ', \trim(\is_scalar($fullName) ? (string) $fullName : ''));
            $lastName = (string) \array_pop($nameParts);
            $firstName = \implode(' ', $nameParts);
            $email = '';
        }

        if ($email === '') {
            $username = $platform->getUserName($hostAccountId);
            $username = \is_scalar($username) ? (string) $username : '';
            if (\filter_var($username, FILTER_VALIDATE_EMAIL) == $username) {
                $email = $username;
            }
        }

        $passwordEncoded = $platform->getUserPasswordEncoded($hostAccountId);
        $this->link($customerId, $hostAccountId, $firstName, $lastName, $email, \is_scalar($passwordEncoded) ? (string) $passwordEncoded : '');

        $this->requestCustomer->setId($customerId);

        // A guest's carts and orders follow them into their account; another customer's stay theirs.
        if ($sessionCustomerId !== 0 && $sessionCustomerId !== $customerId && $sessionHostAccountId === 0) {
            $this->orderOwnership->move($sessionCustomerId, $customerId);
        } elseif ($sessionCustomerId !== 0 && $sessionCustomerId !== $customerId) {
            $this->requestCustomer->forgetCart();
        }

        $this->customers->forget($customerId);

        KLog::log('ConfigBox session now acts as user ' . $customerId . ' for platform user ' . $hostAccountId . ' (was user ' . $sessionCustomerId . ').', 'debug');

        return $customerId;
    }

    /**
     * The address of the page the last sync() wants asked again (it signed a suspended account out while the host
     * had drawn the page for it already). The caller redirects there - a service does not.
     *
     * @return string|null Null when there is nothing to ask again
     */
    public function getPageToAskAgain(): ?string
    {
        return $this->pageToAskAgain;
    }

    /**
     * The next sync() runs again, forced or not.
     */
    public function forget(): void
    {
        $this->synced = false;
        $this->pageToAskAgain = null;
    }

    /**
     * The host's event "an account signed in" (Joomla's user plugin). Makes the session act as the account's
     * customer - found by the account or created -, copies name and e-mail from the host, moves the carts and orders
     * of the customer the session acted as before, puts the account into the website group of its kind and applies
     * its preferred currency.
     *
     * @param array<array-key, mixed> $hostUser What the host says about the account: username, name or fullname, email
     * @return bool False for an account its company suspended - the host reads it as a failed sign-in
     */
    #[LegacyName('ConfigboxUserHelper::onLoginUser')]
    public function onSignIn(array $hostUser): bool
    {
        if ($this->requestCustomer->isInBackOffice()) {
            return true;
        }

        $platform = KenedoPlatform::p();

        // Remember old user id
        $previousCustomerId = $this->requestCustomer->getIdSnapshot() ?? 0;

        $username = $hostUser['username'] ?? null;
        // A user name nobody has gives no account: account 0, which nobody suspended
        $hostAccountId = $platform->getUserIdByUsername($username);
        $hostAccountId = \is_scalar($hostAccountId) ? (int) $hostAccountId : 0;

        // Suspended by their company: the host's own login page is refused too. Should a host carry on anyway,
        // sync() signs the account out again with its next request.
        if ($this->suspendedAccounts->isAccountSuspended($hostAccountId)) {
            $platform->sendSystemMessage($this->suspendedAccounts->getMessage(), 'error');

            return false;
        }

        // See if there is a customer with that host account; if there is none, create one
        $customerId = $this->findOrMakeCustomer($hostAccountId, static::OCCASION_SIGN_IN);

        // The store keeps this account without a customer record: the account is signed in at the host and that is
        // all. sync() looks at the session with the next request.
        if ($customerId === null) {
            $this->forget();

            return true;
        }

        $fullName = '';

        if (!empty($hostUser['name'])) {
            $fullName = $hostUser['name'];
        } elseif (!empty($hostUser['fullname'])) {
            $fullName = $hostUser['fullname'];
        }

        [$firstName, $lastName] = $this->splitName(\is_scalar($fullName) ? (string) $fullName : '');

        // If the host didn't send over the account's e-mail address, but the user name appears to be one, then use
        // that.
        $email = $hostUser['email'] ?? '';

        if (empty($email) && \is_string($username) && \filter_var($username, FILTER_VALIDATE_EMAIL) == $username) {
            $email = $username;
        }

        $passwordEncoded = $platform->getUserPasswordEncoded($hostAccountId);

        $this->link(
            $customerId,
            $hostAccountId,
            $firstName,
            $lastName,
            (!empty($email) && \is_scalar($email)) ? (string) $email : '',
            \is_scalar($passwordEncoded) ? (string) $passwordEncoded : ''
        );

        $this->requestCustomer->setId($customerId);

        // If user id changed, update old user's records
        if ($previousCustomerId !== 0) {
            $this->orderOwnership->move($previousCustomerId, $customerId);
        }

        // The account's user group for its kind - once the store set the groups up (dashboard checklist).
        ConfigboxSetupGroups::applyToAccount($hostAccountId);

        // The storefront shows the account's preferred currency from now on.
        $this->currency->applyPreferred($customerId);

        return true;
    }

    /**
     * The host's event "an account was stored" (Joomla's user plugin). The account's customer - found by the account
     * or created - gets the account's name, e-mail address and password hash and is no longer temporary; the event
     * onConfigBoxUpdateUserInfo (the customer's record) is fired.
     *
     * Not while AccountRegistration registers the account: its caller links the customer's record itself.
     *
     * @param array<array-key, mixed> $hostUser What the host says about the account: id, name, email, password (the hash)
     * @param bool $isNew Whether the account was just made. An existing account saved in the website's own user
     *                    screen keeps its groups from then on (ConfigboxSetupGroups::leaveAutomatic())
     * @return bool Always true
     */
    #[LegacyName('ConfigboxUserHelper::onAfterStoreUser')]
    public function onStored(array $hostUser, bool $isNew): bool
    {
        $account = new Row($hostUser);
        $db = KenedoPlatform::getDb();

        // An administrator saved an existing account in the website's own user screen: its groups are theirs now -
        // the store takes none of them away by itself any more.
        if (!$isNew && !empty($hostUser['id']) && $this->requestCustomer->isInBackOffice() && $this->schema->hasTable('#__cbx_website_group_auto')) {
            $db->setPreparedQuery('DELETE FROM `#__cbx_website_group_auto` WHERE `platform_user_id` = :user', ['user' => $account->string('id')]);
            $db->query();
        }

        if ($this->registration->isUnderWay()) {
            return true;
        }

        // See if there is a customer with that host account; if there is none, create one
        $customerId = $this->findOrMakeCustomer($account->int('id'), static::OCCASION_STORED);

        // The store keeps this account without a customer record: nothing to write
        if ($customerId === null) {
            return true;
        }

        [$firstName, $lastName] = $this->splitName($account->string('name'));

        $this->write($customerId, $account->int('id'), $this->getAddressFields($customerId, $firstName, $lastName, $account->string('email')), $account->string('password'));

        if ($customerId !== 0) {
            $this->customers->forget($customerId);
            KenedoObserver::triggerEvent('onConfigBoxUpdateUserInfo', [$this->customers->get($customerId)]);
        }

        return true;
    }

    /**
     * The host's event "an account was deleted": its customer record goes, as it always did - and nothing else.
     * Orders, quotes, the Commerce customer, addresses and conversations stay (no silent cascade: some of it is a
     * business record tax law makes the store keep). In the back office the person who deleted the account is told
     * what remains and where the "Anonymise" action is, for when the deletion was a person's request (GDPR Art. 17).
     *
     * @param array<array-key, mixed> $hostUser What the host says about the account: id
     * @return bool Whether the statement that removes the record ran
     */
    #[LegacyName('ConfigboxUserHelper::deleteUser')]
    public function onDeleted(array $hostUser): bool
    {
        $hostAccountId = (new Row($hostUser))->int('id');
        $customerId = $this->customers->getIdByHostAccount($hostAccountId) ?? 0;

        $remaining = $this->getRemainingData($hostAccountId);

        $db = KenedoPlatform::getDb();
        $db->setQuery('DELETE FROM `#__cbx_users` WHERE `id` = ' . $customerId);
        $deleted = (bool) $db->query();

        if ($remaining !== [] && $this->requestCustomer->isInBackOffice()) {
            KenedoPlatform::p()->sendSystemMessage($this->getRemainingDataMessage($remaining, $hostAccountId), 'warning');
        }

        return $deleted;
    }

    /**
     * Writes the host's identity onto a customer's record: the link, the name, the e-mail address, and the step
     * from temporary guest to real customer. The one write both onSignIn() and sync() do.
     *
     * A name or an e-mail address the host does not hand over ('') leaves the stored one alone, and a delivery address
     * that names somebody else stays theirs: see getAddressFields().
     *
     * @param string $passwordEncoded The hash the host gave; not kept where the host keeps its passwords to itself
     */
    #[LegacyName('ConfigboxUserHelper::linkUserToPlatformUser')]
    public function link(int $customerId, int $hostAccountId, string $firstName, string $lastName, string $email = '', string $passwordEncoded = ''): void
    {
        // Magento keeps its passwords to itself: no second copy of the hash
        if (ConfigboxPasswordSetup::hostSetsPassword()) {
            $passwordEncoded = '';
        }

        $this->write($customerId, $hostAccountId, $this->getAddressFields($customerId, $firstName, $lastName, $email), $passwordEncoded);
        $this->customers->forget($customerId);
    }

    /**
     * What the host's name and e-mail address change in the customer's addresses.
     *
     * The billing address follows the account. The delivery address follows it as long as it names the same person; one
     * that somebody else receives keeps its name, one with an e-mail address of its own keeps that. What the host does not
     * know ('', on WordPress a name is optional) blanks nothing the customer typed.
     *
     * @return array<string, string> Column => value
     */
    protected function getAddressFields(int $customerId, string $firstName, string $lastName, string $email): array
    {
        // As it is stored now, not as this request read it before a form was stored
        $record = null;

        if ($customerId !== 0) {
            $this->customers->forget($customerId);
            $record = $this->customers->get($customerId, false);
        }

        $stored = Row::of($record) ?? new Row([]);
        $billingName = [$stored->string('billing_first_name'), $stored->string('billing_last_name')];
        $shippingName = [$stored->string('shipping_first_name'), $stored->string('shipping_last_name')];
        $shippingEmail = $stored->string('shipping_email');
        $fields = [];

        if ($firstName . $lastName !== '') {
            $fields += ['billing_first_name' => $firstName, 'billing_last_name' => $lastName];

            if ($shippingName === $billingName || $shippingName === ['', '']) {
                $fields += ['shipping_first_name' => $firstName, 'shipping_last_name' => $lastName];
            }
        }

        if ($email !== '') {
            $fields['billing_email'] = $email;

            if ($shippingEmail === '' || $shippingEmail === $stored->string('billing_email')) {
                $fields['shipping_email'] = $email;
            }
        }

        return $fields;
    }

    /**
     * @param array<string, string> $addressFields Column => value
     */
    protected function write(int $customerId, int $hostAccountId, array $addressFields, string $passwordEncoded): void
    {
        $values = ['platform_user_id' => $hostAccountId] + $addressFields + ['is_temporary' => '0', 'password' => $passwordEncoded];
        $changes = \implode(', ', \array_map(static fn (string $column): string => '`' . $column . '` = :' . $column, \array_keys($values)));

        // As getAddressFields() has just read it
        $stored = Row::of(($customerId !== 0) ? $this->customers->get($customerId, false) : null) ?? new Row([]);
        $nameBefore = [$stored->string('billing_first_name'), $stored->string('billing_last_name')];

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('UPDATE `#__cbx_users` SET ' . $changes . ' WHERE `id` = :id', $values + ['id' => $customerId]);
        $db->query();

        if (isset($addressFields['billing_first_name'], $addressFields['billing_last_name'])) {
            $this->parties->followAccountName($hostAccountId, $nameBefore, [$addressFields['billing_first_name'], $addressFields['billing_last_name']]);
        }
    }

    /**
     * A host's full name as first and last name: split on the last space; a single word is the last name. No name gives none.
     *
     * @return array{0: string, 1: string}
     */
    protected function splitName(string $fullName): array
    {
        $parts = \explode(' ', $fullName);

        if (\count($parts) > 1) {
            $lastName = (string) \array_pop($parts);

            return [\implode(' ', $parts), $lastName];
        }

        return ($fullName === '') ? ['', ''] : [Parties::NO_FIRST_NAME, $fullName];
    }

    /**
     * What ConfigBox keeps about a host account beyond the customer record that goes with the account.
     *
     * @return array<array-key, array<array-key, mixed>> Area key => label, count (areas with entries only)
     */
    protected function getRemainingData(int $hostAccountId): array
    {
        try {
            $subject = ConfigboxPrivacy::getSubjectForPlatformUser($hostAccountId);

            if (!$subject) {
                return [];
            }

            $remaining = [];

            foreach (ConfigboxPrivacy::getInventory($subject) as $key => $area) {
                // The customer record and the carts go with the account (carts by foreign key).
                if (\is_array($area) && ($area['count'] ?? 0) > 0 && !\in_array($key, ['customer', 'carts', 'access'], true)) {
                    $remaining[$key] = $area;
                }
            }

            return $remaining;
        } catch (Throwable $e) {
            KLog::log('Could not read what remains of a deleted account: ' . $e->getMessage(), 'error');

            return [];
        }
    }

    /**
     * @param array<array-key, array<array-key, mixed>> $remaining
     * @return string HTML
     */
    protected function getRemainingDataMessage(array $remaining, int $hostAccountId): string
    {
        $parts = [];

        foreach ($remaining as $area) {
            $row = new Row($area);
            $parts[] = $row->string('label') . ' (' . $row->int('count') . ')';
        }

        $text = \hsc(\sprintf(KText::_('PRIVACY_ACCOUNT_DELETED_REMAINS', 'ConfigBox still keeps data of this person: %s.'), \implode(', ', $parts)));

        $partyId = (int) $this->parties->getIdOfAccount($hostAccountId);

        if ($partyId !== 0) {
            $url = KLink::getRoute('index.php?option=com_configbox&controller=parties&task=edit&id=' . $partyId, false);
            $text .= ' ' . \hsc(KText::_('PRIVACY_ACCOUNT_DELETED_HINT', 'If the person asked for their data to be deleted, use "Anonymise on a deletion request" on their customer record.'));
            $text .= ' <a href="' . \hsc($url) . '">' . \hsc(KText::_('PRIVACY_ACCOUNT_DELETED_LINK', 'Open the customer record')) . '</a>';
        } else {
            $text .= ' ' . \hsc(KText::_('PRIVACY_ACCOUNT_DELETED_KEPT', 'Orders stay for the statutory retention period. The guide Data protection (GDPR) explains how to answer a deletion request.'));
        }

        return $text;
    }
}
