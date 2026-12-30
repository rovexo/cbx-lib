<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KenedoObject;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\KindRecipients;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Rovexo\CbxCore\Sales\Commerce\MailAddressLists;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Throwable;

/**
 * Who decides a request for AI agents, and who is told about it.
 *
 * The store chooses (`agent_request_approver`): its staff, or the regional sales manager of the account's
 * company - who then finds the request among their account requests. A company without a manager, and a
 * manager without an e-mail address, fall back to the staff.
 */
class RequestDeciders
{
    /** The columns of a manager's record that are numbers */
    protected const NUMBERS = ['id', 'platform_user_id'];

    public function __construct(
        protected Database $database,
        protected CommerceMode $commerce,
        protected Companies $companies,
        protected StoreAgentSettings $settings,
        protected MailAddressLists $addressLists,
        protected KindRecipients $recipients,
        protected ManagerIdentity $identity
    ) {
    }

    /**
     * @return KenedoObject|null The regional sales manager who decides the account's request (id,
     *                           display_name, email, platform_user_id); null where the staff decide: the
     *                           store chose them, or the account's company has no manager
     */
    #[LegacyName('ConfigboxAgentAccess::getRequestManager')]
    public function getManagerOf(int $customerId): ?KenedoObject
    {
        if (!$this->settings->managersDecide()) {
            return null;
        }

        try {
            $company = $this->commerce->isEnabled() ? Row::of($this->companies->getOfCustomer($customerId)) : null;
        } catch (Throwable) {
            $company = null;
        }

        if ($company === null || empty($company->raw('regional_sales_manager_id'))) {
            return null;
        }

        $row = $this->database->getRow(
            'SELECT `id`, `display_name`, `email`, `platform_user_id` FROM `#__cbx_regional_sales_manager` WHERE `id` = :id',
            ['id' => $company->int('regional_sales_manager_id')]
        );

        if ($row === null) {
            return null;
        }

        $manager = new KenedoObject();

        foreach ($row as $column => $value) {
            $manager->{$column} = ($value !== null && \in_array($column, static::NUMBERS, true)) ? (int) $value : $value;
        }

        return $manager;
    }

    /**
     * @return list<string> The addresses that are told about the account's request: the manager's, else the
     *                      staff's
     */
    #[LegacyName('ConfigboxAgentAccess::getRequestNotifyAddresses')]
    public function getNotifyAddressesOf(int $customerId): array
    {
        $manager = Row::of($this->getManagerOf($customerId));

        if ($manager !== null) {
            $addresses = $this->parseAddresses($manager->string('email'));

            if ($addresses) {
                return $addresses;
            }
        }

        return $this->getStoreAddresses();
    }

    /**
     * @return list<string> The staff's addresses for requests and for agents' orders that wait
     */
    #[LegacyName('ConfigboxAgentAccess::getNotifyAddresses')]
    public function getStoreAddresses(): array
    {
        return \array_values(\array_filter($this->recipients->getAddresses(ApprovalTypes::AGENT_USE), '\is_string'));
    }

    /**
     * Whether the back-office user of the request may decide a request. The staff may decide every one. A
     * regional sales manager may decide the requests of the companies they manage. (Whether they decide requests at all is a permission, asked before.)
     *
     * @param object|null $request The request (its cb_user_id is read); nothing is decided by a manager
     *                             without one
     */
    #[LegacyName('ConfigboxAgentAccess::mayDecideRequest')]
    public function mayDecide(?object $request): bool
    {
        if (!$this->identity->isRestricted()) {
            return true;
        }

        if ($request === null) {
            return false;
        }

        $manager = Row::of($this->getManagerOf((new Row(\get_object_vars($request)))->int('cb_user_id')));

        return $manager !== null && $manager->int('id') === $this->getCurrentManagerId();
    }

    /**
     * @return int The regional sales manager the back-office user of the request is; 0 for the staff
     */
    public function getCurrentManagerId(): int
    {
        return $this->identity->getManagerId();
    }

    /**
     * @return list<string> The addresses in a text that holds one or several
     */
    protected function parseAddresses(string $addresses): array
    {
        return $this->addressLists->parse($addresses);
    }
}
