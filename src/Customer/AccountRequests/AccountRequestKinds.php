<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountRequests;

use ConfigboxMachineAccess;
use KText;
use Rovexo\CbxCore\Agents\Access\AccessRequestQueue;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeRequests;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountRequests;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The kinds of request the back office's Account requests screen shows.
 *
 * Everything that differs per kind is said in getAll(), so a further kind is one more entry (and its card
 * template) and no branch anywhere else. A store adds a kind of its own by replacing this class in its
 * customization folder (CbxCustom\Customer\AccountRequests\AccountRequestKinds) and adding an entry to what
 * getAll() of this class gives.
 */
class AccountRequestKinds
{
    public function __construct(
        protected PartnerProgram $partnerProgram,
        protected CompanyAccountOffer $companyAccountOffer,
        protected CompanyAccountRequests $companyAccountRequests,
        protected StoreAgentSettings $agentSettings,
        protected AccessRequestQueue $agentRequestQueue
    ) {
    }

    /**
     * The kinds, in the order of the screen's filter:
     *
     *   label        what one request is called (the badge on its card and on the dashboard)
     *   labelPlural  the filter's button
     *   badgeClass   the badge's Bootstrap class
     *   card         the template in views/companies/tmpl that shows one request (a part, so the customization
     *                folder can override it)
     *   open         whether requests of this kind are shown (the store takes them, or some still wait)
     *   managerSees  whether a regional sales manager sees them - only what belongs to their partners
     *   emptyText    what the screen says when it is narrowed to this kind and nobody waits
     *   findSimilar  callable(company name) => the store's companies that sound alike; null where a request
     *                names no company to match
     *   pending      optional callable() => the waiting requests of a kind that keeps them in a table of its
     *                own (rows shaped like the others: id, request_type, display_name, email, company_name,
     *                requested_at, created_at, info, similar)
     *
     * A row of `cbx_company_user` says its kind in `request_type`; see getTypeOf().
     *
     * @return array<string, array<string, mixed>> Request type => definition
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestTypeRegistry')]
    public function getAll(): array
    {
        $sellsDirect = $this->companyAccountOffer->isEnabled();
        $managersDecideAgents = $this->agentSettings->managersDecide();

        return [
            CompanyTypes::SALES_PARTNER => [
                'label' => KText::_('COMMERCE2_REQUEST_TYPE_PARTNER', 'Sales partner'),
                'labelPlural' => KText::_('COMMERCE2_MENU_SALES_PARTNERS', 'Sales partners'),
                'badgeClass' => 'text-bg-info',
                'card' => 'partnerrequest',
                'open' => $this->partnerProgram->isEnabled(),
                'managerSees' => true,
                'emptyText' => KText::_('COMMERCE2_PARTNER_REQUESTS_EMPTY', 'Nobody is waiting for a sales partner account. New requests show up here.'),
                'findSimilar' => ['ConfigboxCommerce2Partner', 'findSimilar'],
            ],
            CompanyAccountRequests::TYPE => [
                'label' => KText::_('ACCOUNT_REQUEST_KIND_COMPANY', 'Company account'),
                'labelPlural' => KText::_('ACCOUNT_REQUEST_KIND_COMPANY_PLURAL', 'Company accounts'),
                'badgeClass' => 'text-bg-secondary',
                'card' => 'companyrequest',
                'open' => $this->companyAccountRequests->hasQueue(),
                'managerSees' => false,
                'emptyText' => KText::_('COMMERCE2_CUSTOMER_REQUESTS_EMPTY', 'Nobody is waiting for a company account. New requests show up here.'),
                'findSimilar' => ['ConfigboxCommerce2CustomerArea', 'findSimilar'],
            ],
            // A customer asking to use an AI agent. It is about an account, not about a company, so it has
            // its own table (cbx_agent_request) and brings its rows itself.
            AccessRequestQueue::REQUEST_TYPE => [
                'label' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
                'labelPlural' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
                'badgeClass' => 'text-bg-warning',
                'card' => 'agentrequest',
                'open' => $this->agentRequestQueue->exists(),
                // Where the store lets the regional sales managers decide them: theirs
                'managerSees' => $managersDecideAgents,
                'emptyText' => KText::_('AGENT_REQUESTS_EMPTY', 'Nobody is waiting for AI agent use. New requests show up here.'),
                'findSimilar' => null,
                'pending' => ['ConfigboxAgentAccess', 'getQueueRows'],
            ],
            // A company (or a customer) asking for an access for its purchasing or ERP system. Its own table
            // (cbx_machine_access) - the request and the access are one row.
            $this->getSystemAccessType() => [
                'label' => KText::_('MACHINE_ACCESS_REQUESTS_TITLE', 'System access'),
                'labelPlural' => KText::_('MACHINE_ACCESS_REQUESTS_TITLE_PLURAL', 'System accesses'),
                'badgeClass' => 'text-bg-primary',
                'card' => 'machinerequest',
                'open' => $this->hasSystemAccessQueue(),
                'managerSees' => $managersDecideAgents,
                'emptyText' => KText::_('MACHINE_ACCESS_REQUESTS_EMPTY', 'Nobody is waiting for a system access. New requests show up here.'),
                'findSimilar' => null,
                'pending' => ['ConfigboxMachineAccess', 'getQueueRows'],
            ],
            // A sales partner or a direct customer's company account asking to change its company details.
            // Decided in the company's form; the card says what was asked and leads there.
            CompanyChangeRequests::REQUEST_TYPE => [
                'label' => KText::_('ACCOUNT_REQUEST_KIND_CHANGE', 'Changed details'),
                'labelPlural' => KText::_('ACCOUNT_REQUEST_KIND_CHANGE', 'Changed details'),
                'badgeClass' => 'text-bg-primary',
                'card' => 'changerequest',
                'open' => ($this->partnerProgram->isEnabled() || $sellsDirect),
                'managerSees' => true,
                'emptyText' => $sellsDirect
                    ? KText::_('COMPANY_CHANGE_REQUESTS_EMPTY_ANY', 'No company waits for a change of its details. New requests show up here.')
                    : KText::_('COMPANY_CHANGE_REQUESTS_EMPTY', 'No sales partner waits for a change of its company details. New requests show up here.'),
                'findSimilar' => null,
                'pending' => ['ConfigboxCommerce2CompanyChange', 'getQueueRows'],
            ],
        ];
    }

    /**
     * @param object|null $row A `cbx_company_user` row
     * @return string Its kind: a key of getAll() (rows from before there were kinds are sales partner requests)
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestTypeOf')]
    public function getTypeOf(?object $row): string
    {
        return $this->findTypeOf($row, $this->getAll());
    }

    /**
     * @param object|null $row A `cbx_company_user` row
     * @return array<string, mixed> Its kind's entry of getAll()
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestTypeDefinition')]
    public function getOf(?object $row): array
    {
        $kinds = $this->getAll();

        return $kinds[$this->findTypeOf($row, $kinds)] ?? [];
    }

    /**
     * @return array<string, string> Request type => what the back office calls one request of it
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestTypes')]
    public function getLabels(): array
    {
        $labels = [];

        foreach ($this->getAll() as $type => $kind) {
            $labels[$type] = \is_scalar($kind['label'] ?? null) ? (string) $kind['label'] : '';
        }

        return $labels;
    }

    /**
     * @return bool Whether the back office shows the Account requests screen at all - for any of the kinds
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::queueIsOpen')]
    public function isQueueOpen(): bool
    {
        foreach ($this->getAll() as $kind) {
            if (!empty($kind['open'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, array<string, mixed>> $kinds getAll()
     */
    protected function findTypeOf(?object $row, array $kinds): string
    {
        $type = ($row !== null && isset($row->request_type) && \is_scalar($row->request_type)) ? (string) $row->request_type : '';

        return isset($kinds[$type]) ? $type : CompanyTypes::SALES_PARTNER;
    }

    /**
     * @return string The request type of the accesses for purchasing and ERP systems
     */
    protected function getSystemAccessType(): string
    {
        return ConfigboxMachineAccess::REQUEST_TYPE;
    }

    /**
     * @return bool Whether Account requests has system accesses to show
     */
    protected function hasSystemAccessQueue(): bool
    {
        return (bool) ConfigboxMachineAccess::hasQueue();
    }
}
