<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KenedoObject;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;

/**
 * The requests for AI agents that wait, as the back-office user of the request sees them: the staff see
 * every one, a regional sales manager those of their companies - and none where the store has the staff
 * decide.
 */
class AccessRequestQueue
{
    /** The kind these requests are on the Account requests screen */
    public const REQUEST_TYPE = 'ai_agent';

    public function __construct(
        protected CommerceMode $commerce,
        protected Companies $companies,
        protected StoreAgentSettings $settings,
        protected AccessRequestRecords $requests,
        protected RequestDeciders $deciders,
        protected OverrideCounts $overrides,
        protected ManagerIdentity $identity
    ) {
    }

    /**
     * @return list<KenedoObject> The waiting requests the user may see, the oldest first; each with the
     *                            company the store has for the account (store_company, store_company_id) and
     *                            the manager who decides it (manager_id, manager_name)
     */
    #[LegacyName('ConfigboxAgentAccess::getPendingRequests')]
    public function getPending(): array
    {
        $restricted = $this->identity->isRestricted();

        if ($restricted && !$this->settings->managersDecide()) {
            return [];
        }

        $pending = [];

        foreach ($this->requests->getPending() as $request) {
            $customerId = (new Row(\get_object_vars($request)))->int('cb_user_id');

            $company = $this->commerce->isEnabled() ? Row::of($this->companies->getOfCustomer($customerId)) : null;
            $request->store_company = ($company !== null) ? $company->string('company_name') : '';
            $request->store_company_id = ($company !== null) ? $company->int('id') : 0;

            $manager = Row::of($this->deciders->getManagerOf($customerId));
            $request->manager_id = ($manager !== null) ? $manager->int('id') : 0;
            $request->manager_name = ($manager !== null) ? $manager->string('display_name') : '';

            if ($restricted && $request->manager_id !== $this->deciders->getCurrentManagerId()) {
                continue;
            }

            $pending[] = $request;
        }

        return $pending;
    }

    /**
     * @return int How many requests wait for the user; 0 before the table is there
     */
    #[LegacyName('ConfigboxAgentAccess::countPendingRequests')]
    public function count(): int
    {
        if (!$this->requests->isInstalled()) {
            return 0;
        }

        if ($this->identity->isRestricted()) {
            return \count($this->getPending());
        }

        return $this->requests->countPending();
    }

    /**
     * The waiting requests as rows of the Account requests screen, which lists them among the requests of
     * companies: request_type, the company as the store knows it (else the account's, else what the person
     * wrote - that one is kept in said_company), created_at, and empty lists for what only companies have.
     *
     * @return list<KenedoObject>
     */
    #[LegacyName('ConfigboxAgentAccess::getQueueRows')]
    public function getRows(): array
    {
        $rows = $this->getPending();

        foreach ($rows as $row) {
            $values = new Row(\get_object_vars($row));

            $row->request_type = self::REQUEST_TYPE;
            $row->said_company = $values->string('company_name');
            $row->company_name = (\trim($values->string('store_company')) !== '') ? $values->string('store_company')
                : ((\trim($values->string('account_company')) !== '') ? $values->string('account_company') : $values->string('company_name'));
            $row->created_at = $values->raw('requested_at');
            $row->info = [];
            $row->similar = [];
        }

        return $rows;
    }

    /**
     * @return bool Whether the Account requests screen has a place for these requests: agents are switched
     *              on, and requests can come in or wait
     */
    #[LegacyName('ConfigboxAgentAccess::hasQueue')]
    public function exists(): bool
    {
        return $this->settings->isSwitchedOn() && ($this->overrides->anyOnRequest() || $this->count() > 0);
    }
}
