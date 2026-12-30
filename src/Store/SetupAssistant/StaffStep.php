<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitations;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitationStore;
use Rovexo\CbxCore\Access\Staff\PermissionsScreen;
use Rovexo\CbxCore\Access\Staff\PersonRights;
use Rovexo\CbxCore\Access\Staff\Readiness\Need;
use Rovexo\CbxCore\Access\Staff\Readiness\ReadyCheck;
use Rovexo\CbxCore\Access\Staff\RoleBook;
use Rovexo\CbxCore\Access\Staff\UpdateNotice;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * What the step "Your staff" shows: who has access and with which roles; and, in a store that had groups before the
 * permissions came, what each group may do.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StaffStep`.
 *
 * @phpstan-type Person array{id: int, name: string, email: string, roles: list<string>, state: string, isReady: bool}
 * @phpstan-type Group array{role: StaffRole, areas: list<string>, viewed: list<string>, rights: list<string>}
 */
class StaffStep
{
    /** The people shown on the step; the others are a link away */
    public const SHOWN = 8;

    public function __construct(
        protected StaffRights $staffRights,
        protected PermissionsScreen $screen,
        protected RoleBook $roles,
        protected PersonRights $personRights,
        protected ReadyCheck $readyCheck,
        protected StaffInvitations $invitations,
        protected StaffInvitationStore $invitationStore,
        protected UpdateNotice $updateNotice,
        protected Permissions $permissions,
    ) {
    }

    /**
     * Whether the person of the request sees people and roles: those who change them do.
     */
    public function maySee(): bool
    {
        return $this->screen->maySeeRoles();
    }

    public function mayInvite(): bool
    {
        return $this->invitations->mayInvite();
    }

    /**
     * @return list<Person> Everybody with access: full administrators first, then whoever is invited, then the others
     */
    public function getPeople(): array
    {
        $people = \array_filter($this->staffRights->listPeople(), static fn (StaffPerson $person): bool => !$person->isBlocked);
        \usort($people, static fn (StaffPerson $a, StaffPerson $b): int => $a->name <=> $b->name);
        $administrators = $others = $invited = [];

        foreach ($people as $person) {
            $missing = \array_map(static fn (Need $need): string => $need->short, $this->readyCheck->getMissing($person));
            $line = [
                'id' => $person->id,
                'name' => $person->name,
                'email' => $person->email,
                'roles' => \array_map(static fn (StaffRole $role): string => $role->title, $this->personRights->getRoles($person)),
                'state' => ($missing === []) ? KText::_('SETUP_STAFF_READY', 'Ready') : \implode(', ', $missing),
                'isReady' => $missing === [],
            ];
            $person->isFull ? $administrators[] = $line : $others[] = $line;
        }

        foreach ($this->invitationStore->getUnfinished() as $invitation) {
            $invited[] = [
                'id' => 0,
                'name' => $invitation->getName(),
                'email' => $invitation->email,
                'roles' => \array_map(static fn (StaffRole $role): string => $role->title, $this->invitations->getRoles($invitation->roleIds)),
                'state' => $invitation->isOpen() ? KText::_('SETUP_STAFF_INVITED', 'Invited') : KText::_('PERMISSIONS_INVITATION_RUN_OUT', 'Invitation has run out'),
                'isReady' => false,
            ];
        }

        return [...$administrators, ...$invited, ...$others];
    }

    /**
     * Whether nobody else could reset the sign-in of the one full administrator.
     */
    public function hasOneAdministrator(): bool
    {
        return \count(\array_filter($this->staffRights->listPeople(), static fn (StaffPerson $person): bool => $person->isFull && !$person->isBlocked)) === 1;
    }

    /**
     * @return list<Group> The groups the update gave permissions to, while an administrator has not looked at them yet
     */
    public function getGroupsToCheck(): array
    {
        if (!$this->updateNotice->hasNewPermissions()) {
            return [];
        }

        $groups = [];

        foreach ($this->roles->getGivable() as $role) {
            if (!$role->opensCbx || $role->people === 0) {
                continue;
            }

            $summary = $this->roles->summarize($role);
            $groups[] = ['role' => $role, 'areas' => $summary['manage'], 'viewed' => $summary['view'], 'rights' => $summary['rights']];
        }

        return $groups;
    }

    /**
     * @param list<Group> $groups
     * @return list<string> The areas and rights none of the groups has
     */
    public function getOnlyForAdministrators(array $groups): array
    {
        $held = \array_merge(...\array_map(static fn (array $group): array => \array_merge($group['areas'], $group['viewed'], $group['rights']), $groups));
        $all = [];

        foreach ($this->permissions->getAreas() as $area) {
            $all[] = $area->label;
        }

        foreach ($this->permissions->getSeparateRights() as $right) {
            $all[] = $right->label;
        }

        return \array_values(\array_diff($all, $held));
    }

    /**
     * @return list<array{role: StaffRole, purpose: string}> The roles somebody can be invited with
     */
    public function getRolesToGive(): array
    {
        return \array_map(fn (StaffRole $role): array => ['role' => $role, 'purpose' => $this->roles->explain($role)], $this->roles->getGivable());
    }

    /**
     * "4 people", for the assistant's overview.
     */
    public function getSummary(): string
    {
        $count = \count(\array_filter($this->staffRights->listPeople(), static fn (StaffPerson $person): bool => !$person->isBlocked));

        return ($count === 1) ? KText::_('SETUP_SUMMARY_STAFF_ONE', '1 person with access') : \sprintf(KText::_('SETUP_SUMMARY_STAFF', '%d people with access'), $count);
    }
}
