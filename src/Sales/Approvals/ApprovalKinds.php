<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KText;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Agents\Access\AccessRequestQueue;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalSettings;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountRequests;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * The kinds of approval: every decision somebody waits for, in one model.
 *
 *   store    decided by the store: a request for a sales partner account or a company account, a partner's
 *            change of its company details, a request to use an AI agent (and, where the module is there, for a
 *            system's access), an order an AI agent placed that the store holds, a quote waiting for its prices
 *   company  decided inside a customer's company: an order above a buyer's limit
 *
 * A KIND OF YOUR OWN. Replace this class with `CbxCustom\Sales\Approvals\ApprovalKinds` and add an entry to
 * what getAll() gives - or change one of the component's (its label, whether the regional sales managers decide
 * it). The other services ask per kind and pass a kind they do not know on to nobody, so a kind of your own
 * also answers in the classes that read it: PendingApprovals::getRowsOf() (what waits), ApprovalRecords::get()
 * (one of them), ApprovalItems::getFor() (how it is shown), ApprovalStates::getOf() (where it stands) and
 * KindDecisions::run() (what a decision does). Each of them is replaced the same way.
 *
 * @phpstan-type Kind array{scope: string, label: string, labelPlural: string, inUse: bool, managers: bool, decisions: list<string>, capability: string, kind: string, permission: string}
 */
class ApprovalKinds
{
    public function __construct(
        protected CommerceMode $commerce,
        protected PartnerProgram $partners,
        protected CompanyAccountRequests $companyRequests,
        protected CompanyAccountOffer $companyAccounts,
        protected AccessRequestQueue $agentRequests,
        protected StoreAgentSettings $agentSettings,
        protected StoreApprovalSettings $agentOrders,
        protected MachineAccessModule $machineAccess,
        protected StoreQuotes $quotes,
        protected SchemaReader $schema,
        protected Database $database
    ) {
    }

    /**
     * Every kind of approval, in the order the page shows them.
     *
     *   scope        store | company
     *   label        one of them, in words
     *   labelPlural  the page's heading for them
     *   inUse        whether the store works with this kind now (or some still wait from before)
     *   managers     whether a regional sales manager decides them (their own only)
     *   decisions    the buttons: approve, decline (a quote waiting for prices: release the prices, or decline
     *                the request with a message to the buyer)
     *   permission   the permission that decides them (Rovexo\CbxCore\Access\Permissions)
     *   capability   the word for it from before 4.2: approvals, for quotes waiting for prices price_quotes
     *   kind         its name again
     *
     * @return array<string, Kind> Kind => what it is
     */
    #[LegacyName('ConfigboxApprovals::getTypes')]
    public function getAll(): array
    {
        $commerce = $this->commerce->isEnabled();

        $kinds = [
            ApprovalTypes::SALES_PARTNER => [
                'scope' => ApprovalTypes::SCOPE_STORE,
                'label' => KText::_('COMMERCE2_REQUEST_TYPE_PARTNER', 'Sales partner'),
                'labelPlural' => KText::_('APPROVALS_TYPE_SALES_PARTNER', 'Sales partner account requests'),
                'inUse' => $commerce && $this->partners->isEnabled(),
                'managers' => true,
                'decisions' => ['approve', 'decline'],
            ],
            ApprovalTypes::DIRECT_CUSTOMER => [
                'scope' => ApprovalTypes::SCOPE_STORE,
                'label' => KText::_('COMMERCE2_REQUEST_TYPE_DIRECT', 'Direct customer'),
                'labelPlural' => KText::_('APPROVALS_TYPE_DIRECT_CUSTOMER', 'Company account requests'),
                'inUse' => $commerce && $this->companyRequests->hasQueue(),
                'managers' => false,
                'decisions' => ['approve', 'decline'],
            ],
            ApprovalTypes::COMPANY_CHANGE => [
                'scope' => ApprovalTypes::SCOPE_STORE,
                'label' => KText::_('COMPANY_CHANGE_REQUEST_TYPE', 'Company details change'),
                'labelPlural' => KText::_('COMPANY_CHANGE_REQUEST_TYPE_PLURAL', 'Company details changes'),
                // Sales partners ask for them, and so do the company accounts of direct customers
                'inUse' => $commerce && ($this->partners->isEnabled() || $this->companyAccounts->isEnabled()),
                'managers' => true,
                'decisions' => ['approve', 'decline'],
            ],
            ApprovalTypes::AGENT_USE => [
                'scope' => ApprovalTypes::SCOPE_STORE,
                'label' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
                'labelPlural' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
                'inUse' => $this->agentRequests->exists(),
                'managers' => $this->agentSettings->managersDecide(),
                'decisions' => ['approve', 'decline'],
            ],
        ];

        if ($this->hasMachineAccess()) {
            $kinds[ApprovalTypes::MACHINE_ACCESS] = [
                'scope' => ApprovalTypes::SCOPE_STORE,
                'label' => KText::_('APPROVALS_TYPE_MACHINE_ACCESS_ONE', 'System access'),
                'labelPlural' => KText::_('APPROVALS_TYPE_MACHINE_ACCESS', 'Access for systems'),
                'inUse' => $this->machineAccess->hasQueue(),
                'managers' => $this->agentSettings->managersDecide(),
                'decisions' => ['approve', 'decline'],
            ];
        }

        $kinds[ApprovalTypes::AGENT_ORDER] = [
            'scope' => ApprovalTypes::SCOPE_STORE,
            'label' => KText::_('APPROVALS_TYPE_AGENT_ORDER_ONE', 'AI agent order'),
            'labelPlural' => KText::_('APPROVALS_TYPE_AGENT_ORDER', 'Orders placed by AI agents'),
            'inUse' => $commerce && ($this->agentOrders->holdsAgentOrders() || $this->countQuotes("`store_approval_status` = 'pending'", 'store_approval_status') > 0),
            'managers' => false,
            'decisions' => ['approve', 'decline'],
        ];

        $kinds[ApprovalTypes::PRICE_RELEASE] = [
            'scope' => ApprovalTypes::SCOPE_STORE,
            'label' => KText::_('APPROVALS_TYPE_PRICE_RELEASE_ONE', 'Quote waiting for prices'),
            'labelPlural' => KText::_('APPROVALS_TYPE_PRICE_RELEASE', 'Quotes waiting for prices'),
            'inUse' => $commerce && ($this->quotes->pricesOnRequest() || $this->countQuotes("`status` = 'requested'", 'status') > 0),
            'managers' => true,
            'decisions' => ['approve', 'decline'],
            'capability' => QuotePricingPermissions::CAPABILITY,
        ];

        $kinds[ApprovalTypes::COMPANY_ORDER] = [
            'scope' => ApprovalTypes::SCOPE_COMPANY,
            'label' => KText::_('APPROVALS_TYPE_COMPANY_ORDER_ONE', 'Order above a limit'),
            'labelPlural' => KText::_('APPROVALS_TYPE_COMPANY_ORDER', 'Orders above a limit'),
            'inUse' => $commerce,
            'managers' => false,
            'decisions' => ['approve', 'decline'],
        ];

        $all = [];

        foreach ($kinds as $kind => $definition) {
            $definition['capability'] ??= ApprovalTypes::CAPABILITY;
            $definition['kind'] = $kind;
            // A company's own approvers need no permission of the store
            $definition['permission'] = ($definition['scope'] === ApprovalTypes::SCOPE_COMPANY) ? '' : (ApprovalTypes::PERMISSIONS[$kind] ?? Permissions::CUSTOMERS_APPROVE);
            $all[$kind] = $definition;
        }

        return $all;
    }

    /**
     * @return list<string> The kinds the store decides (for recipients, the setup checklist)
     */
    #[LegacyName('ConfigboxApprovals::getStoreTypes')]
    public function getStoreKinds(): array
    {
        $kinds = [];

        foreach ($this->getAll() as $kind => $definition) {
            if ($definition['scope'] === ApprovalTypes::SCOPE_STORE) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * @return Kind|null Null for a kind there is none of
     */
    #[LegacyName('ConfigboxApprovals::getType')]
    public function get(string $kind): ?array
    {
        return $this->getAll()[$kind] ?? null;
    }

    /**
     * The access for systems (ERP, purchasing) brings a request of its own. It is a module of its own; where it
     * is not installed the kind does not exist.
     */
    #[LegacyName('ConfigboxApprovals::machineAccessIsInstalled')]
    public function hasMachineAccess(): bool
    {
        return $this->machineAccess->isInstalled();
    }

    /**
     * @param string $condition On `#__cbx_quote`, without values from outside
     * @return int How many quotes there are of it; 0 while the column is not there yet (a migration still to run)
     */
    protected function countQuotes(string $condition, string $column): int
    {
        if (!$this->schema->hasColumn('#__cbx_quote', $column)) {
            return 0;
        }

        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_quote` WHERE ' . $condition);
    }
}
