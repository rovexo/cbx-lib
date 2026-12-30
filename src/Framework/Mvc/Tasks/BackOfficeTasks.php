<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use ConfigboxCacheHelper;
use ConfigboxLicense;
use ConfigboxStaffAudit;
use Exception;
use Rovexo\CbxCore\Access\TaskPermissionGate;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\TaskGate;

/**
 * What a back-office task passes besides the sign-in, for every controller at the one place all tasks go through: a
 * regional sales manager's scope, the permission, the licence, the staff activity log.
 */
class BackOfficeTasks
{
    public function __construct(
        protected TaskGate $managerScope,
        protected TaskPermissionGate $permissions,
        protected Runtime $runtime,
        protected CurrentRequest $currentRequest
    ) {
    }

    /**
     * @param string $controllerName Short name
     * @param string $task By its declared name
     * @param array<string, string|list<string>> $ownPermissions What the controller declares for single tasks
     * @return bool False when the answer is given: the licence lacks the add-on of this screen
     * @throws Exception 403 when whoever acts may not run the task
     */
    public function mayRun(string $controllerName, string $task, bool $changesSomething, string $ownArea, array $ownPermissions): bool
    {
        $isTrusted = $this->runtime->isTrusted();

        if (!$isTrusted) {
            $this->managerScope->assertMayRun($controllerName, $task);
        }

        $this->permissions->assertMayRun($controllerName, $task, $changesSomething, $ownArea, $ownPermissions);

        return $isTrusted || !ConfigboxLicense::answerUnlicensedController($controllerName, $task);
    }

    /** Called when nothing stops the task any more, right before it runs. */
    public function noteStart(string $controllerName, string $task): void
    {
        if (!$this->runtime->isTrusted()) {
            ConfigboxStaffAudit::recordTask($controllerName, $task);
        }

        // The cache check of test sites: nothing unless it is on
        if ($this->currentRequest->get()->getMethod() === 'POST') {
            ConfigboxCacheHelper::warmEntriesBeforeChanges();
        }
    }
}
