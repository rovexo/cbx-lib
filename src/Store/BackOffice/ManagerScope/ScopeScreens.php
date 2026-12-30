<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The back-office screens a regional sales manager may open, by controller, and what they may do there. A
 * controller that is not here refuses them every back-office task (TaskGate).
 *
 *   table     the table the screen's record ids (`id`, `ids`, `cid`) belong to
 *   tasks     the tasks they may run ('*' for all of them)
 *   params    further request parameters that name a record: parameter => table
 *   children  parameters naming rows that must hang off the record another parameter names:
 *             parameter => array(table, column the id is in, column of the parent, parent parameter,
 *             and `keys` when the ids are the keys of a posted array)
 *   plain     parameters that look like a record id and are none a manager could misuse (the
 *             gate sets or ignores them)
 *
 * THE RULE FOR A NEW TASK. A task of a screen's own (anything but the generic read, store and
 * delete tasks) is refused when its request carries a parameter that looks like a record id -
 * `id`, `ids`, `cid`, or a name ending in `_id` / `_ids` - which the screen does not declare under
 * `params`, `children` or `plain`. So a new task that takes a record id has to say here what the
 * id is, and gets it checked; forgetting to is a refusal, not a hole. A parameter that names a
 * record under another kind of name (the map's `partner`) is not recognised by that rule and
 * must be declared all the same.
 *
 * A store that gives its regional sales managers a screen of its own replaces this class
 * (`CbxCustom\Store\BackOffice\ManagerScope\ScopeScreens`) and adds the screen in getAll(): the gate and the
 * buttons of a page and the back-office map of the assistant follow. The menu of a manager is ManagerMenu's:
 * the store adds the screen's entry there.
 *
 * @phpstan-type ChildRule array{table: string, column: string, parentColumn: string, parentParam: string, keys?: bool}
 * @phpstan-type Screen array{tasks: '*'|list<string>, table?: string, params?: array<string, string>, children?: array<string, ChildRule>, plain?: list<string>}
 */
class ScopeScreens
{
    public const SCREENS = [
        'managerhome'   => ['tasks' => '*'],
        'adminhelp'     => ['tasks' => '*'],
        'companies'     => [
            'table'  => '#__cbx_company',
            // decideAgentRequest: a request to use an AI agent, where the store lets the managers decide
            // them - the controller checks that the account is one of theirs (ConfigboxAgentAccess::mayDecideRequest()).
            // bulkSetCustomerGroup: the list's bulk action, for their own partners (the `ids` are checked
            // like any record id) and behind the switch of the conditions. The website groups
            // (bulkChangeWebsiteGroup) are never theirs.
            // companyForm: the form of the company an account request asks for (ConfigboxCompanyFromRequest).
            'tasks'  => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'decide', 'companyForm', 'decideAgentRequest', 'addPerson', 'removePerson', 'summary', 'territoryOverlaps', 'addTerritory', 'regions', 'sendWelcome', 'declineChangeRequest', 'resetPersonSignIn', 'bulkSetCustomerGroup'],
            'params' => ['partner_id' => '#__cbx_company', 'existing_partner_id' => '#__cbx_company', 'match_partner_id' => '#__cbx_company', 'employee_id' => '#__cbx_company_user'],
            // The person taken out of a company is one of that company's people.
            'children' => [
                'person_party_id' => ['table' => '#__cbx_company_user', 'column' => 'party_id', 'parentColumn' => 'company_id', 'parentParam' => 'partner_id'],
            ],
            // Set by the gate itself on `decide`. group_id: the customer group of bulkSetCustomerGroup.
            'plain' => ['regional_sales_manager_id', 'group_id'],
        ],
        'companyusers'  => [
            'table' => '#__cbx_company_user',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'],
        ],
        'quotes'        => [
            'table' => '#__cbx_quote',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'releasePrices', 'declineQuote', 'saveInternalNote', 'downloadPdf', 'setLinePrices'],
            // The prices released are those of the quote's own lines: unit_price[<line id>].
            'children' => [
                'unit_price' => ['table' => '#__cbx_quote_line', 'column' => 'id', 'parentColumn' => 'quote_id', 'parentParam' => 'id', 'keys' => true],
            ],
        ],
        'salesorders'   => [
            'table' => '#__cbx_order',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save'],
        ],
        'parties'       => [
            'table' => '#__cbx_party',
            // bulkSetCustomerGroup as for the companies; group_id is the customer group.
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'bulkSetCustomerGroup'],
            'plain' => ['group_id'],
        ],
        'addresses'     => [
            'table' => '#__cbx_address',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'],
        ],
        'partyrelationships' => [
            'table' => '#__cbx_party_relationship',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords'],
        ],
        'salespartnerterritories' => [
            'table' => '#__cbx_sales_partner_territory',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'],
        ],
        'salespartnerproducts' => [
            'table' => '#__cbx_sales_partner_product',
            'tasks' => ['display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'],
        ],
        // Invitations: those into their partners' companies. `id` is the invitation sent again or
        // withdrawn, `company_id` the company somebody is invited into (the dialog and the task).
        'invitations' => [
            'table'  => '#__cbx_invitation',
            'tasks'  => ['display', 'listing', 'form', 'invite', 'resend', 'withdraw'],
            'params' => ['company_id' => '#__cbx_company'],
        ],
        // A request for a system access, where the store lets managers decide requests: the task asks
        // ConfigboxMachineAccess::mayDecide() for the one named by `access_id` (the store's setting and
        // the manager of the customer's company), so the id needs no table here.
        'machineaccesses' => [
            'tasks' => ['decide'],
            'plain' => ['access_id'],
        ],
        // The recommendations from the conversations with the AI assistant - for a manager who is named
        // for them (supervisor, a group's people, an assignee; ConfigboxRecommendationWorkflow). The
        // controller checks every recommendation against who may see and change it, so the ids need no
        // table here.
        'adminchatrecommendations' => [
            'tasks' => ['display', 'detailAjax', 'statusAjax', 'assignAjax', 'deadlineAjax', 'noteAjax', 'createAjax', 'vendorReviseAjax', 'vendorSendAjax', 'vendorKeepAjax'],
            'plain' => ['recommendation_id', 'user_id', 'rec'],
        ],
        'salespartnermap' => [
            'tasks'  => ['display', 'data', 'figures'],
            // The partner the map opens with.
            'params' => ['partner' => '#__cbx_company'],
        ],
    ];

    /** Reading tasks every listed screen with a table has. */
    public const READ_TASKS = ['display', 'edit', 'getRecord', 'getRecords'];

    /** The tasks that store a record. */
    public const STORE_TASKS = ['store', 'apply', 'save'];

    /** The tasks that delete records. */
    public const DELETE_TASKS = ['delete', 'remove', 'ajaxDelete', 'ajaxRemove'];

    /** The screens that send a restricted user to their home instead of refusing them. */
    public const HOME_INSTEAD = ['admin', 'admindashboard'];

    /** The manager's home, before routing */
    public const HOME_LINK = 'index.php?option=com_configbox&controller=managerhome';

    /**
     * @return array<string, Screen> Controller, as in the address and in small letters => what a manager may do there
     */
    public function getAll(): array
    {
        return self::SCREENS;
    }

    /**
     * @param string $controllerName As in the address, in small letters
     * @return Screen|null Null for a screen that is not open to a regional sales manager
     */
    public function get(string $controllerName): ?array
    {
        return $this->getAll()[$controllerName] ?? null;
    }

    /**
     * Whether opening a screen sends a restricted user to their home instead of refusing them.
     *
     * @param string $controllerName As in the address, in small letters
     */
    public function sendsHome(string $controllerName): bool
    {
        return \in_array($controllerName, self::HOME_INSTEAD, true);
    }

    /**
     * @return string The manager's home, before routing
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getHomeLink')]
    public function getHomeLink(): string
    {
        return self::HOME_LINK;
    }

    public function isReadTask(string $task): bool
    {
        return \in_array($task, self::READ_TASKS, true);
    }

    public function isStoreTask(string $task): bool
    {
        return \in_array($task, self::STORE_TASKS, true);
    }

    public function isDeleteTask(string $task): bool
    {
        return \in_array($task, self::DELETE_TASKS, true);
    }
}
