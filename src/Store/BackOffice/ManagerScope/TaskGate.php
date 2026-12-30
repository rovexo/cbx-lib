<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use ConfigboxCompanyFromRequest;
use Exception;
use KLink;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Store\Licence\AddonNotices;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * The gate every back-office task of a regional sales manager passes: the screens they may open at all
 * (ScopeScreens - default: none), the tasks the store switched off (ManagerSwitches), and the record ids the
 * request names (id, ids, partner_id, employee_id ...), each of which has to be one of theirs.
 *
 * KenedoController::execute() asks it for every back-office task, after the host's own permission check - so
 * it covers the generic record tasks, each screen's own tasks and their JSON answers alike. Nothing happens for
 * a user who is not restricted.
 *
 * HOW IT ANSWERS. It returns when the task may run. Everything else is thrown, so a caller that does nothing
 * with the answer lets nobody through:
 *
 *   Exception 403   a screen or a task that is not theirs, or one the store switched off; the licence lacks
 *                   the sales partner portal
 *   Exception 404   a record that is not theirs
 *   ManagerSentHome the dashboard and the back office's start page: a TaskEnded whose response sends them to
 *                   their home instead. Under the kernel that ends the task; the name from before the
 *                   namespaces hands the response to the kernel, which also knows the hosts whose own dispatch
 *                   runs the task.
 *
 * Do not add a check of your own next to a task: add the table to ScopeTables, the screen to ScopeScreens.
 */
class TaskGate
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected ScopeScreens $screens,
        protected ScopeTables $tables,
        protected ManagerSwitches $switches,
        protected RecordVisibility $visibility,
        protected RequestRecordIds $requestIds,
        protected ScopeRefusals $refusals,
        protected Database $database,
        protected Responses $responses,
        protected Addons $addons,
        protected AddonNotices $addonNotices,
    ) {
    }

    /**
     * Refuses a back-office task a restricted user may not run, or one that names a record that is not theirs.
     *
     * @param string $controllerName As in the address (companies, quotes, adminconfig ...)
     * @param string $task The task, by its declared name
     * @throws Exception 403 for a screen or task that is not theirs, 404 for a record that is not
     * @throws ManagerSentHome For a screen that sends them to their home instead
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::assertMayRunTask')]
    public function assertMayRun(string $controllerName, string $task): void
    {
        if (!$this->identity->isRestricted()) {
            return;
        }

        // Regional sales managers are the sales partner portal (spec §3.1). Without it a manager stays
        // restricted - never the whole store - and every screen answers with the licence notice.
        if (!$this->hasPortalLicence()) {
            throw new Exception($this->getLicenceRefusal(), 403);
        }

        $controllerName = \strtolower($controllerName);

        if ($this->screens->sendsHome($controllerName) && $task === 'display') {
            throw new ManagerSentHome($this->responses->redirect($this->route($this->screens->getHomeLink())));
        }

        $screen = $this->screens->get($controllerName);

        if ($screen === null) {
            $this->refusals->refuseScreen($controllerName, $task);
        }

        // Leaving a form (the Cancel button) only leads back to the list.
        if ($task === 'cancel') {
            return;
        }

        if ($screen['tasks'] !== '*' && !\in_array($task, $screen['tasks'], true)) {
            $this->refusals->refuseScreen($controllerName, $task);
        }

        // What the store does not let its managers do (Settings > Sales partners).
        $switch = $this->switches->getTaskSwitch($controllerName, $task);

        if ($switch !== null && !$this->switches->isSwitchedOn($switch)) {
            $this->refusals->refuseSwitch($controllerName, $task, $switch);
        }

        $table = $screen['table'] ?? '';

        if ($table !== '') {
            $ids = $this->getRecordIds();

            // A form without a record is the "add" form, and storing without one adds a record.
            $needsRecord = ($this->screens->isStoreTask($task) || $task === 'edit');

            if ($needsRecord && \count($ids) === 0 && !$this->tables->takesNewRows($table)) {
                $this->refusals->refuseScreen($controllerName, $task);
            }

            // Adding a row, or deleting one, of a table the switches close.
            if ((($needsRecord && \count($ids) === 0) || $this->screens->isDeleteTask($task)) && !$this->switches->mayAddAndDeleteRows($table)) {
                $this->refusals->refuseSwitch($controllerName, $task, $this->switches->getClosedTableSwitch($table));
            }

            foreach ($ids as $id) {
                if (!$this->visibility->isVisible($table, $id)) {
                    $this->refusals->refuseRecord($controllerName, $task, $id);
                }
            }
        }

        foreach ($screen['params'] ?? [] as $parameter => $parameterTable) {
            foreach ($this->requestIds->getIds($parameter) as $id) {
                if (!$this->visibility->isVisible($parameterTable, $id)) {
                    $this->refusals->refuseRecord($controllerName, $task, $id);
                }
            }
        }

        // Rows that must belong to the record the request names: a person of that company, a line of that
        // quote. The services behind these tasks look for them under the parent as well; this refuses the
        // request instead of letting it quietly do nothing.
        foreach ($screen['children'] ?? [] as $parameter => $rule) {
            $childIds = empty($rule['keys']) ? $this->requestIds->getIds($parameter) : $this->requestIds->getKeys($parameter);

            if (\count($childIds) === 0) {
                continue;
            }

            $found = [];

            foreach ($this->database->getColumn(
                'SELECT DISTINCT `' . $rule['column'] . '` FROM `' . $rule['table'] . '` WHERE `' . $rule['parentColumn'] . '` = :parent AND `' . $rule['column'] . '` IN (:children)',
                ['parent' => $this->requestIds->getInt($rule['parentParam']), 'children' => $childIds]
            ) as $value) {
                $found[] = (int) $value;
            }

            foreach ($childIds as $childId) {
                if (!\in_array($childId, $found, true)) {
                    $this->refusals->refuseRecord($controllerName, $task, $childId);
                }
            }
        }

        // A task of the screen's own may only carry record ids the screen declares (see ScopeScreens).
        if (!$this->screens->isReadTask($task) && !$this->screens->isStoreTask($task) && !$this->screens->isDeleteTask($task)) {
            $declared = \array_merge(
                ['id', 'ids', 'cid'],
                \array_keys($screen['params'] ?? []),
                \array_keys($screen['children'] ?? []),
                $screen['plain'] ?? [],
                // Approving for a new company sends that company's form: its fields, a store's own ones included.
                // What the manager may not set is ignored (ConfigboxCompanyFromRequest::readPosted()).
                ($controllerName === 'companies' && $task === 'decide') ? $this->getCompanyFormFields() : []
            );

            foreach ($this->requestIds->getParameterNames() as $parameter) {
                $looksLikeId = (\in_array($parameter, ['id', 'ids', 'cid'], true) || \preg_match('/_ids?$/', $parameter) === 1);

                if ($looksLikeId && !\in_array($parameter, $declared, true) && \count($this->requestIds->getIds($parameter)) > 0) {
                    $this->refusals->refuseUndeclaredParameter($controllerName, $task, $parameter);
                }
            }

            // A screen without a table has no use for a bare record id either.
            if ($table === '' && \count($this->getRecordIds()) > 0) {
                $this->refusals->refuseScreen($controllerName, $task);
            }
        }

        // A company a manager adds by approving a request is theirs to look after.
        if ($controllerName === 'companies' && $task === 'decide') {
            $this->requestIds->set('regional_sales_manager_id', $this->identity->getManagerId());
        }
    }

    /**
     * @return list<int> The records the request names the generic way: id, ids and cid
     */
    protected function getRecordIds(): array
    {
        return \array_merge($this->requestIds->getIds('id'), $this->requestIds->getIds('ids'), $this->requestIds->getIds('cid'));
    }

    /**
     * Whether the licence has the sales partner portal.
     */
    protected function hasPortalLicence(): bool
    {
        return $this->addons->has(Addons::PORTAL);
    }

    /**
     * @return string What a manager reads on every screen while the licence lacks the sales partner portal
     */
    protected function getLicenceRefusal(): string
    {
        return $this->addonNotices->getNotLicensed(Addons::PORTAL)['title'] . '. ' . KText::_('LICENCE_MANAGER_ASK_ADMIN', 'Please ask an administrator of this store.');
    }

    /**
     * @return list<int|string> The names of the fields of the form a manager fills in for the company an account
     *                          request asks for, a store's own fields included
     */
    protected function getCompanyFormFields(): array
    {
        return \array_keys(ConfigboxCompanyFromRequest::getFormProperties(ApprovalTypes::SALES_PARTNER));
    }

    /**
     * @param string $link A page of the back office, before routing
     * @return string Its address
     */
    protected function route(string $link): string
    {
        return (string) KLink::getRoute($link, false);
    }
}
