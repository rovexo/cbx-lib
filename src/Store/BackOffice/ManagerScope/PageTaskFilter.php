<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use ArrayAccess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Stringable;
use TypeError;

/**
 * The buttons of a list or a form, without those a regional sales manager may not use. KenedoView runs every
 * screen's tasks through this, so a button the gate would refuse (TaskGate) is not offered.
 */
class PageTaskFilter
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected ScopeScreens $screens,
        protected ScopeTables $tables,
        protected ManagerSwitches $switches,
    ) {
    }

    /**
     * @param string $controllerName As in the address
     * @param array<array-key, mixed> $tasks As KenedoModel::getListingTasks() / getDetailsTasks() answer: each
     *                                       an array with the task's name under `task`
     * @return array<array-key, mixed> For a restricted user: the tasks they may use, numbered from 0. For
     *                                 everybody else: the tasks as they came
     * @throws TypeError For a restricted user, when an entry is an object that cannot be read like an array
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::filterPageTasks')]
    public function filter(string $controllerName, array $tasks): array
    {
        if (!$this->identity->isRestricted()) {
            return $tasks;
        }

        $controllerName = \strtolower($controllerName);
        $screen = $this->screens->get($controllerName) ?? ['tasks' => []];
        $table = $screen['table'] ?? null;
        $mayInsert = ($table !== null && $this->tables->takesNewRows($table));
        $mayAddAndDelete = ($table === null || $this->switches->mayAddAndDeleteRows($table));
        $taskSwitches = $this->switches->getTaskSwitches($controllerName);
        $kept = [];

        foreach ($tasks as $task) {
            // A button as the models give it comes with its name as a text; everything else is looked at closely
            $name = (\is_array($task) && \is_string($task['task'] ?? null)) ? $task['task'] : $this->getTaskName($task);

            // What a switch of the store closes is not offered either.
            $switch = $taskSwitches[$name] ?? null;

            if ($switch !== null && !$this->switches->isSwitchedOn($switch)) {
                continue;
            }

            if (!$mayAddAndDelete && ($name === 'add' || $this->screens->isDeleteTask($name))) {
                continue;
            }

            // Leaving a form is always possible; "add" opens the form without a record.
            if ($name === 'cancel') {
                $kept[] = $task;
            } elseif ($name === 'add') {
                if ($mayInsert && ($screen['tasks'] === '*' || \in_array('edit', $screen['tasks'], true))) {
                    $kept[] = $task;
                }
            } elseif ($screen['tasks'] === '*' || \in_array($name, $screen['tasks'], true)) {
                $kept[] = $task;
            }
        }

        return $kept;
    }

    /**
     * @param mixed $task One entry of a page's tasks
     * @return string The task's name; '' for an entry that names none, which is kept only where every task is open
     * @throws TypeError For an object that cannot be read like an array: no button, and never one that is offered
     */
    protected function getTaskName(mixed $task): string
    {
        if (\is_object($task) && !$task instanceof ArrayAccess) {
            throw new TypeError('A task of a page is an array with the name of the task under "task", ' . \get_debug_type($task) . ' given.');
        }

        if (!\is_array($task) && !$task instanceof ArrayAccess) {
            return '';
        }

        $name = $task['task'] ?? null;

        return (\is_scalar($name) || $name instanceof Stringable) ? (string) $name : '';
    }
}
