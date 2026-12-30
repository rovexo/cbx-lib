<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoPlatform;
use Rovexo\CbxCore\Customer\Companies\CompanyCustomerGroups;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The customers' records (#__cbx_users): one by its id or the one of the request's customer, the id behind an
 * e-mail address or a host account, and a new record for a visitor.
 *
 * A record is the row as the database gives it (ids and flags as text), with the details AddressDetails adds
 * (country and state names, the salutation ...), `own_group_id` and - for somebody who belongs to a company - the
 * company's customer group as `group_id`. It reaches templates, mails, the API and stores' own code as it is.
 *
 * A record that was read is remembered for the request and handed out as the same object each time: what a caller
 * changes on it, the next caller reads. After writing a customer's row: forget().
 *
 * Somebody without a row gets a made-up record where the caller asks for one (get() with $init). That one is
 * remembered too, for the callers that ask for one - and for them only: asking never changes what a later call
 * gets, so who asks without $init is told null before and after.
 */
class Customers
{
    /** @var array<int, object> The records this request has read (or made up for somebody without one), by id */
    protected array $customers = [];

    /** @var array<int, true> The ids whose remembered record is made up: nobody has them */
    protected array $madeUp = [];

    public function __construct(
        protected RequestCustomer $requestCustomer,
        protected NewCustomerRecords $newRecords,
        protected AddressDetails $details,
        protected CompanyCustomerGroups $companyGroups
    ) {
    }

    /**
     * A customer's record.
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     * @param bool $init Whether somebody without a record gets an empty one with the store's presets
     *                   (NewCustomerRecords::blank()). It is remembered and is the same object for everybody who
     *                   asks this way
     * @return object|null Null for somebody without a record when $init is off - also after a call that made a
     *                     record up for them
     */
    #[LegacyName('ConfigboxUserHelper::getUser')]
    public function get(?int $customerId = null, bool $init = true): ?object
    {
        if ($customerId === null || $customerId === 0) {
            $customerId = $this->requestCustomer->getId();
        }

        if (!isset($this->customers[$customerId])) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT * FROM `#__cbx_users` WHERE `id` = ' . $customerId);
            $customer = $db->loadObject();

            if (!$customer instanceof \stdClass) {
                if (!$init) {
                    return null;
                }

                $customer = $this->newRecords->blank();
                $this->madeUp[$customerId] = true;
            }

            // Somebody who belongs to a company has the COMPANY's customer group. Their own is kept beside it: it
            // counts again the day they leave, and it is what the account's record shows.
            $customer->own_group_id = $customer->group_id ?? null;

            if (!empty($customer->platform_user_id) && empty($customer->is_temporary)) {
                $companyGroupId = $this->companyGroups->getOfAccount(is_scalar($customer->platform_user_id) ? (int) $customer->platform_user_id : 0);
                if ($companyGroupId) {
                    $customer->group_id = $companyGroupId;
                }
            }

            $this->customers[$customerId] = $customer;
            $this->details->add($customer);
        } elseif (!$init && isset($this->madeUp[$customerId])) {
            // Known to have no row: the record made up for an earlier caller is not a customer
            return null;
        }

        return $this->customers[$customerId];
    }

    /**
     * The customer group of a customer - their company's where they belong to one.
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     * @return int|string|null The id as the record has it: text from the database, a number where it is the
     *                         company's group
     */
    #[LegacyName('ConfigboxUserHelper::getGroupId')]
    public function getGroupId(?int $customerId = null): int|string|null
    {
        $groupId = Row::of($this->get($customerId))?->raw('group_id');

        if (\is_int($groupId) || \is_string($groupId) || $groupId === null) {
            return $groupId;
        }

        return \is_scalar($groupId) ? (int) $groupId : null;
    }

    /**
     * Forgets the record of one customer, or all of them: the next get() reads the table again.
     *
     * @param int|null $customerId Null or 0 for all
     */
    #[LegacyName('ConfigboxUserHelper::resetUserCache')]
    public function forget(?int $customerId = null): void
    {
        if ($customerId) {
            unset($this->customers[$customerId], $this->madeUp[$customerId]);
        } else {
            $this->customers = [];
            $this->madeUp = [];
        }
    }

    /**
     * The registered customer with an e-mail address as their billing address's.
     *
     * @return int|null Null for no address and for one nobody registered with
     */
    #[LegacyName('ConfigboxUserHelper::getUserIdByEmail')]
    public function getIdByEmail(string $email): ?int
    {
        if (\trim($email) == '') {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery("SELECT `id` FROM `#__cbx_users` WHERE `is_temporary` = '0' AND `billing_email` = '" . $db->getEscaped($email) . "'");
        $id = $db->loadResult();

        return ($id && \is_scalar($id)) ? (int) $id : null;
    }

    /**
     * The customer a host account belongs to.
     *
     * @param int $hostAccountId The id of the website's user
     * @return int|null Null for no account and for one without a customer record
     */
    #[LegacyName('ConfigboxUserHelper::getUserIdByPlatformUserId')]
    public function getIdByHostAccount(int $hostAccountId): ?int
    {
        if ($hostAccountId === 0) {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `id` FROM `#__cbx_users` WHERE `platform_user_id` = ' . $hostAccountId . ' LIMIT 1');
        $id = $db->loadResult();

        return ($id && \is_scalar($id)) ? (int) $id : null;
    }

    /**
     * Stores a record for a visitor: temporary, empty but for the store's presets (NewCustomerRecords::blank()).
     *
     * @return int The new customer's id; 0 when the record could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::createNewUser')]
    public function create(): int
    {
        $record = $this->newRecords->blank();

        if (KenedoPlatform::getDb()->insertObject('#__cbx_users', $record, 'id') == false) {
            return 0;
        }

        return \is_scalar($record->id) ? (int) $record->id : 0;
    }

    /**
     * Pins a customer form's data (ConfigboxModelCustomers::getDataFromRequest()) to the record of the request's
     * customer: the record id, the host account it is linked to, when it was made and its customer group are the
     * stored ones, whatever the form posted. For the storefront tasks that save the customer form. Without it a
     * posted `id` overwrote another customer's record, a posted `platform_user_id` linked the visitor's record to
     * somebody's host account - which the next sign-in step then signed them in as, with no password - and a posted
     * `group_id` chose the visitor's own price group.
     *
     * @param object $data The form data; it is changed
     * @return object The same object
     */
    #[LegacyName('ConfigboxUserHelper::pinCustomerDataToCurrentUser')]
    public function pinToRequestCustomer(object $data): object
    {
        $customer = new Row(\get_object_vars($this->get() ?? new \stdClass()));

        $this->set($data, 'id', $customer->int('id'));
        $this->set($data, 'platform_user_id', $customer->int('platform_user_id'));
        $this->set($data, 'created', $customer->raw('created'));
        $this->set($data, 'group_id', $customer->int('group_id'));

        return $data;
    }

    /**
     * Form data is a plain object whose fields are not declared anywhere.
     */
    protected function set(object $data, string $field, mixed $value): void
    {
        $data->{$field} = $value;
    }
}
