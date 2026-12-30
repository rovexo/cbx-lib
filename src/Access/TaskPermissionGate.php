<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use Exception;
use KLog;
use KText;

/**
 * The gate every task of the back office passes: does whoever asks have the permission the task needs
 * (ScreenPermissions)? KenedoController::execute() asks it, so no controller checks for itself.
 */
class TaskPermissionGate
{
    public function __construct(
        protected AccessCheck $access,
        protected ScreenPermissions $screens,
        protected Permissions $permissions,
        protected CurrentActor $currentActor,
        protected NamedPeople $namedPeople,
    ) {
    }

    /**
     * @param string $controllerName As in the address
     * @param string $task By its declared name
     * @param bool $changesSomething Whether the task changes something
     * @param string $ownArea What the controller itself names as its area
     * @param array<string, list<string>|string> $ownTasks What the controller itself names for its tasks
     * @throws Exception 403
     */
    public function assertMayRun(string $controllerName, string $task, bool $changesSomething, string $ownArea = '', array $ownTasks = []): void
    {
        $needed = $this->screens->getForTask($controllerName, $task, $changesSomething, $ownArea, $ownTasks);

        if ($needed === null) {
            if ($this->access->isUnlimited()) {
                return;
            }

            KLog::log('Permissions: the screen "' . $controllerName . '" (task "' . $task . '") names no permission, so only full administrators may open it. ' . $this->currentActor->get()->describe() . ' was refused. A controller names its area with getPermissionArea(); see docs/customization/com_configbox_permissions.md.', 'authorization');

            throw new Exception($this->getRefusalOfUndeclared($controllerName), 403);
        }

        if ($this->access->mayAnyOf($needed) || $this->namedPeople->mayRun($controllerName, $task)) {
            return;
        }

        KLog::log('Permissions: ' . $this->currentActor->get()->describe() . ' was refused the task "' . $task . '" of "' . $controllerName . '", which needs ' . \implode(' or ', $needed) . '.', 'authorization');

        throw new Exception($this->getRefusal($needed), 403);
    }

    /**
     * Whether whoever acts may open a screen: for the menu, buttons and links.
     */
    public function mayOpen(string $controllerName, string $ownArea = ''): bool
    {
        $needed = $this->screens->getForTask($controllerName, 'display', false, $ownArea, []);

        if ($needed === null) {
            return $this->access->isUnlimited();
        }

        return $this->access->mayAnyOf($needed) || $this->namedPeople->mayOpenWhole($controllerName);
    }

    /**
     * Whether whoever acts may run a task: for buttons.
     *
     * @param array<string, list<string>|string> $ownTasks
     */
    public function mayRun(string $controllerName, string $task, bool $changesSomething, string $ownArea = '', array $ownTasks = []): bool
    {
        $needed = $this->screens->getForTask($controllerName, $task, $changesSomething, $ownArea, $ownTasks);

        if ($needed === null) {
            return $this->access->isUnlimited();
        }

        return $this->access->mayAnyOf($needed) || $this->namedPeople->mayRun($controllerName, $task);
    }

    /**
     * What somebody without a permission is told. It names the permission, so that they know what to ask for.
     *
     * @param list<string> $needed
     */
    public function getRefusal(array $needed): string
    {
        $labels = [];

        foreach ($needed as $permission) {
            if ($permission === ScreenPermissions::OPEN) {
                return KText::_('PERMISSION_REFUSED_OPEN', 'You do not have permission to open CBX. Ask an administrator of this site if you need it.');
            }

            $labels[] = $this->permissions->getLabel($permission) . ' (' . $permission . ')';
        }

        return \sprintf(KText::_('PERMISSION_REFUSED', 'This needs the permission %s. Ask an administrator of this site if you need it.'), \implode(', ', $labels));
    }

    protected function getRefusalOfUndeclared(string $controllerName): string
    {
        return \sprintf(
            KText::_('PERMISSION_REFUSED_UNDECLARED', 'Only full administrators can open the page "%s", because it does not say which permission it needs. Its developer names it with getPermissionArea() in the controller.'),
            $controllerName
        );
    }
}
