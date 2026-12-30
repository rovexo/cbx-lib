<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPermissions;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;

/**
 * Who may run a task without the permission of its screen, because they are named for the records it is about or hold
 * the right to decide them:
 *
 *   - whoever is handed a recommendation works on that one. The tasks for any record (save, copy, remove) and the
 *     tools for the conversations are not among them: they need Conversations;
 *   - whoever decides a kind of request (by permission or by name) sees the requests of that kind and decides them,
 *     without the customers, orders or quotes around them.
 *
 * Each of those tasks checks the single record itself.
 */
class NamedPeople
{
    /** @var array<string, array<string, list<string>>> controller => task => the kinds of request it decides */
    public const REQUEST_TASKS = [
        'companies' => [
            'decide' => [ApprovalTypes::SALES_PARTNER, ApprovalTypes::DIRECT_CUSTOMER],
            'companyForm' => [ApprovalTypes::SALES_PARTNER, ApprovalTypes::DIRECT_CUSTOMER],
            'decideAgentRequest' => [ApprovalTypes::AGENT_USE],
            'declineChangeRequest' => [ApprovalTypes::COMPANY_CHANGE],
        ],
        'machineaccesses' => ['decide' => [ApprovalTypes::MACHINE_ACCESS]],
        'salesorders' => ['decideAgentOrder' => [ApprovalTypes::AGENT_ORDER]],
    ];

    /** The tasks of the recommendations' workflow */
    public const RECOMMENDATION_TASKS = [
        'display', 'detailAjax', 'listAjax', 'createAjax', 'statusAjax', 'assignAjax', 'deadlineAjax', 'noteAjax',
        'vendorReviseAjax', 'vendorSendAjax', 'vendorKeepAjax', 'dismissSelectedAjax', 'vendorSendSelectedAjax',
        'vendorKeepSelectedAjax',
    ];

    /** The tasks of the screen `quotes` that price one */
    public const PRICING_TASKS = ['releasePrices', 'declineQuote', 'setLinePrices', 'setDelivery'];

    public function __construct(
        protected RecommendationPermissions $recommendations,
        protected StoreDeciders $deciders,
        protected QuotePricingPermissions $pricing,
        protected Request $request,
    ) {
    }

    /**
     * @param string $controllerName As in the address
     * @param string $task By its declared name
     */
    public function mayRun(string $controllerName, string $task): bool
    {
        $controllerName = \strtolower($controllerName);

        if ($controllerName === 'adminchatrecommendations') {
            return \in_array($task, static::RECOMMENDATION_TASKS, true) && $this->recommendations->maySeeList();
        }

        if ($controllerName === 'quotes' && \in_array($task, static::PRICING_TASKS, true)) {
            return $this->pricing->mayPrice();
        }

        // The list of requests is the companies' screen, narrowed
        if ($controllerName === 'companies' && $task === 'display' && $this->isNarrowedTo('requests')) {
            return $this->mayOpenRequests();
        }

        // The orders of AI agents that wait are the orders' screen, narrowed
        if ($controllerName === 'salesorders' && $task === 'display' && $this->isNarrowedTo('agentorders')) {
            return $this->mayDecideAgentOrders();
        }

        return $this->mayDecideAnyOf(static::REQUEST_TASKS[$controllerName][$task] ?? []);
    }

    /**
     * Whether a link to the whole screen leads somewhere. The narrowed lists are not the whole screen, also while one
     * of them is open.
     */
    public function mayOpenWhole(string $controllerName): bool
    {
        return !isset(static::REQUEST_TASKS[\strtolower($controllerName)]) && $this->mayRun($controllerName, 'display');
    }

    /**
     * Whether whoever is signed in decides the orders AI agents placed, by permission or by name.
     */
    public function mayDecideAgentOrders(): bool
    {
        return $this->mayDecideAnyOf([ApprovalTypes::AGENT_ORDER]);
    }

    /**
     * Whether the list of requests is open to whoever is signed in, because they decide one of its kinds.
     */
    public function mayOpenRequests(): bool
    {
        return $this->mayDecideAnyOf([
            ApprovalTypes::SALES_PARTNER, ApprovalTypes::DIRECT_CUSTOMER, ApprovalTypes::COMPANY_CHANGE,
            ApprovalTypes::AGENT_USE, ApprovalTypes::MACHINE_ACCESS,
        ]);
    }

    /**
     * Whether whoever is signed in decides a kind of request, by permission or by name.
     *
     * @param string $kind One of ApprovalTypes, or a kind the store added
     */
    public function mayDecideRequestsOf(string $kind): bool
    {
        return $this->mayDecideAnyOf([$kind]);
    }

    /**
     * Whether the address asks for a part of a screen and for nothing that draws more of it: as the list inside another
     * record, or with another template. Filters and pages stay within the part.
     */
    protected function isNarrowedTo(string $part): bool
    {
        return $this->request->getKeyword('show', '') === $part
            && $this->request->getKeyword('foreignKeyField', '') === ''
            && \in_array($this->request->getKeyword('layout', ''), ['', 'default'], true);
    }

    /**
     * @param list<string> $kinds
     */
    protected function mayDecideAnyOf(array $kinds): bool
    {
        foreach ($kinds as $kind) {
            if ($this->deciders->mayDecide(null, $kind)) {
                return true;
            }
        }

        return false;
    }
}
