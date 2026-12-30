<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use ConfigboxStaffAudit;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\ReadyRoles;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;

/**
 * Changes roles and gives them to people: in the host's own storage, with a line in Staff activity.
 *
 * EVENTS
 * - onCbxBeforeRoleStore(StaffRole $role, array &$permissions): change what a role is about to get, or refuse it with
 *   a ValidationException
 * - onCbxRoleStored(int|string $roleId, array $permissions)
 * - onCbxBeforePersonRolesStore(StaffPerson $person, array &$roleIds): the same for the roles of a person
 * - onCbxPersonRolesStored(int $accountId, array $roleIds)
 */
class RoleChanges
{
    public const EVENT_BEFORE_ROLE = 'onCbxBeforeRoleStore';

    public const EVENT_ROLE = 'onCbxRoleStored';

    public const EVENT_BEFORE_PERSON = 'onCbxBeforePersonRolesStore';

    public const EVENT_PERSON = 'onCbxPersonRolesStored';

    public function __construct(
        protected StaffRights $staffRights,
        protected ReadyRoles $readyRoles,
        protected RoleBook $book,
        protected AccessCheck $access,
        protected StoreDeciders $deciders,
    ) {
    }

    /**
     * @param list<string> $permissions
     * @return bool False when the role was changed in the host since it was shown; nothing is saved then
     * @throws ValidationException
     */
    public function store(StaffRole $role, string $title, array $permissions, string $fingerprint): bool
    {
        Observers::triggerEvent(self::EVENT_BEFORE_ROLE, [$role, &$permissions]);

        $permissions = \array_values(\array_filter($permissions, fn (string $permission): bool => $this->book->isPossible($role, $permission)));

        if (!$this->staffRights->saveRole($role->id, $permissions, $fingerprint)) {
            return false;
        }

        if ($title !== $role->title) {
            $this->rename($role, $title);
        }

        $this->forget();
        $this->log('role', $role->id, $title . ': ' . \implode(', ', $permissions));
        Observers::triggerEvent(self::EVENT_ROLE, [$role->id, $permissions]);

        return true;
    }

    /**
     * @throws ValidationException
     */
    public function create(string $title, string $place): int|string
    {
        if ($title === '') {
            throw new ValidationException(KText::_('PERMISSIONS_ROLE_NEEDS_NAME', 'Give the role a name.'));
        }

        return $this->afterCreate($this->staffRights->createRole($title, $place), $title);
    }

    /**
     * Makes one role with everything several have, for a website whose people have one role each. The new role goes its
     * own way from then on.
     *
     * @param list<int|string> $roleIds As they come from a form
     * @throws ValidationException
     */
    public function combine(array $roleIds, string $title): int|string
    {
        if ($title === '') {
            throw new ValidationException(KText::_('PERMISSIONS_ROLE_NEEDS_NAME', 'Give the role a name.'));
        }

        $chosen = \array_map('strval', $roleIds);
        $ids = [];

        foreach ($this->book->getCombinable() as $role) {
            if (\in_array((string) $role->id, $chosen, true)) {
                $ids[] = $role->id;
            }
        }

        if (\count($ids) < 2) {
            throw new ValidationException(KText::_('PERMISSIONS_COMBINE_TWO', 'Choose at least two roles.'));
        }

        return $this->afterCreate($this->staffRights->combineRoles($ids, $title), $title);
    }

    /**
     * Makes a ready-made role that is not there.
     *
     * @throws ValidationException
     */
    public function createReadyMade(string $key): int|string
    {
        return $this->afterCreate($this->readyRoles->make($key), $this->readyRoles->getAll()[$key]->title ?? $key);
    }

    /**
     * @param list<int|string> $roleIds
     * @return bool False when the person's roles were changed in the host since they were shown
     * @throws ValidationException
     */
    public function setPersonRoles(StaffPerson $person, array $roleIds, string $fingerprint): bool
    {
        Observers::triggerEvent(self::EVENT_BEFORE_PERSON, [$person, &$roleIds]);

        // Only roles somebody can be given here; the ids come from a form
        $givable = [];

        foreach ($this->book->getGivable() as $role) {
            if (\in_array((string) $role->id, \array_map('strval', $roleIds), true)) {
                $givable[] = $role;
            }
        }

        $ids = \array_map(static fn (StaffRole $role): int|string => $role->id, $givable);

        if (!$this->staffRights->setRoles($person->id, $ids, $fingerprint)) {
            return false;
        }

        $this->forget();
        $this->log('staff', $person->id, $person->name . ': ' . \implode(', ', \array_map(static fn (StaffRole $role): string => $role->title, $givable)));
        Observers::triggerEvent(self::EVENT_PERSON, [$person->id, $ids]);

        return true;
    }

    protected function rename(StaffRole $role, string $title): void
    {
        if ($title === '' || !$this->staffRights->renameRole($role->id, $title)) {
            throw new ValidationException(KText::_('PERMISSIONS_ROLE_NAME_REFUSED', 'The rights were saved, but the name was not: it is empty, or another role has it.'));
        }
    }

    protected function afterCreate(int|string $roleId, string $title): int|string
    {
        if ($roleId === 0 || $roleId === '') {
            throw new ValidationException(KText::_('PERMISSIONS_ROLE_NOT_MADE', 'The website did not make the role. Perhaps another one has this name.'));
        }

        $this->forget();
        $this->log('role', $roleId, $title);

        return $roleId;
    }

    protected function forget(): void
    {
        $this->book->forget();
        $this->access->forget();
        $this->deciders->forget();
    }

    /**
     * @param int|string $id An id that is no number is in the note only
     */
    protected function log(string $kind, int|string $id, string $note): void
    {
        ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_EDIT, $kind, \is_numeric($id) ? (int) $id : null, 'backoffice', $note);
    }
}
